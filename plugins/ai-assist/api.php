<?php
/**
 * AI 写作助手 —— 接口入口
 *
 * 独立 PHP 入口（不走框架路由），POST 进来后：
 *   1. 校验登录 + CSRF
 *   2. 把标题、正文、可选分类/话题交给 DeepSeek，要求返回 JSON
 *   3. 本地用 GD 生成 1200×630 渐变封面
 *   4. 返回给前端填表单，**不直接写数据库**
 */
declare(strict_types=1);

define('NB_ROOT', dirname(__DIR__, 2));

require NB_ROOT . '/app/bootstrap.php';

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Model\PluginModel;

require __DIR__ . '/lib/cover.php';
require __DIR__ . '/lib/slug.php';

$PLUGIN_ID = basename(__DIR__);

// ---------------------------------------------------------------- 输出
function aiOut(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function aiFail(string $message, int $status = 200): never
{
    aiOut(['code' => 1, 'msg' => $message], $status);
}

// ---------------------------------------------------------------- 校验
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    aiFail('只接受 POST', 405);
}

if (!Auth::check()) {
    aiFail('请先登录后台', 401);
}

if (!csrf_verify()) {
    aiFail('页面已过期，请刷新后重试', 419);
}

$apiKey = trim((string) PluginModel::option($PLUGIN_ID, 'api_key', ''));

if ($apiKey === '' || !str_starts_with($apiKey, 'sk-')) {
    aiFail('还没配置 DeepSeek API Key，请到「插件 → AI 写作助手 → 设置」里填写');
}

$model = (string) PluginModel::option($PLUGIN_ID, 'model', 'deepseek-chat');
$model = in_array($model, ['deepseek-chat', 'deepseek-reasoner'], true) ? $model : 'deepseek-chat';

$maxTopics = max(1, min(6, (int) PluginModel::option($PLUGIN_ID, 'max_topics', 3)));
$wantPolish = (string) ($_POST['polish'] ?? '1') === '1';
$wantCover  = (string) ($_POST['make_cover'] ?? '1') === '1';
$coverStyle = (string) PluginModel::option($PLUGIN_ID, 'cover_style', 'auto');

$title   = trim((string) ($_POST['title'] ?? ''));
$content = (string) ($_POST['content'] ?? '');

if ($title === '') {
    aiFail('标题不能为空');
}

if (mb_strlen(trim($content)) < 10) {
    aiFail('正文太短，先写点内容再让 AI 整理');
}

// 超长文章截断，避免超出 token 限制（约 8000 token）
$contentForAi = mb_substr($content, 0, 12000);
$wasCut       = mb_strlen($content) > 12000;

// ---------------------------------------------------------------- 可选分类 / 话题
$categories = [];

foreach (DB::table('categories')->select('id', 'name')->orderBy('sort')->get() as $row) {
    $categories[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
}

$topicRows = DB::table('topics')
    ->select('name')
    ->orderBy('content_count', 'DESC')
    ->orderBy('id', 'ASC')
    ->limit(150)
    ->get();

$topics = [];

foreach ($topicRows as $row) {
    $topics[] = (string) $row['name'];
}

$categoryList = json_encode($categories, JSON_UNESCAPED_UNICODE);
$topicList    = json_encode($topics, JSON_UNESCAPED_UNICODE);
$isHtml       = preg_match('#<(?:p|div|h[1-6]|ul|ol|blockquote|pre|table|figure|img)\b#i', $content) === 1;

// ---------------------------------------------------------------- Prompt
$system = implode("\n", [
    '你是中文技术博客的资深编辑，负责把作者写好的文章整理成规范的样子。',
    '只输出一个 JSON 对象，不要任何解释、不要 markdown 代码块。',
    'JSON 必须严格符合下面这个结构：',
    '{"category_id": 数字, "topics": ["话题"], "slug": "英文别名", "excerpt": "摘要", "content": "整理后的正文"}',
]);

$userParts = [
    '【标题】' . $title,
    '',
    '【正文】',
    $contentForAi,
    '',
    '【可选分类】（category_id 只能从这些里选一个）',
    $categoryList,
    '',
    '【已有话题】（优先复用；确实没有合适的再补充新词）',
    $topicList,
    '',
    '【要求】',
    '1. category_id：从上面的分类里选最贴切的一个，只返回数字 id。',
    '2. topics：返回 2-' . $maxTopics . ' 个中文话题，优先用已有话题的原名；不够贴切时可以补充 1-2 个新词（不超过 6 个字）。',
    '3. slug：必须是**纯英文**别名，只允许小写字母 a-z、数字 0-9 和短横线 -，'
        . '绝对不能出现中文、拼音串、下划线或空格。2-5 个英文单词，'
        . '例如 centos-7-disk-resize、php-82-new-features、pjax-theme-release。',
    '4. excerpt：60-90 字的中文摘要，概括文章解决什么问题，不要用「本文」开头。',
];

if ($wantPolish) {
    $userParts[] = $isHtml
        ? '5. content：把正文整理成规范 HTML —— 统一用 <h2>/<h3> 分级标题、段落用 <p>、列表用 <ul>/<ol>、代码用 <pre><code>，去掉空标签和多余换行，不要增删原有信息。'
        : '5. content：把正文整理成规范的 Markdown —— 统一用 ## / ### 分级标题、段落之间空一行、列表用 - 、代码用 ```，去掉多余空行，不要增删原有信息。';
} else {
    $userParts[] = '5. content：原样返回正文，不要修改。';
}

if ($wasCut) {
    $userParts[] = '（正文过长已截断，content 只需返回你看到的部分）';
}

// ---------------------------------------------------------------- 调用 DeepSeek
$payload = [
    'model'           => $model,
    'messages'        => [
        ['role' => 'system', 'content' => $system],
        ['role' => 'user', 'content' => implode("\n", $userParts)],
    ],
    'response_format' => ['type' => 'json_object'],
    'temperature'     => 0.3,
    'max_tokens'      => 4000,
    'stream'          => false,
];

$ch = curl_init('https://api.deepseek.com/chat/completions');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey,
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 120,
    CURLOPT_CONNECTTIMEOUT => 10,
]);

$raw    = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error  = (string) curl_error($ch);
curl_close($ch);

if ($raw === false || $error !== '') {
    aiFail('连接 DeepSeek 失败：' . ($error !== '' ? $error : '未知网络错误'));
}

$response = json_decode((string) $raw, true);

if (!is_array($response)) {
    aiFail('DeepSeek 返回了无法解析的内容，请稍后重试');
}

if ($status !== 200) {
    $msg = (string) ($response['error']['message'] ?? ('HTTP ' . $status));

    if ($status === 401) {
        $msg = 'API Key 无效，请检查插件设置里的 Key';
    } elseif ($status === 402) {
        $msg = 'DeepSeek 账户余额不足，请充值后再试';
    } elseif ($status === 429) {
        $msg = '请求太频繁或超出限额，请稍后再试';
    }

    aiFail('DeepSeek 调用失败：' . $msg);
}

$text = (string) ($response['choices'][0]['message']['content'] ?? '');
$usage = [
    'prompt'     => (int) ($response['usage']['prompt_tokens'] ?? 0),
    'completion' => (int) ($response['usage']['completion_tokens'] ?? 0),
];

if (trim($text) === '') {
    aiFail('DeepSeek 没有返回内容，请重试一次');
}

// 兜底：去掉可能被包上的 ```json
$text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)) ?? $text;
$data = json_decode($text, true);

if (!is_array($data)) {
    Log::warning('AI 整理返回非 JSON', ['preview' => mb_substr($text, 0, 200)]);
    aiFail('AI 返回的格式不对，请再点一次试试');
}

// ---------------------------------------------------------------- 结果校验
$validCategoryIds = array_map(static fn (array $c): int => $c['id'], $categories);
$categoryId       = (int) ($data['category_id'] ?? 0);

if (!in_array($categoryId, $validCategoryIds, true)) {
    $categoryId = 0;
}

$resultTopics = [];

foreach ((array) ($data['topics'] ?? []) as $name) {
    $name = trim((string) $name);

    if ($name !== '' && mb_strlen($name) <= 50 && count($resultTopics) < $maxTopics) {
        $resultTopics[] = $name;
    }
}

$resultTopics = array_values(array_unique($resultTopics));

// 别名：必须是纯英文短横线，AI 返回中文/拼音时自动清洗，实在不行用 post-xxxx 兜底
$slugResult = aiCleanSlug((string) ($data['slug'] ?? ''), $title);
$slug       = $slugResult['slug'];

$excerpt = trim((string) ($data['excerpt'] ?? ''));
$excerpt = mb_substr(preg_replace('/\s+/u', ' ', $excerpt) ?? '', 0, 200);

$newContent = (string) ($data['content'] ?? '');
$polished   = $wantPolish && trim($newContent) !== '' && $newContent !== $content;

// ---------------------------------------------------------------- 封面
$cover = '';

if ($wantCover) {
    try {
        $cover = aiMakeCover($title, $coverStyle);
    } catch (\Throwable $e) {
        Log::warning('AI 封面生成失败', ['error' => $e->getMessage()]);
        $cover = '';
    }
}

Log::info('AI 整理执行', [
    'title'          => mb_substr($title, 0, 40),
    'model'          => $model,
    'category_id'    => $categoryId,
    'topics'         => $resultTopics,
    'polished'       => $polished,
    'cover'          => $cover !== '' ? 'yes' : 'no',
    'prompt_tokens'  => $usage['prompt'],
    'output_tokens'  => $usage['completion'],
    'user'           => Auth::id(),
]);

aiOut([
    'code' => 0,
    'data' => [
        'category_id'     => $categoryId,
        'topics'          => $resultTopics,
        'slug'            => $slug,
        'slug_fallback'   => $slugResult['fallback'],
        'excerpt'         => $excerpt,
        'content'         => $polished ? $newContent : '',
        'content_polished' => $polished,
        'cover'           => $cover,
        'truncated'       => $wasCut,
        'usage'           => $usage,
    ],
]);

