<?php
/**
 * 插件：GitHub 登录（GitHub OAuth App）
 *
 * - GET /auth/github           发起授权
 * - GET /auth/github/callback  回调：code 换 token、取用户资料、绑定或创建账号
 * - theme.auth.extra           登录框里输出「GitHub 登录」按钮
 */

declare(strict_types=1);

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Hook;
use Nb\Core\Log;
use Nb\Model\PluginModel;

$nbGh = 'github-login';

$nbGhOpt = static function (string $key, string $default = '') use ($nbGh): string {
    try {
        return trim((string) PluginModel::option($nbGh, $key, $default));
    } catch (\Throwable) {
        return $default;
    }
};

$nbGhClientId = $nbGhOpt('client_id');
$nbGhSecret   = $nbGhOpt('client_secret');

$nbGhCallback = static function () use ($nbGhOpt): string {
    $custom = $nbGhOpt('redirect_uri');

    if ($custom !== '') {
        return $custom;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

    return $scheme . '://' . $host . url('/auth/github/callback');
};

/** 请求 GitHub API，返回 [body, httpCode] */
$nbGhRequest = static function (string $url, array $headers = [], ?array $post = null): array {
    $headers[] = 'Accept: application/json';
    $headers[] = 'User-Agent: nbblog-github-login/1.0';

    if (!function_exists('curl_init')) {
        $options = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => implode("\r\n", $headers), 'timeout' => 12, 'ignore_errors' => true]];

        if ($post !== null) {
            $options['http']['content'] = http_build_query($post);
            $options['http']['header'] .= "\r\nContent-Type: application/x-www-form-urlencoded";
        }

        $body = @file_get_contents($url, false, stream_context_create($options));

        return [is_string($body) ? $body : '', 0];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER     => $headers,
    ]);

    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }

    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [is_string($body) ? $body : '', $code];
};

$nbGhJson = static function (string $raw): array {
    $decoded = json_decode(trim($raw), true);

    return is_array($decoded) ? $decoded : [];
};

$nbGhEnsureTable = static function (): void {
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
        Log::error('GitHub 登录建表失败', ['message' => $e->getMessage()]);
    }
};

$nbGhPath   = rtrim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');
$nbGhMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ---------------------------------------------------------------- 发起授权
if ($nbGhMethod === 'GET' && $nbGhPath === '/auth/github') {
    if ($nbGhClientId === '' || $nbGhSecret === '') {
        flash('error', 'GitHub 登录还没配置 Client ID / Client Secret，请到后台「插件 → GitHub 登录」里填写');

        header('Location: ' . url('/'), true, 302);
        exit;
    }

    $state = bin2hex(random_bytes(16));

    $_SESSION['github_oauth_state'] = $state;
    $_SESSION['github_oauth_next']  = (string) ($_GET['next'] ?? '');

    // 个人中心「绑定」模式
    if (isset($_GET['bind']) && Auth::check()) {
        $_SESSION['github_oauth_bind'] = (int) Auth::id();
    }

    // 弹窗授权模式
    if (isset($_GET['popup'])) {
        $_SESSION['github_oauth_popup'] = 1;
    }

    $authorize = 'https://github.com/login/oauth/authorize?' . http_build_query([
        'client_id'    => $nbGhClientId,
        'redirect_uri' => $nbGhCallback(),
        'scope'        => 'read:user user:email',
        'state'        => $state,
        'allow_signup' => 'true',
    ]);

    header('Location: ' . $authorize, true, 302);
    exit;
}

// ---------------------------------------------------------------- 回调
if ($nbGhMethod === 'GET' && $nbGhPath === '/auth/github/callback') {
    /** 弹窗模式下输出关闭页并 postMessage，否则 flash + 跳转 */
    $finish = static function (bool $ok, string $message, string $next = '/me'): void {
        $popup = !empty($_SESSION['github_oauth_popup']);

        unset($_SESSION['github_oauth_popup']);

        if (!$popup) {
            flash($ok ? 'success' : 'error', $message);

            header('Location: ' . url($next), true, 302);
            exit;
        }

        $payload = json_encode([
            'type'     => 'nb-oauth-result',
            'provider' => 'github',
            'ok'       => $ok,
            'msg'      => $message,
            'next'     => url($next),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<title>GitHub 登录</title><meta name="viewport" content="width=device-width,initial-scale=1">'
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

    if ($nbGhClientId === '' || $nbGhSecret === '') {
        $fail('GitHub 登录还没配置 Client ID / Client Secret');
    }

    if (!empty($_GET['error'])) {
        $fail('GitHub 授权未通过：' . (string) ($_GET['error_description'] ?? $_GET['error']));
    }

    $code  = (string) ($_GET['code'] ?? '');
    $state = (string) ($_GET['state'] ?? '');
    $saved = (string) ($_SESSION['github_oauth_state'] ?? '');
    $next  = (string) ($_SESSION['github_oauth_next'] ?? '');

    unset($_SESSION['github_oauth_state'], $_SESSION['github_oauth_next']);

    if ($code === '' || $saved === '' || !hash_equals($saved, $state)) {
        $fail('登录状态已失效，请重新点击 GitHub 登录');
    }

    // 1. code 换 access_token
    [$tokenRaw, $tokenCode] = $nbGhRequest('https://github.com/login/oauth/access_token', [], [
        'client_id'     => $nbGhClientId,
        'client_secret' => $nbGhSecret,
        'code'          => $code,
        'redirect_uri'  => $nbGhCallback(),
    ]);

    $tokenData   = $nbGhJson($tokenRaw);
    $accessToken = (string) ($tokenData['access_token'] ?? '');

    if ($accessToken === '') {
        Log::warning('GitHub 登录换 token 失败', ['code' => $tokenCode, 'response' => mb_substr($tokenRaw, 0, 300)]);
        $fail('获取 GitHub 授权失败：' . (string) ($tokenData['error_description'] ?? '请稍后重试'));
    }

    // 2. 取用户资料
    [$userRaw] = $nbGhRequest('https://api.github.com/user', [
        'Authorization: Bearer ' . $accessToken,
    ]);

    $profile = $nbGhJson($userRaw);
    $openid  = (string) ($profile['id'] ?? '');

    if ($openid === '') {
        Log::warning('GitHub 登录取用户失败', ['response' => mb_substr($userRaw, 0, 300)]);
        $fail('获取 GitHub 用户信息失败，请稍后重试');
    }

    $login    = trim((string) ($profile['login'] ?? ''));
    $nickname = trim((string) ($profile['name'] ?? ''));
    $avatar   = trim((string) ($profile['avatar_url'] ?? ''));
    $email    = trim((string) ($profile['email'] ?? ''));

    // 3. 邮箱可能是私密的，单独取一次
    if ($email === '') {
        [$mailRaw] = $nbGhRequest('https://api.github.com/user/emails', [
            'Authorization: Bearer ' . $accessToken,
        ]);

        foreach ($nbGhJson($mailRaw) as $item) {
            if (!is_array($item)) {
                continue;
            }

            if (!empty($item['primary']) && !empty($item['verified'])) {
                $email = trim((string) ($item['email'] ?? ''));
                break;
            }
        }
    }

    $nbGhEnsureTable();

    // 3.5 绑定模式
    $bindUid = (int) ($_SESSION['github_oauth_bind'] ?? 0);
    unset($_SESSION['github_oauth_bind']);

    if ($bindUid > 0 && Auth::check() && (int) Auth::id() === $bindUid) {
        $used = DB::table('user_oauth')->where('provider', 'github')->where('openid', $openid)->first();

        if ($used !== null && (int) $used['user_id'] !== $bindUid) {
            $fail('这个 GitHub 账号已经绑定过其它本站账号，请先在那个账号里解绑');
        }

        $mine    = DB::table('user_oauth')->where('provider', 'github')->where('user_id', $bindUid)->first();
        $payload = [
            'provider' => 'github',
            'openid'   => $openid,
            'nickname' => mb_substr($nickname !== '' ? $nickname : $login, 0, 80),
            'avatar'   => mb_substr($avatar, 0, 255),
        ];

        if ($mine !== null) {
            DB::table('user_oauth')->where('id', (int) $mine['id'])->update($payload);
        } else {
            $payload['user_id']     = $bindUid;
            $payload['create_time'] = date('Y-m-d H:i:s');
            DB::table('user_oauth')->insert($payload);
        }

        Log::info('绑定 GitHub 账号', ['user' => $bindUid, 'openid' => $openid]);

        $finish(true, 'GitHub 已绑定到当前账号', '/me');
    }

    // 4. 已绑定 → 直接登录
    $bind = DB::table('user_oauth')->where('provider', 'github')->where('openid', $openid)->first();

    if ($bind !== null) {
        $user = DB::table('users')->where('id', (int) $bind['user_id'])->first();

        if ($user === null || (int) $user['status'] !== 1) {
            $fail('绑定的账号不存在或已被禁用');
        }

        DB::table('user_oauth')->where('id', (int) $bind['id'])->update([
            'nickname' => mb_substr($nickname !== '' ? $nickname : $login, 0, 80),
            'avatar'   => mb_substr($avatar, 0, 255),
        ]);

        Auth::login($user);

        Log::info('GitHub 登录成功', ['user' => (int) $user['id'], 'openid' => $openid]);

        $finish(true, 'GitHub 登录成功，欢迎回来', $next !== '' ? $next : '/me');
    }

    // 5. 未绑定
    if ($nbGhOpt('auto_register', '1') !== '1') {
        $fail('这个 GitHub 账号还没有绑定本站账号，请先用账号密码登录后在个人中心绑定');
    }

    $baseName = 'gh_' . ($login !== '' ? preg_replace('/[^A-Za-z0-9_-]/', '', $login) : substr(md5($openid), 0, 8));
    $baseName = mb_substr($baseName, 0, 16);
    $username = $baseName;
    $suffix   = 1;

    while (DB::table('users')->where('username', $username)->count() > 0) {
        $username = $baseName . $suffix;
        $suffix++;

        if ($suffix > 99) {
            break;
        }
    }

    // 邮箱优先用 GitHub 的，已被占用就退化为 noreply
    if ($email === '' || DB::table('users')->where('email', $email)->count() > 0) {
        $email = $username . '@users.noreply.github.com';
    }

    $n = 1;

    while (DB::table('users')->where('email', $email)->count() > 0) {
        $email = $username . $n . '@users.noreply.github.com';
        $n++;

        if ($n > 99) {
            break;
        }
    }

    $nickname = $nickname !== '' ? mb_substr($nickname, 0, 50) : ($login !== '' ? $login : $username);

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
        'provider'    => 'github',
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

    Log::info('GitHub 首次登录并创建账号', ['user' => $userId, 'openid' => $openid]);

    $finish(true, '已用 GitHub 创建账号并登录：' . $nickname, $next !== '' ? $next : '/me');
}

// ---------------------------------------------------------------- 登录框按钮
Hook::add('theme.auth.extra', static function () use ($nbGhOpt, $nbGhClientId, $nbGhSecret): void {
    $buttonText = $nbGhOpt('button_text', 'GitHub 登录');
    $configured = $nbGhClientId !== '' && $nbGhSecret !== '';
    $next       = (string) ($_GET['next'] ?? '');
    $href       = url('/auth/github') . ($next !== '' ? '?next=' . rawurlencode($next) : '');
    ?>
<style>
.nb-oauth-sep{display:flex;align-items:center;gap:10px;margin:12px 0 2px;color:var(--faint,#9aa2b4);font-size:12px}
.nb-oauth-sep::before,.nb-oauth-sep::after{content:"";flex:1;height:1px;background:var(--line,var(--border,#eef1f7))}
.nb-oauth-sep ~ .nb-oauth-sep{display:none}
.nb-oauth-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;height:42px;margin-top:10px;border:1px solid var(--line,var(--border,#e5e7eb));border-radius:10px;background:#fff;color:#1a1f2b;font-family:inherit;font-size:14px;font-weight:500;text-decoration:none;transition:border-color .16s,box-shadow .16s,color .16s}
.nb-oauth-btn:hover{box-shadow:0 4px 14px -8px rgba(20,30,60,.4)}
.nb-oauth-btn svg{width:18px;height:18px;flex:0 0 auto}
.nb-oauth-btn--github:hover{border-color:#24292f;color:#24292f}
.nb-oauth-btn.is-off{opacity:.55;cursor:not-allowed}
.nb-oauth-btn.is-loading{opacity:.6;pointer-events:none}
.nb-oauth-msg{margin-top:10px;font-size:12.5px;line-height:1.7;color:#d64545;text-align:center}
.nb-oauth-msg[hidden]{display:none}
.nb-oauth-msg ~ .nb-oauth-msg{display:none}
</style>

<div class="nb-oauth-sep">或</div>

<?php if ($configured): ?>
    <a class="nb-oauth-btn nb-oauth-btn--github" href="<?= e($href) ?>" rel="nofollow" data-oauth="github">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#24292f" d="M12 2C6.5 2 2 6.6 2 12.2c0 4.5 2.9 8.3 6.8 9.7.5.1.7-.2.7-.5v-1.9c-2.8.6-3.4-1.2-3.4-1.2-.5-1.2-1.1-1.5-1.1-1.5-.9-.6.1-.6.1-.6 1 .1 1.5 1 1.5 1 .9 1.6 2.4 1.1 3 .9.1-.7.4-1.1.6-1.4-2.2-.3-4.6-1.1-4.6-5 0-1.1.4-2 1-2.7-.1-.3-.4-1.3.1-2.7 0 0 .8-.3 2.7 1a9.3 9.3 0 0 1 5 0c1.9-1.3 2.7-1 2.7-1 .5 1.4.2 2.4.1 2.7.6.7 1 1.6 1 2.7 0 3.9-2.3 4.7-4.6 5 .4.3.7 1 .7 2v3c0 .3.2.6.7.5A10.2 10.2 0 0 0 22 12.2C22 6.6 17.5 2 12 2z"/>
        </svg>
        <?= e($buttonText) ?>
    </a>
<?php else: ?>
    <a class="nb-oauth-btn nb-oauth-btn--github is-off" href="javascript:;" onclick="return false;"
       title="管理员还没配置 GitHub OAuth App 的 Client ID / Client Secret">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#b8c0cf" d="M12 2C6.5 2 2 6.6 2 12.2c0 4.5 2.9 8.3 6.8 9.7.5.1.7-.2.7-.5v-1.9c-2.8.6-3.4-1.2-3.4-1.2-.5-1.2-1.1-1.5-1.1-1.5-.9-.6.1-.6.1-.6 1 .1 1.5 1 1.5 1 .9 1.6 2.4 1.1 3 .9.1-.7.4-1.1.6-1.4-2.2-.3-4.6-1.1-4.6-5 0-1.1.4-2 1-2.7-.1-.3-.4-1.3.1-2.7 0 0 .8-.3 2.7 1a9.3 9.3 0 0 1 5 0c1.9-1.3 2.7-1 2.7-1 .5 1.4.2 2.4.1 2.7.6.7 1 1.6 1 2.7 0 3.9-2.3 4.7-4.6 5 .4.3.7 1 .7 2v3c0 .3.2.6.7.5A10.2 10.2 0 0 0 22 12.2C22 6.6 17.5 2 12 2z"/>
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
