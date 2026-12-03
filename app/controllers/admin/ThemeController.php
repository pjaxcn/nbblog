<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\HttpException;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\ThemeModel;

/**
 * 后台主题管理
 */
final class ThemeController
{
    public function index(Request $request): Response
    {
        return View::render('admin/theme/index', [
            'title'  => '主题',
            'themes' => ThemeModel::scan(),
            'active' => ThemeModel::active(),
        ], 'admin/layout');
    }

    /** 上传主题压缩包安装 */
    public function upload(Request $request): Response
    {
        if (!Auth::isSuper()) {
            flash('error', '只有超级管理员可以安装主题');

            return Response::redirect(url('/admin/themes'));
        }

        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/themes'));
        }

        $file = $request->file('package');

        if ($file === null) {
            flash('error', '请选择要上传的主题压缩包');

            return Response::redirect(url('/admin/themes'));
        }

        // 手动上传同名主题时直接覆盖旧版本（内部先备份，失败自动还原）
        $result = \Nb\Model\PackageModel::installTheme($file, true);

        if ($result['ok']) {
            Log::warning('安装主题包', ['theme' => $result['id'], 'user' => Auth::id()]);
        }

        // 上传进度条走 AJAX，直接返回 JSON
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            return Response::json([
                'code' => $result['ok'] ? 0 : 1,
                'msg'  => $result['message'],
                'id'   => $result['id'] ?? '',
            ]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/themes'));
    }

    public function enable(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试']);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/themes'));
        }

        $id     = (string) $request->str('id');
        $result = ThemeModel::enable($id);

        if ($result['ok']) {
            Log::info('切换主题', ['theme' => $id, 'user' => Auth::id()]);
        }

        // 应用商店里点「去启用」走这里，返回 JSON 让按钮直接变成「已启用」
        if ($ajax) {
            return Response::json([
                'code' => $result['ok'] ? 0 : 1,
                'msg'  => (string) $result['message'],
                'data' => ['id' => $id, 'type' => 'theme', 'active' => (bool) $result['ok']],
            ]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/themes'));
    }

    /** 前台右栏卡片顺序（JSON，存 settings） */
    public function saveRightOrder(Request $request): Response
    {
        if (!Auth::isSuper()) {
            return Response::json(['code' => 1, 'msg' => '没有权限'], 403);
        }

        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        $allowed = ['profile', 'stats', 'heatmap', 'topics', 'categories', 'cta', 'toc', 'related', 'pageinfo', 'linksnote'];
        $keys    = array_values(array_filter(
            array_map('trim', explode(',', (string) $request->str('order'))),
            static fn (string $key): bool => in_array($key, $allowed, true)
        ));

        if ($keys === []) {
            return Response::json(['code' => 1, 'msg' => '参数为空']);
        }

        $value = json_encode($keys, JSON_UNESCAPED_UNICODE);

        try {
            $exists = DB::table('settings')->where('item_key', 'theme.right_order')->first();

            if ($exists === null) {
                DB::table('settings')->insert([
                    'group_name'  => 'theme',
                    'item_key'    => 'theme.right_order',
                    'item_value'  => $value,
                    'autoload'    => 1,
                    'update_time' => date('Y-m-d H:i:s'),
                ]);
            } else {
                DB::table('settings')->where('item_key', 'theme.right_order')->update([
                    'item_value'  => $value,
                    'update_time' => date('Y-m-d H:i:s'),
                ]);
            }
        } catch (\Throwable $e) {
            return Response::json(['code' => 1, 'msg' => '保存失败'], 500);
        }

        Log::info('调整右栏顺序', ['order' => $keys, 'user' => Auth::id()]);

        return Response::json(['code' => 0, 'msg' => '顺序已保存']);
    }

    public function destroy(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/themes'));
        }

        $result = ThemeModel::delete($request->str('id'));

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('删除主题', ['theme' => $request->str('id'), 'user' => Auth::id()]);
        }

        return Response::redirect(url('/admin/themes'));
    }

    public function settings(Request $request, string $id): Response
    {
        $meta = ThemeModel::meta($id);

        if (!is_file(ThemeModel::dir() . '/' . $id . '/theme.json')) {
            throw new HttpException(404, '主题不存在');
        }

        return View::render('admin/theme/settings', [
            'title'  => '主题设置',
            'meta'   => $meta,
            'config' => ThemeModel::config($id),
            'active' => ThemeModel::active() === $id,
        ], 'admin/layout');
    }

    public function saveSettings(Request $request): Response
    {
        $ajax = $request->wantsJson();

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/themes'));
        }

        $id     = $request->str('id');
        $values = (array) $request->post('opt', []);
        $result = ThemeModel::saveConfig($id, $values);

        if ($result['ok']) {
            Log::info('保存主题设置', ['theme' => $id, 'user' => Auth::id()]);
        }

        if ($ajax) {
            return Response::json(['code' => $result['ok'] ? 0 : 1, 'msg' => $result['message']]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/themes/' . $id . '/settings'));
    }
}
