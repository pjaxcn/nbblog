<?php
declare(strict_types=1);

use Nb\Core\Auth;
use Nb\Core\Config;
use Nb\Core\DB;
use Nb\Core\Hook;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;

/** HTML 转义 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 读取 .env 配置 */
function env(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

/** 站点基础路径（子目录部署时为 /sub，根目录为 ''） */
function base_path(): string
{
    return Request::basePath();
}

/** 生成站内 URL */
function url(string $path = ''): string
{
    $base = Request::basePath();
    $path = '/' . ltrim($path, '/');

    if ($path === '/') {
        return $base === '' ? '/' : $base . '/';
    }

    // 动态模式：链接带上 index.php，不依赖服务器伪静态
    if (url_mode() === 'plain') {
        return $base . '/index.php' . $path;
    }

    return $base . $path;
}

/**
 * 静态资源地址（主题截图、封面、上传的图片等）
 *
 * 和 url() 的区别：**永远不带 index.php，也不受 url_mode 影响**。
 * 这类文件由 Web 服务器直接返回，一旦拼成 /index.php/themes/x.png，
 * 请求会被当成 PATH_INFO 丢给路由，结果就是 404（主题缩略图看不到就是这么来的）。
 */
function static_url(string $path = ''): string
{
    $base = Request::basePath();
    $path = '/' . ltrim($path, '/');

    return $base . $path;
}

/**
 * 前端 JS 拼接 AJAX 地址用的前缀
 *
 * pretty（伪静态）→ "/"
 * plain（动态）   → "/index.php/"
 *
 * 模板里写到 body 的 data-base，JS 用它拼接口地址，
 * 这样没配伪静态的站点也能正常发请求，不会因为绝对路径 404。
 */
function url_base(): string
{
    $base = Request::basePath();

    if (url_mode() === 'plain') {
        return $base . '/index.php/';
    }

    return ($base === '' ? '' : $base) . '/';
}

/**
 * 连接方式：pretty（伪静态） / plain（动态 index.php）
 *
 * 设置为 auto 时按当前请求判断——这次是从 /index.php/... 进来的就沿用动态地址，
 * 否则用伪静态，避免没配重写的服务器上所有链接都 404。
 */
function url_mode(): string
{
    $mode = 'auto';

    try {
        $mode = (string) setting('site.url_mode', 'auto');
    } catch (\Throwable) {
        $mode = 'auto';
    }

    if ($mode === 'pretty' || $mode === 'plain') {
        return $mode;
    }

    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

    return str_contains($uri, '/index.php') ? 'plain' : 'pretty';
}

/**
 * 前台主题资源 URL：themes/{主题}/assets/xxx
 * 子主题没有的资源自动回落到父主题
 */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $base = Request::basePath();

    foreach (\Nb\Model\ThemeModel::chain() as $theme) {
        $file = NB_ROOT . '/themes/' . $theme . '/assets/' . $path;

        if (is_file($file)) {
            return $base . '/themes/' . $theme . '/assets/' . $path . '?v=' . NB_VERSION . '.' . filemtime($file);
        }
    }

    return $base . '/themes/' . \Nb\Model\ThemeModel::active() . '/assets/' . $path . '?v=' . NB_VERSION;
}

/** 后台资源 URL：app/views/admin/assets/xxx（与主题无关，带文件时间戳避免缓存） */
function admin_asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = NB_ROOT . '/app/views/admin/assets/' . $path;
    $ver  = is_file($file) ? NB_VERSION . '.' . filemtime($file) : NB_VERSION;

    // 静态文件不走 url()，动态模式下也不该带 index.php
    return Request::basePath() . '/app/views/admin/assets/' . $path . '?v=' . $ver;
}

/** 渲染视图 */
function view(string $template, array $data = [], ?string $layout = 'layout'): Response
{
    return View::render($template, $data, $layout);
}

/** 渲染主题片段（返回 HTML） */
function partial(string $name, array $data = []): string
{
    return View::partial($name, $data);
}

/** 分页地址（保留当前查询参数） */
function page_url(int $page): string
{
    $query         = $_GET;
    $query['page'] = $page;
    $path          = trim(Request::capture()->path(), '/');

    return url($path) . '?' . http_build_query($query);
}

/** 格式化日期 */
function format_date(?string $datetime, string $format = 'Y-m-d'): string
{
    $time = $datetime === null || $datetime === '' ? false : strtotime($datetime);

    return $time === false ? '' : date($format, $time);
}

/** 跳转响应 */
function redirect(string $to, int $status = 302): Response
{
    return Response::redirect($to, $status);
}

/** 读取站点设置（整表缓存，单次请求内只查一次） */
function setting(?string $key = null, mixed $default = null): mixed
{
    static $cache = null;

    if ($cache === null) {
        $cache = [];
        try {
            foreach (DB::table('settings')->get() as $row) {
                $cache[(string) $row['item_key']] = $row['item_value'];
            }
        } catch (\Throwable) {
            $cache = [];
        }
    }

    if ($key === null) {
        return $cache;
    }

    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

/** 触发钩子并返回输出（模板注入点） */
function hook(string $name, array $args = []): string
{
    return Hook::render($name, $args);
}

/** 点赞去重指纹：登录用户按用户，游客按 IP */
function like_hash(): string
{
    $userId = (int) (Auth::id() ?? 0);

    if ($userId > 0) {
        return 'u' . $userId;
    }

    return 'i' . sha1(Request::capture()->ip());
}

/** 读取当前主题配置项（theme.json 中声明） */
function theme_option(string $key, mixed $default = null): mixed
{
    return \Nb\Model\ThemeModel::option($key, $default);
}

/** CSRF token */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf'];
}

/** CSRF 隐藏域 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** 校验 CSRF token */
function csrf_verify(?string $token = null): bool
{
    $token ??= $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (!is_string($token) || $token === '') {
        return false;
    }

    return hash_equals((string) ($_SESSION['_csrf'] ?? ''), $token);
}

// ---------------------------------------------------------------- 评论验证（防灌水）
/** 评论验证模式：off / math */
function comment_verify_mode(): string
{
    try {
        return (string) setting('comment.verify', 'off') === 'math' ? 'math' : 'off';
    } catch (\Throwable) {
        return 'off';
    }
}

/** 生成一道算术题并存进 session（每次渲染表单都会刷新） */
function comment_captcha(): array
{
    $a = random_int(1, 9);
    $b = random_int(1, 9);

    $_SESSION['comment_captcha']      = (string) ($a + $b);
    $_SESSION['comment_captcha_time'] = time();

    return ['a' => $a, 'b' => $b];
}

/**
 * 校验算术题答案
 *
 * 注意：答错时**不能**清掉 session 里的答案。
 * 否则用户手滑算错一次之后，表单还是原来那道题，但服务端已经没有答案，怎么填都通不过。
 * 只有答对（或超时）才清除，答错允许用同一道题重试。
 */
function comment_captcha_verify(string $answer): bool
{
    $expect = (string) ($_SESSION['comment_captcha'] ?? '');
    $time   = (int) ($_SESSION['comment_captcha_time'] ?? 0);

    if ($expect === '') {
        return false;
    }

    // 30 分钟没提交就算过期
    if ($time !== 0 && (time() - $time) > 1800) {
        unset($_SESSION['comment_captcha'], $_SESSION['comment_captcha_time']);

        return false;
    }

    if (trim($answer) !== $expect) {
        return false;
    }

    unset($_SESSION['comment_captcha'], $_SESSION['comment_captcha_time']);

    return true;
}

/* ------------------------------------------------------------------ 登录验证码（防爆破） */

/**
 * 生成一道登录用算术题
 *
 * 和评论验证码分开存 session，互不干扰；额外把 a / b 也存下来，
 * 这样答错后重新渲染表单还能显示同一道题（配合「答错不清答案」）。
 */
function login_captcha(): array
{
    $a = random_int(1, 9);
    $b = random_int(1, 9);

    $_SESSION['login_captcha']      = (string) ($a + $b);
    $_SESSION['login_captcha_time'] = time();
    $_SESSION['login_captcha_show'] = [$a, $b];

    return ['a' => $a, 'b' => $b];
}

/** 取当前还没过期的题目，没有（或已过期）返回 null */
function login_captcha_current(): ?array
{
    $show = $_SESSION['login_captcha_show'] ?? null;
    $time = (int) ($_SESSION['login_captcha_time'] ?? 0);

    if (!is_array($show) || count($show) !== 2 || $time === 0 || (time() - $time) > 1800) {
        return null;
    }

    return ['a' => (int) $show[0], 'b' => (int) $show[1]];
}

/** 渲染验证码时用：有未过期的题就复用，没有才新出一道 */
function login_captcha_render(): array
{
    return login_captcha_current() ?? login_captcha();
}

/**
 * 校验登录验证码
 *
 * 与评论验证码同样的策略：答错**不清** session，允许用同一道题重试，
 * 只有答对或超时才清除，否则用户算错一次就再也登不进来。
 */
function login_captcha_verify(string $answer): bool
{
    $expect = (string) ($_SESSION['login_captcha'] ?? '');
    $time   = (int) ($_SESSION['login_captcha_time'] ?? 0);

    if ($expect === '') {
        return false;
    }

    if ($time !== 0 && (time() - $time) > 1800) {
        unset($_SESSION['login_captcha'], $_SESSION['login_captcha_time'], $_SESSION['login_captcha_show']);

        return false;
    }

    if (trim($answer) !== $expect) {
        return false;
    }

    unset($_SESSION['login_captcha'], $_SESSION['login_captcha_time'], $_SESSION['login_captcha_show']);

    return true;
}

/** 评论表情：分组列出，供模板渲染 */
function comment_emoji_groups(): array
{
    return [
        '笑脸' => ['😀', '😄', '😁', '😆', '😅', '😂', '🤣', '😊', '😇', '🙂', '😉', '😍', '🥰', '😘', '😜', '🤪', '😎', '🤓', '🤔', '🤨', '😐', '😶', '🙄', '😏', '😴', '😪', '😮', '😲', '😱', '😭', '😤', '😡', '🥺', '😳'],
        '手势' => ['👍', '👎', '👏', '🙌', '🙏', '💪', '👌', '✌️', '🤝', '👋', '🤙', '👀'],
        '爱心' => ['❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '💔', '💕', '💖', '💗', '💯'],
        '其他' => ['🎉', '🎊', '🔥', '✨', '⭐', '🌟', '💡', '📌', '🎁', '🍀', '🌈', '☕', '🍺', '🌙', '☀️', '🚀'],
    ];
}

/** 当前登录用户 */
function auth_user(): ?array
{
    return Auth::user();
}

/** 是否已登录 */
function auth_check(): bool
{
    return Auth::check();
}

/** 写入一次性提示消息 */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** 取出并清空提示消息 */
function flash_pull(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);

    return $messages;
}

/** 调试输出并中断 */
function dd(mixed ...$args): never
{
    foreach ($args as $arg) {
        echo '<pre style="background:#111;color:#0f0;padding:12px;overflow:auto">';
        var_export($arg);
        echo '</pre>';
    }
    exit;
}
