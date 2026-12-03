<?php
/**
 * 插件：微信登录（微信开放平台 · 网站应用扫码）
 *
 * - GET /auth/wechat           发起授权（跳转二维码页）
 * - GET /auth/wechat/callback  回调：code 换 token、取 openid 与资料、绑定或创建账号
 * - theme.auth.extra           登录框里输出「微信登录」按钮
 */

declare(strict_types=1);

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Hook;
use Nb\Core\Log;
use Nb\Model\PluginModel;

$nbWx = 'wechat-login';

$nbWxOpt = static function (string $key, string $default = '') use ($nbWx): string {
    try {
        return trim((string) PluginModel::option($nbWx, $key, $default));
    } catch (\Throwable) {
        return $default;
    }
};

$nbWxAppId  = $nbWxOpt('app_id');
$nbWxSecret = $nbWxOpt('app_secret');

$nbWxCallback = static function () use ($nbWxOpt): string {
    $custom = $nbWxOpt('redirect_uri');

    if ($custom !== '') {
        return $custom;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

    return $scheme . '://' . $host . url('/auth/wechat/callback');
};

$nbWxHttpGet = static function (string $url): string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'nbblog-wechat-login/1.0',
        ]);
        $body = curl_exec($ch);
        curl_close($ch);

        return is_string($body) ? $body : '';
    }

    $body = @file_get_contents($url);

    return is_string($body) ? $body : '';
};

$nbWxJson = static function (string $raw): array {
    $decoded = json_decode(trim($raw), true);

    return is_array($decoded) ? $decoded : [];
};

$nbWxEnsureTable = static function (): void {
    try {
        DB::statement(
            'CREATE TABLE IF NOT EXISTS `' . DB::tableName('user_oauth') . '` ('
            . '`id` int unsigned NOT NULL AUTO_INCREMENT,'
            . '`user_id` int unsigned NOT NULL DEFAULT 0,'
            . '`provider` varchar(20) NOT NULL DEFAULT \'\','
            . '`openid` varchar(80) NOT NULL DEFAULT \'\','
            . '`nickname` varchar(80) NOT NULL DEFAULT \'\','
            . '`avatar` varchar(255) NOT NULL DEFAULT \'\','
            . '`create_time` datetime DEFAULT NULL,'
            . 'PRIMARY KEY (`id`),'
            . 'UNIQUE KEY `uk_provider_openid` (`provider`, `openid`),'
            . 'KEY `idx_user` (`user_id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (\Throwable $e) {
        Log::error('微信登录建表失败', ['message' => $e->getMessage()]);
    }
};

$nbWxPath   = rtrim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');
$nbWxMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ---------------------------------------------------------------- 发起授权
if ($nbWxMethod === 'GET' && $nbWxPath === '/auth/wechat') {
    if ($nbWxAppId === '' || $nbWxSecret === '') {
        flash('error', '微信登录还没配置 AppID / AppSecret，请到后台「插件 → 微信登录」里填写');

        header('Location: ' . url('/'), true, 302);
        exit;
    }

    $state = bin2hex(random_bytes(16));

    $_SESSION['wechat_oauth_state'] = $state;
    $_SESSION['wechat_oauth_next']  = (string) ($_GET['next'] ?? '');

    // 个人中心「绑定」模式
    if (isset($_GET['bind']) && Auth::check()) {
        $_SESSION['wechat_oauth_bind'] = (int) Auth::id();
    }

    // 弹窗授权模式
    if (isset($_GET['popup'])) {
        $_SESSION['wechat_oauth_popup'] = 1;
    }

    $authorize = 'https://open.weixin.qq.com/connect/qrconnect?' . http_build_query([
        'appid'         => $nbWxAppId,
        'redirect_uri'  => $nbWxCallback(),
        'response_type' => 'code',
        'scope'         => 'snsapi_login',
        'state'         => $state,
    ]) . '#wechat_redirect';

    header('Location: ' . $authorize, true, 302);
    exit;
}

// ---------------------------------------------------------------- 回调
if ($nbWxMethod === 'GET' && $nbWxPath === '/auth/wechat/callback') {
    /** 弹窗模式下输出关闭页并 postMessage，否则 flash + 跳转 */
    $finish = static function (bool $ok, string $message, string $next = '/me'): void {
        $popup = !empty($_SESSION['wechat_oauth_popup']);

        unset($_SESSION['wechat_oauth_popup']);

        if (!$popup) {
            flash($ok ? 'success' : 'error', $message);

            header('Location: ' . url($next), true, 302);
            exit;
        }

        $payload = json_encode([
            'type'     => 'nb-oauth-result',
            'provider' => 'wechat',
            'ok'       => $ok,
            'msg'      => $message,
            'next'     => url($next),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<title>微信登录</title><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<style>html,body{height:100%;margin:0}body{display:grid;place-items:center;'
            . 'font-family:system-ui,-apple-system,"Segoe UI",sans-serif;color:#3d4657;background:#f7f9fc}'
            . 'p{margin:0;font-size:14px;padding:18px 22px;background:#fff;border-radius:12px;'
            . 'box-shadow:0 18px 40px -30px rgba(20,30,60,.5)}</style></head><body>'
            . '<p>' . e($message) . '</p><script>'
            . 'try{if(window.opener){window.opener.postMessage(' . $payload . ',window.location.origin)}}catch(e){}'
            . 'setTimeout(function(){window.close()},700);'
            . '</script></body></html>';
        exit;
    };

    $fail = static function (string $message) use ($finish): void {
        $finish(false, $message, '/');
    };

    if ($nbWxAppId === '' || $nbWxSecret === '') {
        $fail('微信登录还没配置 AppID / AppSecret');
    }

    $code  = (string) ($_GET['code'] ?? '');
    $state = (string) ($_GET['state'] ?? '');
    $saved = (string) ($_SESSION['wechat_oauth_state'] ?? '');
    $next  = (string) ($_SESSION['wechat_oauth_next'] ?? '');

    unset($_SESSION['wechat_oauth_state'], $_SESSION['wechat_oauth_next']);

    if ($code === '' || $saved === '' || !hash_equals($saved, $state)) {
        $fail('登录状态已失效，请重新点击微信登录');
    }

    // 1. code 换 access_token + openid
    $tokenRaw = $nbWxHttpGet('https://api.weixin.qq.com/sns/oauth2/access_token?' . http_build_query([
        'appid'      => $nbWxAppId,
        'secret'     => $nbWxSecret,
        'code'       => $code,
        'grant_type' => 'authorization_code',
    ]));

    $tokenData   = $nbWxJson($tokenRaw);
    $accessToken = (string) ($tokenData['access_token'] ?? '');
    $openid      = (string) ($tokenData['openid'] ?? '');

    if ($accessToken === '' || $openid === '') {
        Log::warning('微信登录换 token 失败', ['response' => mb_substr($tokenRaw, 0, 300)]);
        $fail('获取微信授权失败：' . (string) ($tokenData['errmsg'] ?? '请稍后重试'));
    }

    // 2. 取资料（失败不阻断）
    $infoRaw  = $nbWxHttpGet('https://api.weixin.qq.com/sns/userinfo?' . http_build_query([
        'access_token' => $accessToken,
        'openid'       => $openid,
        'lang'         => 'zh_CN',
    ]));
    $info     = $nbWxJson($infoRaw);
    $nickname = trim((string) ($info['nickname'] ?? ''));
    $avatar   = trim((string) ($info['headimgurl'] ?? ''));

    $nbWxEnsureTable();

    // 2.5 绑定模式
    $bindUid = (int) ($_SESSION['wechat_oauth_bind'] ?? 0);
    unset($_SESSION['wechat_oauth_bind']);

    if ($bindUid > 0 && Auth::check() && (int) Auth::id() === $bindUid) {
        $used = DB::table('user_oauth')->where('provider', 'wechat')->where('openid', $openid)->first();

        if ($used !== null && (int) $used['user_id'] !== $bindUid) {
            $fail('这个微信已经绑定过其它本站账号，请先在那个账号里解绑');
        }

        $mine    = DB::table('user_oauth')->where('provider', 'wechat')->where('user_id', $bindUid)->first();
        $payload = [
            'provider' => 'wechat',
            'openid'   => $openid,
            'nickname' => mb_substr($nickname, 0, 80),
            'avatar'   => mb_substr($avatar, 0, 255),
        ];

        if ($mine !== null) {
            DB::table('user_oauth')->where('id', (int) $mine['id'])->update($payload);
        } else {
            $payload['user_id']     = $bindUid;
            $payload['create_time'] = date('Y-m-d H:i:s');
            DB::table('user_oauth')->insert($payload);
        }

        Log::info('绑定微信账号', ['user' => $bindUid, 'openid' => $openid]);

        $finish(true, '微信已绑定到当前账号', '/me');
    }

    // 3. 已绑定 → 直接登录
    $bind = DB::table('user_oauth')->where('provider', 'wechat')->where('openid', $openid)->first();

    if ($bind !== null) {
        $user = DB::table('users')->where('id', (int) $bind['user_id'])->first();

        if ($user === null || (int) $user['status'] !== 1) {
            $fail('绑定的账号不存在或已被禁用');
        }

        DB::table('user_oauth')->where('id', (int) $bind['id'])->update([
            'nickname' => mb_substr($nickname !== '' ? $nickname : (string) $bind['nickname'], 0, 80),
            'avatar'   => mb_substr($avatar, 0, 255),
        ]);

        Auth::login($user);

        Log::info('微信登录成功', ['user' => (int) $user['id'], 'openid' => $openid]);

        $finish(true, '微信登录成功，欢迎回来', $next !== '' ? $next : '/me');
    }

    // 4. 未绑定
    if ($nbWxOpt('auto_register', '1') !== '1') {
        $fail('这个微信还没有绑定账号，请先用账号密码登录后在个人中心绑定');
    }

    $baseName = 'wx_' . substr(md5($openid), 0, 8);
    $username = $baseName;
    $suffix   = 1;

    while (DB::table('users')->where('username', $username)->count() > 0) {
        $username = $baseName . $suffix;
        $suffix++;

        if ($suffix > 99) {
            break;
        }
    }

    $email = $username . '@wechat.local';
    $n     = 1;

    while (DB::table('users')->where('email', $email)->count() > 0) {
        $email = $username . $n . '@wechat.local';
        $n++;

        if ($n > 99) {
            break;
        }
    }

    $nickname = $nickname !== '' ? mb_substr($nickname, 0, 50) : $username;

    $userId = (int) DB::table('users')->insert([
        'username'      => $username,
        'email'         => $email,
        'password'      => password_hash(bin2hex(random_bytes(10)), PASSWORD_DEFAULT),
        'nickname'      => $nickname,
        'avatar'        => mb_substr($avatar, 0, 255),
        'bio'           => '',
        'role_id'       => 0,
        'status'        => 1,
        'last_login_ip' => '',
        'auth_version'  => 0,
        'create_time'   => date('Y-m-d H:i:s'),
        'update_time'   => date('Y-m-d H:i:s'),
    ]);

    if ($userId <= 0) {
        $fail('创建账号失败，请稍后重试');
    }

    DB::table('user_oauth')->insert([
        'user_id'     => $userId,
        'provider'    => 'wechat',
        'openid'      => $openid,
        'nickname'    => mb_substr($nickname, 0, 80),
        'avatar'      => mb_substr($avatar, 0, 255),
        'create_time' => date('Y-m-d H:i:s'),
    ]);

    $user = DB::table('users')->where('id', $userId)->first();

    if ($user === null) {
        $fail('创建账号后读取失败，请稍后重试');
    }

    Auth::login($user);

    Log::info('微信首次登录并创建账号', ['user' => $userId, 'openid' => $openid]);

    $finish(true, '已用微信创建账号并登录：' . $nickname, $next !== '' ? $next : '/me');
}

// ---------------------------------------------------------------- 登录框按钮
Hook::add('theme.auth.extra', static function () use ($nbWxOpt, $nbWxAppId, $nbWxSecret): void {
    $buttonText = $nbWxOpt('button_text', '微信登录');
    $configured = $nbWxAppId !== '' && $nbWxSecret !== '';
    $next       = (string) ($_GET['next'] ?? '');
    $href       = url('/auth/wechat') . ($next !== '' ? '?next=' . rawurlencode($next) : '');
    ?>
<style>
.nb-oauth-sep{display:flex;align-items:center;gap:10px;margin:12px 0 2px;color:var(--faint,#9aa2b4);font-size:12px}
.nb-oauth-sep::before,.nb-oauth-sep::after{content:"";flex:1;height:1px;background:var(--line,var(--border,#eef1f7))}
.nb-oauth-sep ~ .nb-oauth-sep{display:none}
.nb-oauth-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;height:42px;margin-top:10px;border:1px solid var(--line,var(--border,#e5e7eb));border-radius:10px;background:#fff;color:#1a1f2b;font-family:inherit;font-size:14px;font-weight:500;text-decoration:none;transition:border-color .16s,box-shadow .16s,color .16s}
.nb-oauth-btn:hover{box-shadow:0 4px 14px -8px rgba(20,30,60,.4)}
.nb-oauth-btn svg{width:18px;height:18px;flex:0 0 auto}
.nb-oauth-btn--wechat:hover{border-color:#07c160;color:#07c160}
.nb-oauth-btn.is-off{opacity:.55;cursor:not-allowed}
.nb-oauth-btn.is-loading{opacity:.6;pointer-events:none}
.nb-oauth-msg{margin-top:10px;font-size:12.5px;line-height:1.7;color:#d64545;text-align:center}
.nb-oauth-msg[hidden]{display:none}
.nb-oauth-msg ~ .nb-oauth-msg{display:none}
</style>

<div class="nb-oauth-sep">或</div>

<?php if ($configured): ?>
    <a class="nb-oauth-btn nb-oauth-btn--wechat" href="<?= e($href) ?>" rel="nofollow" data-oauth="wechat">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#07c160" d="M8.7 3C4.9 3 1.8 5.6 1.8 8.8c0 1.8 1 3.4 2.6 4.5l-.7 2.1 2.4-1.2c.8.2 1.7.4 2.6.4h.6a5 5 0 0 1-.2-1.4c0-3 2.9-5.5 6.5-5.5h.6C15.5 5 12.4 3 8.7 3zm-2.3 3.4a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8zm4.6 0a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8z"/>
            <path fill="#07c160" d="M22.2 13.3c0-2.7-2.7-4.9-6-4.9s-6 2.2-6 4.9 2.7 4.9 6 4.9c.7 0 1.4-.1 2-.3l2 1-.5-1.7c1.5-.9 2.5-2.3 2.5-3.9zm-8-1.2a.8.8 0 1 1 0 1.6.8.8 0 0 1 0-1.6zm4 0a.8.8 0 1 1 0 1.6.8.8 0 0 1 0-1.6z"/>
        </svg>
        <?= e($buttonText) ?>
    </a>
<?php else: ?>
    <a class="nb-oauth-btn nb-oauth-btn--wechat is-off" href="javascript:;" onclick="return false;"
       title="管理员还没配置微信开放平台的 AppID / AppSecret">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#b8c0cf" d="M8.7 3C4.9 3 1.8 5.6 1.8 8.8c0 1.8 1 3.4 2.6 4.5l-.7 2.1 2.4-1.2c.8.2 1.7.4 2.6.4h.6a5 5 0 0 1-.2-1.4c0-3 2.9-5.5 6.5-5.5h.6C15.5 5 12.4 3 8.7 3zm-2.3 3.4a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8zm4.6 0a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8z"/>
            <path fill="#b8c0cf" d="M22.2 13.3c0-2.7-2.7-4.9-6-4.9s-6 2.2-6 4.9 2.7 4.9 6 4.9c.7 0 1.4-.1 2-.3l2 1-.5-1.7c1.5-.9 2.5-2.3 2.5-3.9z"/>
        </svg>
        <?= e($buttonText) ?>（未配置）
    </a>
<?php endif; ?>

<script>
(function () {
    if (window.__nbOauthBound) { return; }
    window.__nbOauthBound = true;

    function box() {
        var el = document.querySelector('.nb-oauth-msg');

        if (el) { return el; }

        el = document.createElement('div');
        el.className = 'nb-oauth-msg';
        el.hidden = true;

        // 锚点取「最后一个登录按钮」——包括置灰未配置的那些，提示才会落在最下面
        var links = document.querySelectorAll('.nb-oauth-btn');
        var last = links.length ? links[links.length - 1] : null;

        if (last && last.parentNode) {
            last.parentNode.insertBefore(el, last.nextSibling);
        } else {
            var form = document.querySelector('.auth-form');
            (form || document.body).appendChild(el);
        }

        return el;
    }

    function tip(text, ok) {
        var el = box();

        el.textContent = text;
        el.hidden = false;
        el.style.color = ok ? '#15803d' : '#d64545';
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-oauth]');

        if (!link) { return; }

        event.preventDefault();

        var url = link.getAttribute('href') || '';

        if (!url || url.indexOf('javascript') === 0) { return; }

        var popup = window.open(
            url + (url.indexOf('?') > -1 ? '&' : '?') + 'popup=1',
            'nb-oauth',
            'width=620,height=700,menubar=no,toolbar=no,location=no,status=no'
        );

        if (!popup) {
            location.href = url;
            return;
        }

        link.classList.add('is-loading');
        tip('正在打开授权窗口，完成后会自动返回…', true);

        var timer = setInterval(function () {
            if (popup.closed) {
                clearInterval(timer);
                link.classList.remove('is-loading');
            }
        }, 800);
    });

    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin) { return; }

        var data = event.data;

        if (!data || data.type !== 'nb-oauth-result') { return; }

        if (data.ok) {
            location.href = data.next || '/me';
            return;
        }

        var link = document.querySelector('[data-oauth]');

        if (link) { link.classList.remove('is-loading'); }

        tip(data.msg || '授权失败，请重试', false);
    });
})();
</script>
    <?php
});
