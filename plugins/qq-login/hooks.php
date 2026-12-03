<?php
/**
 * 插件：QQ 登录（QQ 互联 OAuth2.0）
 *
 * - GET /auth/qq           发起授权
 * - GET /auth/qq/callback  授权回调，换 token、取 openid、绑定或创建账号
 * - theme.auth.extra       在登录框下方输出「QQ 登录」按钮
 */

declare(strict_types=1);

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Hook;
use Nb\Core\Log;
use Nb\Model\PluginModel;

$nbQQ = 'qq-login';

/** 插件配置 */
$nbQQOpt = static function (string $key, string $default = '') use ($nbQQ): string {
    try {
        return trim((string) PluginModel::option($nbQQ, $key, $default));
    } catch (\Throwable) {
        return $default;
    }
};

$nbQQAppId  = $nbQQOpt('app_id');
$nbQQAppKey = $nbQQOpt('app_key');

/** 回调地址：配置优先，否则用当前域名拼 */
$nbQQCallback = static function () use ($nbQQOpt): string {
    $custom = $nbQQOpt('redirect_uri');

    if ($custom !== '') {
        return $custom;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

    return $scheme . '://' . $host . url('/auth/qq/callback');
};

/** 极简 GET 请求 */
$nbQQHttpGet = static function (string $url): string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'nbblog-qq-login/1.0',
        ]);
        $body = curl_exec($ch);
        curl_close($ch);

        return is_string($body) ? $body : '';
    }

    $body = @file_get_contents($url);

    return is_string($body) ? $body : '';
};

/** 解析 JSON 或 JSONP */
$nbQQJson = static function (string $raw): array {
    $raw = trim($raw);

    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);

    if (is_array($decoded)) {
        return $decoded;
    }

    // callback( {...} );  或  callback({...});
    if (preg_match('/\((\{.*\})\)/s', $raw, $match)) {
        $decoded = json_decode($match[1], true);

        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
};

/** 首次使用自动建表 */
$nbQQEnsureTable = static function (): void {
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
        Log::error('QQ 登录建表失败', ['message' => $e->getMessage()]);
    }
};

$nbQQPath   = rtrim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');
$nbQQMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ---------------------------------------------------------------- 发起授权
if ($nbQQMethod === 'GET' && $nbQQPath === '/auth/qq') {
    if ($nbQQAppId === '' || $nbQQAppKey === '') {
        flash('error', 'QQ 登录还没配置 APP ID / APP Key，请到后台「插件 → QQ 登录」里填写');

        header('Location: ' . url('/'), true, 302);
        exit;
    }

    $state = bin2hex(random_bytes(16));

    $_SESSION['qq_oauth_state'] = $state;
    $_SESSION['qq_oauth_next']  = (string) ($_GET['next'] ?? '');

    // 个人中心「绑定」模式：把 openid 绑到当前登录账号，而不是登录
    if (isset($_GET['bind']) && Auth::check()) {
        $_SESSION['qq_oauth_bind'] = (int) Auth::id();
    }

    // 弹窗授权模式：回调页通过 postMessage 通知主页面，不整页跳转
    if (isset($_GET['popup'])) {
        $_SESSION['qq_oauth_popup'] = 1;
    }

    $authorize = 'https://graph.qq.com/oauth2.0/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id'     => $nbQQAppId,
        'redirect_uri'  => $nbQQCallback(),
        'state'         => $state,
        'scope'         => 'get_user_info',
    ]);

    header('Location: ' . $authorize, true, 302);
    exit;
}

// ---------------------------------------------------------------- 回调
if ($nbQQMethod === 'GET' && $nbQQPath === '/auth/qq/callback') {
    /** 弹窗模式下输出关闭页并 postMessage，否则走普通 flash + 跳转 */
    $finish = static function (bool $ok, string $message, string $next = '/me'): void {
        $popup = !empty($_SESSION['qq_oauth_popup']);

        unset($_SESSION['qq_oauth_popup']);

        if (!$popup) {
            flash($ok ? 'success' : 'error', $message);

            header('Location: ' . url($next), true, 302);
            exit;
        }

        $payload = json_encode([
            'type'     => 'nb-oauth-result',
            'provider' => 'qq',
            'ok'       => $ok,
            'msg'      => $message,
            'next'     => url($next),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<title>QQ 登录</title><meta name="viewport" content="width=device-width,initial-scale=1">'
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

    if ($nbQQAppId === '' || $nbQQAppKey === '') {
        $fail('QQ 登录还没配置 APP ID / APP Key');
    }

    if (!empty($_GET['error']) || !empty($_GET['error_description'])) {
        $fail('QQ 授权未通过：' . (string) ($_GET['error_description'] ?? $_GET['error']));
    }

    $code  = (string) ($_GET['code'] ?? '');
    $state = (string) ($_GET['state'] ?? '');
    $saved = (string) ($_SESSION['qq_oauth_state'] ?? '');
    $next  = (string) ($_SESSION['qq_oauth_next'] ?? '');

    unset($_SESSION['qq_oauth_state'], $_SESSION['qq_oauth_next']);

    if ($code === '' || $saved === '' || !hash_equals($saved, $state)) {
        $fail('登录状态已失效，请重新点击 QQ 登录');
    }

    // 1. code 换 access_token
    $tokenRaw = $nbQQHttpGet('https://graph.qq.com/oauth2.0/token?' . http_build_query([
        'grant_type'    => 'authorization_code',
        'client_id'     => $nbQQAppId,
        'client_secret' => $nbQQAppKey,
        'code'          => $code,
        'redirect_uri'  => $nbQQCallback(),
        'fmt'           => 'json',
    ]));

    $tokenData   = $nbQQJson($tokenRaw);
    $accessToken = (string) ($tokenData['access_token'] ?? '');

    if ($accessToken === '') {
        // QQ 有时返回 querystring：access_token=xxx&expires_in=7776000
        parse_str($tokenRaw, $parsed);
        $accessToken = (string) ($parsed['access_token'] ?? '');
    }

    if ($accessToken === '') {
        Log::warning('QQ 登录换取 token 失败', ['response' => mb_substr($tokenRaw, 0, 300)]);
        $fail('获取 access_token 失败，请稍后重试');
    }

    // 2. 取 openid
    $meRaw  = $nbQQHttpGet('https://graph.qq.com/oauth2.0/me?access_token=' . urlencode($accessToken) . '&fmt=json');
    $meData = $nbQQJson($meRaw);
    $openid = (string) ($meData['openid'] ?? '');

    if ($openid === '') {
        Log::warning('QQ 登录取 openid 失败', ['response' => mb_substr($meRaw, 0, 300)]);
        $fail('获取 QQ 账号信息失败，请稍后重试');
    }

    // 3. 取用户资料（失败不阻断）
    $infoRaw   = $nbQQHttpGet('https://graph.qq.com/user/get_user_info?access_token=' . urlencode($accessToken)
        . '&oauth_consumer_key=' . urlencode($nbQQAppId) . '&openid=' . urlencode($openid));
    $infoData  = $nbQQJson($infoRaw);
    $qqName    = trim((string) ($infoData['nickname'] ?? ''));
    $qqAvatar  = trim((string) ($infoData['figureurl_qq_2'] ?? ($infoData['figureurl_qq_1'] ?? ($infoData['figureurl_2'] ?? ''))));

    $nbQQEnsureTable();

    // 3.5 绑定模式：把 QQ 绑到当前登录的账号
    $bindUid = (int) ($_SESSION['qq_oauth_bind'] ?? 0);
    unset($_SESSION['qq_oauth_bind']);

    if ($bindUid > 0 && Auth::check() && (int) Auth::id() === $bindUid) {
        $used = DB::table('user_oauth')->where('provider', 'qq')->where('openid', $openid)->first();

        if ($used !== null && (int) $used['user_id'] !== $bindUid) {
            $fail('这个 QQ 已经绑定过其它本站账号，请先在那个账号里解绑');
        }

        $mine    = DB::table('user_oauth')->where('provider', 'qq')->where('user_id', $bindUid)->first();
        $payload = [
            'provider' => 'qq',
            'openid'   => $openid,
            'nickname' => mb_substr($qqName, 0, 80),
            'avatar'   => mb_substr($qqAvatar, 0, 255),
        ];

        if ($mine !== null) {
            DB::table('user_oauth')->where('id', (int) $mine['id'])->update($payload);
        } else {
            $payload['user_id']     = $bindUid;
            $payload['create_time'] = date('Y-m-d H:i:s');
            DB::table('user_oauth')->insert($payload);
        }

        Log::info('绑定 QQ 账号', ['user' => $bindUid, 'openid' => $openid]);

        $finish(true, 'QQ 已绑定到当前账号', '/me');
    }

    // 4. 已有绑定 → 直接登录
    $bind = DB::table('user_oauth')->where('provider', 'qq')->where('openid', $openid)->first();

    if ($bind !== null) {
        $user = DB::table('users')->where('id', (int) $bind['user_id'])->first();

        if ($user === null || (int) $user['status'] !== 1) {
            $fail('绑定的账号不存在或已被禁用');
        }

        DB::table('user_oauth')->where('id', (int) $bind['id'])->update([
            'nickname' => mb_substr($qqName !== '' ? $qqName : (string) $bind['nickname'], 0, 80),
            'avatar'   => mb_substr($qqAvatar, 0, 255),
        ]);

        Auth::login($user);

        Log::info('QQ 登录成功', ['user' => (int) $user['id'], 'openid' => $openid]);

        $finish(true, 'QQ 登录成功，欢迎回来', $next !== '' ? $next : '/me');
    }

    // 5. 未绑定 → 按配置决定是否自动注册
    if ($nbQQOpt('auto_register', '1') !== '1') {
        $fail('这个 QQ 还没有绑定账号，请先用账号密码登录后在个人中心绑定');
    }

    // 生成唯一用户名
    $baseName = 'qq_' . substr(md5($openid), 0, 8);
    $username = $baseName;
    $suffix   = 1;

    while (DB::table('users')->where('username', $username)->count() > 0) {
        $username = $baseName . $suffix;
        $suffix++;

        if ($suffix > 99) {
            break;
        }
    }

    $nickname = $qqName !== '' ? mb_substr($qqName, 0, 50) : $username;

    $userId = (int) DB::table('users')->insert([
        'username'       => $username,
        'email'          => $username . '@qq.local',
        'password'       => password_hash(bin2hex(random_bytes(10)), PASSWORD_DEFAULT),
        'nickname'       => $nickname,
        'avatar'         => mb_substr($qqAvatar, 0, 255),
        'bio'            => '',
        'role_id'        => 0,
        'status'         => 1,
        'last_login_ip'  => '',
        'auth_version'   => 0,
        'create_time'    => date('Y-m-d H:i:s'),
        'update_time'    => date('Y-m-d H:i:s'),
    ]);

    if ($userId <= 0) {
        $fail('创建账号失败，请稍后重试');
    }

    DB::table('user_oauth')->insert([
        'user_id'     => $userId,
        'provider'    => 'qq',
        'openid'      => $openid,
        'nickname'    => mb_substr($qqName, 0, 80),
        'avatar'      => mb_substr($qqAvatar, 0, 255),
        'create_time' => date('Y-m-d H:i:s'),
    ]);

    $user = DB::table('users')->where('id', $userId)->first();

    if ($user === null) {
        $fail('创建账号后读取失败，请稍后重试');
    }

    Auth::login($user);

    Log::info('QQ 首次登录并创建账号', ['user' => $userId, 'openid' => $openid]);

    $finish(true, '已用 QQ 创建账号并登录：' . $nickname, $next !== '' ? $next : '/me');
}

// ---------------------------------------------------------------- 登录框里的按钮
Hook::add('theme.auth.extra', static function () use ($nbQQOpt, $nbQQAppId, $nbQQAppKey): void {
    $buttonText = $nbQQOpt('button_text', '用 QQ 登录');
    $configured = $nbQQAppId !== '' && $nbQQAppKey !== '';
    $next       = (string) ($_GET['next'] ?? '');
    $href       = url('/auth/qq') . ($next !== '' ? '?next=' . rawurlencode($next) : '');
    ?>
<style>
.nb-oauth-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;height:42px;margin-top:10px;border:1px solid var(--line,var(--border,#e5e7eb));border-radius:10px;background:#fff;color:#1a1f2b;font-family:inherit;font-size:14px;font-weight:500;text-decoration:none;transition:border-color .16s,box-shadow .16s,transform .16s}
.nb-oauth-btn--qq:hover{border-color:#12b7f5;box-shadow:0 4px 14px -8px rgba(18,183,245,.8);color:#0b8ec4}
.nb-oauth-btn svg{width:18px;height:18px;flex:0 0 auto}
.nb-oauth-sep{display:flex;align-items:center;gap:10px;margin:14px 0 2px;color:var(--faint,#9aa2b4);font-size:12px}
.nb-oauth-sep::before,.nb-oauth-sep::after{content:"";flex:1;height:1px;background:var(--line,var(--border,#eef1f7))}
.nb-oauth-btn.is-off{opacity:.55;cursor:not-allowed}
.nb-oauth-btn.is-loading{opacity:.6;pointer-events:none}
.nb-oauth-sep ~ .nb-oauth-sep{display:none}
.nb-oauth-msg{margin-top:10px;font-size:12.5px;line-height:1.7;color:#d64545;text-align:center}
.nb-oauth-msg[hidden]{display:none}
.nb-oauth-msg ~ .nb-oauth-msg{display:none}
</style>

<div class="nb-oauth-sep">或</div>

<?php if ($configured): ?>
    <a class="nb-oauth-btn nb-oauth-btn--qq" href="<?= e($href) ?>" rel="nofollow" data-oauth="qq">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#12b7f5" d="M12 2c3.2 0 5.6 2.4 5.6 5.6 0 .9-.1 1.8-.4 2.6 1.2 1.6 2.3 3.6 2.6 5.1.2 1-.1 1.6-.7 1.6-.5 0-1-.5-1.6-1.3.2.9.3 1.7.3 2.3 0 1.5-.8 2.4-2 2.9.5.4.8.9.8 1.4 0 .9-1.1 1.5-2.6 1.5-1 0-1.9-.3-2.5-.8-.3.1-.9.2-1.5.2s-1.2-.1-1.5-.2c-.6.5-1.5.8-2.5.8-1.5 0-2.6-.6-2.6-1.5 0-.5.3-1 .8-1.4-1.2-.5-2-1.4-2-2.9 0-.6.1-1.4.3-2.3-.6.8-1.1 1.3-1.6 1.3-.6 0-.9-.6-.7-1.6.3-1.5 1.4-3.5 2.6-5.1-.3-.8-.4-1.7-.4-2.6C6.4 4.4 8.8 2 12 2z"/>
        </svg>
        <?= e($buttonText) ?>
    </a>
<?php else: ?>
    <a class="nb-oauth-btn nb-oauth-btn--qq is-off" href="javascript:;" onclick="return false;" title="管理员还没配置 QQ 互联的 APP ID / APP Key">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#b8c0cf" d="M12 2c3.2 0 5.6 2.4 5.6 5.6 0 .9-.1 1.8-.4 2.6 1.2 1.6 2.3 3.6 2.6 5.1.2 1-.1 1.6-.7 1.6-.5 0-1-.5-1.6-1.3.2.9.3 1.7.3 2.3 0 1.5-.8 2.4-2 2.9.5.4.8.9.8 1.4 0 .9-1.1 1.5-2.6 1.5-1 0-1.9-.3-2.5-.8-.3.1-.9.2-1.5.2s-1.2-.1-1.5-.2c-.6.5-1.5.8-2.5.8-1.5 0-2.6-.6-2.6-1.5 0-.5.3-1 .8-1.4-1.2-.5-2-1.4-2-2.9 0-.6.1-1.4.3-2.3-.6.8-1.1 1.3-1.6 1.3-.6 0-.9-.6-.7-1.6.3-1.5 1.4-3.5 2.6-5.1-.3-.8-.4-1.7-.4-2.6C6.4 4.4 8.8 2 12 2z"/>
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
            location.href = url;   // 弹窗被拦截就退回整页跳转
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
