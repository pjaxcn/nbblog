<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\LoginGuard;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;

/**
 * 后台登录 / 退出
 *
 * 防爆破三层：
 *   失败 3 次 → 要求填算术题
 *   失败 5 次 → 锁 15 分钟
 *   成功       → 计数清零
 */
final class AuthController
{
    public function showLogin(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(url('/admin'));
        }

        // 这个 IP 之前反复失败过 → 一打开就要求验证码，不给他「先试几次」的机会
        return $this->renderForm([
            'error'       => '',
            'next'        => (string) $request->query('next', '/admin'),
            'needCaptcha' => LoginGuard::ipNeedsCaptcha($request->ip()),
        ]);
    }

    public function login(Request $request): Response
    {
        $account  = $request->str('account');
        $password = (string) $request->post('password', '');
        $next     = $request->str('next', '/admin');
        $ip       = $request->ip();

        if (!str_starts_with($next, '/')) {
            $next = '/admin';
        }

        if (!csrf_verify()) {
            return $this->renderForm(['error' => '页面已过期，请刷新后重试', 'next' => $next, 'account' => $account]);
        }

        // 1) 锁定检查（锁定期间密码正确也不放行）
        $lockedFor = LoginGuard::lockedFor($account, $ip);

        if ($lockedFor > 0) {
            Log::warning('后台登录被锁定', ['account' => $account, 'ip' => $ip, 'left' => $lockedFor]);

            return $this->renderForm([
                'error'       => LoginGuard::lockMessage($lockedFor),
                'next'        => $next,
                'account'     => $account,
                'needCaptcha' => true,
            ]);
        }

        // 2) 失败 3 次后必须过验证码
        $needCaptcha = LoginGuard::needsCaptcha($account, $ip);

        if ($needCaptcha && !login_captcha_verify((string) $request->str('captcha'))) {
            // 验证码错也要计数：否则攻击者只要故意不填验证码，
            // 失败次数就会停在 3，永远触发不了锁定
            $count = LoginGuard::fail($account, $ip);
            Log::warning('后台登录验证码错误', ['account' => $account, 'ip' => $ip, 'count' => $count]);

            return $this->renderForm([
                'error'       => $count >= 5 ? LoginGuard::lockMessage(900) : '验证码不正确，请重新计算',
                'next'        => $next,
                'account'     => $account,
                'needCaptcha' => true,
            ]);
        }

        if (Auth::attempt($account, $password)) {
            LoginGuard::clear($account, $ip);
            Log::info('后台登录成功', ['account' => $account, 'ip' => $ip]);

            return Response::redirect(url($next));
        }

        $count = LoginGuard::fail($account, $ip);
        Log::warning('后台登录失败', ['account' => $account, 'ip' => $ip, 'count' => $count]);

        $error = $count >= 5
            ? LoginGuard::lockMessage(900)
            : '账号或密码错误';

        return $this->renderForm([
            'error'       => $error,
            'next'        => $next,
            'account'     => $account,
            'needCaptcha' => $count >= 3,
        ]);
    }

    public function logout(Request $request): Response
    {
        Auth::logout();

        return Response::redirect(url('/admin/login'));
    }

    private function renderForm(array $data): Response
    {
        if (!empty($data['needCaptcha'])) {
            $data['captcha'] = login_captcha_render();
        }

        return View::render('admin/login', $data + ['title' => '登录'], null);
    }
}
