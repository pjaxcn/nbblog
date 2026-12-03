<?php
/**
 * 插件：TinyMCE 编辑器
 *
 * 只影响「文章」（type=post）：
 *   - 后台写文章页：Markdown 编辑器换成 TinyMCE（提交时把 HTML 写回原 textarea）
 *   - 前台渲染：富文本文章直接输出 HTML，Markdown 文章照旧
 *   - 笔记（type=note）完全不介入
 */

declare(strict_types=1);

use Nb\Core\DB;
use Nb\Core\Hook;
use Nb\Core\Request;
use Nb\Model\PluginModel;

$nbTmcePlugin = 'tinymce-editor';

/**
 * 内容是否已经是富文本 HTML
 *
 * 老文章是 Markdown（不含块级标签），新文章由 TinyMCE 输出（含 <p> 等），
 * 用这个判断可以做到两者共存，不需要任何数据迁移。
 */
$nbTmceIsRich = static function (string $content): bool {
    return (bool) preg_match(
        '#<(?:p|div|h[1-6]|ul|ol|blockquote|pre|table|figure|img|iframe)\b#i',
        $content
    );
};

/** 给 H2/H3 补上锚点 id，并生成目录条目 */
$nbTmceToc = static function (string $html): array {
    $toc = [];

    $html = (string) preg_replace_callback(
        '#<h([23])([^>]*)>(.*?)</h\1>#is',
        static function (array $m) use (&$toc): string {
            $level = (int) $m[1];
            $attrs = (string) $m[2];
            $inner = (string) $m[3];
            $text  = trim(strip_tags($inner));

            if ($text === '') {
                return $m[0];
            }

            $id = 'h-' . substr(md5($text . $level), 0, 8);

            if (preg_match('#id="([^"]+)"#i', $attrs, $found)) {
                $id = $found[1];
            } else {
                $attrs .= ' id="' . $id . '"';
            }

            $toc[] = ['level' => $level, 'id' => $id, 'text' => $text];

            return '<h' . $level . $attrs . '>' . $inner . '</h' . $level . '>';
        },
        $html
    );

    return [$html, $toc];
};

// ---------------------------------------------------------------- 后台编辑器
Hook::add('admin.content.editor', static function ($item = null, bool $isEdit = false) use ($nbTmcePlugin): void {
    $type  = (string) (is_array($item) ? ($item['type'] ?? 'post') : 'post');

    // 笔记不换编辑器
    if ($type === 'note') {
        return;
    }

    $height  = max(240, (int) PluginModel::option($nbTmcePlugin, 'height', '520'));
    $dark    = (string) PluginModel::option($nbTmcePlugin, 'dark', '0') === '1';
    $toolbar = trim((string) PluginModel::option($nbTmcePlugin, 'toolbar', ''));
    $prefix  = Request::basePath() . '/plugins/' . $nbTmcePlugin . '/assets/tinymce';

    $toolbar = $toolbar !== '' ? $toolbar : 'undo redo | blocks | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright | bullist numlist outdent indent | blockquote hr | link image table | code';

    $config = [
        'height'   => $height,
        'skin'     => $dark ? 'oxide-dark' : 'oxide',
        'toolbar'  => $toolbar,
        'uploadUrl' => url('/upload/image'),
        'csrf'     => csrf_token(),
    ];
    ?>
    <style>
        /* TinyMCE 生效时隐藏 Markdown 的工具栏与底部说明；
           textarea 本身交给 TinyMCE 处理（它需要一个可见元素才能完成初始化） */
        .md-editor.is-tmce .md-bar,
        .md-editor.is-tmce .md-foot,
        .md-editor.is-tmce .md-tools,
        .md-editor.is-tmce .md-count {
            display: none !important;
        }
        .tmce-mount { width: 100%; }
        .tmce-host { width: 100%; }
        .tmce-status { font-size: 12.5px; padding: 6px 2px; }
    </style>

    <div class="tmce-host" data-tmce-host hidden>
        <div class="tmce-status" data-tmce-status hidden></div>
    </div>

    <script src="<?= e($prefix) ?>/tinymce.min.js" defer></script>
    <script src="<?= e(Request::basePath() . '/plugins/' . $nbTmcePlugin . '/assets/marked.min.js') ?>" defer></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.__nbTmceBooted) { return; }
        window.__nbTmceBooted = true;

        var config = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        var form = document.querySelector('form.edit-grid');

        if (!form) { return; }
        if (form.getAttribute('data-content-type') === 'note') { return; }

        var area = form.querySelector('[data-md-area]');

        if (!area) { return; }

        var host = form.querySelector('[data-tmce-host]');
        var statusBox = form.querySelector('[data-tmce-status]');
        var prefix = <?= json_encode($prefix, JSON_UNESCAPED_SLASHES) ?>;
        var editorCard = area.closest('.md-editor');

        function status(text, ok) {
            if (!statusBox) { return; }

            statusBox.textContent = text;
            statusBox.hidden = false;
            statusBox.style.color = ok ? '#15803d' : '#d64545';

            clearTimeout(status.timer);
            status.timer = setTimeout(function () { statusBox.hidden = true; }, 4000);
        }

        // 停用 Markdown 编辑器：CSS 隐藏 + 只读 + 隐藏属性三重保险
        function lockMarkdown() {
            if (editorCard) {
                editorCard.classList.add('is-tmce');
            }

            // 不提前设 hidden / readOnly：TinyMCE 接管后会自己隐藏原 textarea，
            // 提前动它反而可能让它拿不到初始内容、或直接初始化失败
            area.setAttribute('tabindex', '-1');
        }

        // 回退：TinyMCE 没加载起来时，必须把 Markdown 还回来，否则用户没法写文章
        function unlockMarkdown() {
            if (editorCard) {
                editorCard.classList.remove('is-tmce');
            }

            area.hidden = false;
            area.readOnly = false;
            area.style.display = '';
            area.removeAttribute('tabindex');

            if (host) { host.hidden = true; }
        }

        if (typeof tinymce === 'undefined') {
            status('TinyMCE 加载失败，已保留 Markdown 编辑器', false);

            return;
        }

        // 先隐藏 Markdown，再初始化（避免出现两个编辑框同时可见）
        lockMarkdown();

        if (host) { host.hidden = false; }
        if (host && editorCard && host.parentNode !== editorCard) {
            editorCard.insertBefore(host, area);
        }

        var bootPromise = null;
        var myEditor = null;

        try {
        bootPromise = tinymce.init({
            // 直接接管原 textarea：TinyMCE 会隐藏它、并自动把内容同步回去，
            // 不需要自己建容器（之前用 div 当 target，编辑器根本起不来）
            target: area,
            base_url: prefix,
            suffix: '.min',
            skin: config.skin,
            // 中文界面：语言包位于 {base_url}/langs/zh_CN.js
            language: 'zh_CN',
            height: config.height,
            menubar: false,
            branding: false,
            promotion: false,
            statusbar: true,
            resize: true,
            // 颜色（forecolor / backcolor）在 TinyMCE 6 里属于核心，不是插件
            plugins: 'lists link image table code autolink charmap',
            toolbar: config.toolbar,
            toolbar_mode: 'wrap',
            block_formats: '段落=p;标题 2=h2;标题 3=h3;标题 4=h4;引用=blockquote;代码块=pre',
            content_style: 'body{font-family:system-ui,-apple-system,"Segoe UI","PingFang SC",sans-serif;font-size:15px;line-height:1.8;color:#1a1f2b}img{max-width:100%;height:auto}pre{background:#f5f7fb;padding:12px;border-radius:8px;overflow:auto}',
            convert_urls: false,
            relative_urls: false,
            remove_script_host: false,
            // 颜色面板用中文名：tooltip 会拼成「文字颜色 黑色」而不是「Text color Black」
            // 用「色值, 名称」交替的一维数组，兼容 TinyMCE 5 / 6
            color_map: [
                '000000', '黑色',
                'FFFFFF', '白色',
                '808080', '灰色',
                'C0C0C0', '银色',
                'FF0000', '红色',
                'DC143C', '猩红',
                'FF7F50', '珊瑚红',
                'FF8C00', '橙色',
                'FFD700', '金色',
                'FFFF00', '黄色',
                '9ACD32', '黄绿色',
                '32CD32', '酸橙绿',
                '00FF00', '亮绿',
                '008000', '绿色',
                '2E8B57', '海绿',
                '40E0D0', '绿松石',
                '00CED1', '深绿松石',
                '00FFFF', '青色',
                '1E90FF', '道奇蓝',
                '0000FF', '蓝色',
                '000080', '深蓝',
                '4B0082', '靛蓝',
                '6A5ACD', '石板蓝',
                '800080', '紫色',
                'FF00FF', '品红',
                'FF1493', '深粉',
                '8B4513', '棕色',
                'F5F5DC', '米色',
                '2F4F4F', '深灰',
                '708090', '石板灰',
                'E74C3C', '砖红',
                '3498DB', '天蓝'
            ],
            image_advtab: true,
            automatic_uploads: true,
            images_upload_handler: function (blobInfo) {
                return new Promise(function (resolve, reject) {
                    var data = new FormData();
                    data.append('image', blobInfo.blob(), blobInfo.filename());

                    fetch(config.uploadUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-Token': config.csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: data
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (result) {
                            if (result && result.code === 0 && result.url) {
                                status('图片已上传', true);
                                resolve(result.url);
                            } else {
                                reject((result && result.msg) || '上传失败');
                            }
                        })
                        .catch(function () { reject('上传失败，请重试'); });
                });
            },
            init_instance_callback: function (editor) {
                // 存下实例引用：不能依赖 tinymce.editors 数组，某些情况下它是空的
                myEditor = editor;

                // 老文章存的是 Markdown：先转成 HTML 再放进编辑器，避免一保存就变成一堆符号
                var raw = area.value || '';
                var isHtml = /<(?:p|div|h[1-6]|ul|ol|blockquote|pre|table|figure|img|iframe)\b/i.test(raw);

                if (!isHtml && raw.trim() !== '' && typeof window.marked !== 'undefined') {
                    try {
                        raw = window.marked.parse(raw, { breaks: true, gfm: true });
                        status('已把 Markdown 转成富文本，保存后即为 HTML', true);
                    } catch (error) {
                        status('Markdown 转换失败，内容按原样编辑', false);
                    }
                }

                editor.setContent(raw);

                // 同步回隐藏的 textarea，保存逻辑完全不用改
                editor.on('input change undo redo setcontent', function () {
                    area.value = editor.getContent();
                });
            },
            setup: function (editor) {
                editor.on('keydown', function (event) {
                    // Ctrl+S 交给页面表单保存
                    if ((event.ctrlKey || event.metaKey) && (event.key || '').toLowerCase() === 's') {
                        event.preventDefault();
                        var submit = form.querySelector('button[type="submit"]');

                        if (submit) { submit.click(); }
                    }
                });

                // 颜色按钮的 tooltip 是「Text color 黑色」这种拼接串，语言包翻不到这一整句，
                // 这里在 DOM 上把前缀换成中文（含打开颜色面板后新增的色块）
                function localizeColors() {
                    var root = editor.getContainer();

                    if (!root) { return; }

                    var nodes = root.querySelectorAll('[aria-label]');

                    for (var i = 0; i < nodes.length; i++) {
                        var el = nodes[i];
                        var v = el.getAttribute('aria-label') || '';
                        var next = v
                            .replace(/^Text color/, '字体颜色')
                            .replace(/^Background color/, '背景颜色');

                        if (next !== v) {
                            el.setAttribute('aria-label', next);
                        }
                    }
                }

                var pending = false;

                function scheduleLocalize() {
                    if (pending) { return; }

                    pending = true;
                    setTimeout(function () {
                        pending = false;
                        localizeColors();
                    }, 60);
                }

                editor.on('init', function () {
                    localizeColors();

                    if (typeof MutationObserver === 'undefined') { return; }

                    try {
                        new MutationObserver(scheduleLocalize).observe(editor.getContainer(), {
                            childList: true,
                            subtree: true
                        });
                    } catch (e) {
                        // 浏览器太老就只做一次性替换
                    }
                });
            }
        });
        } catch (error) {
            unlockMarkdown();
            status('TinyMCE 启动失败，已切回 Markdown 编辑器', false);

            return;
        }

        // 保底：8 秒还没初始化成功就退回 Markdown，避免出现「两个编辑器都用不了」
        var bootTimer = setTimeout(function () {
            if (!tinymce.editors || tinymce.editors.length === 0) {
                unlockMarkdown();
                status('TinyMCE 初始化超时，已切回 Markdown 编辑器', false);
            }
        }, 8000);

        if (bootPromise && typeof bootPromise.then === 'function') {
            bootPromise
                .then(function () {
                    clearTimeout(bootTimer);
                    status('已切换到可视化编辑器（Markdown 已停用）', true);
                })
                .catch(function () {
                    clearTimeout(bootTimer);
                    unlockMarkdown();
                    status('TinyMCE 初始化失败，已切回 Markdown 编辑器', false);
                });
        } else {
            clearTimeout(bootTimer);
            status('已切换到可视化编辑器（Markdown 已停用）', true);
        }

        // 提交前再同步一次，防止最后一次输入没写回（优先用自己保存的实例引用）
        form.addEventListener('submit', function () {
            if (myEditor) {
                area.value = myEditor.getContent();

                return;
            }

            var all = (tinymce && tinymce.editors) || [];

            if (all.length > 0) {
                area.value = all[0].getContent();
            }
        });
    });
    </script>
    <?php
}, 10);

// ---------------------------------------------------------------- 前台渲染
Hook::add('content.body', static function (string $body, int $id = 0) use ($nbTmceIsRich, $nbTmceToc): string {
    if ($id <= 0) {
        return $body;
    }

    $item = DB::table('contents')->where('id', $id)->first();

    if ($item === null || (string) $item['type'] !== 'post') {
        return $body;
    }

    $raw = (string) ($item['content'] ?? '');

    if (!$nbTmceIsRich($raw)) {
        return $body;
    }

    [$html] = $nbTmceToc($raw);

    return $html;
}, 10);

// ---------------------------------------------------------------- 前端目录
Hook::add('content.toc', static function ($toc, int $id = 0) use ($nbTmceIsRich, $nbTmceToc) {
    if ($id <= 0) {
        return $toc;
    }

    $item = DB::table('contents')->where('id', $id)->first();

    if ($item === null || (string) $item['type'] !== 'post') {
        return $toc;
    }

    $raw = (string) ($item['content'] ?? '');

    if (!$nbTmceIsRich($raw)) {
        return $toc;
    }

    [, $generated] = $nbTmceToc($raw);

    return $generated;
}, 10);
