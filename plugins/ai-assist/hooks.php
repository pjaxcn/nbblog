<?php
/**
 * AI 写作助手：后台编辑页的「AI 整理」按钮
 *
 * 只在「文章」（type=post）上出现；点了之后把标题 + 正文发给 DeepSeek，
 * 拿回分类 / 话题 / 别名 / 摘要 / 排版后的正文 / 封面，一次性填进表单，
 * 用户看过没问题再点保存。全程不直接改数据库。
 */
declare(strict_types=1);

use Nb\Core\Hook;
use Nb\Core\Request;
use Nb\Model\PluginModel;

$nbAiPlugin = basename(__DIR__);

Hook::add('admin.content.editor', static function ($item = null, bool $isEdit = false) use ($nbAiPlugin): void {
    $type = is_array($item) ? (string) ($item['type'] ?? 'post') : 'post';

    // 只处理文章；笔记没有后台编辑入口，这里也跳过
    if ($type === 'note') {
        return;
    }

    $apiKey = trim((string) PluginModel::option($nbAiPlugin, 'api_key', ''));
    $auto   = (string) PluginModel::option($nbAiPlugin, 'auto_on_save', '0') === '1';
    $cover  = (string) PluginModel::option($nbAiPlugin, 'make_cover', '1') === '1';
    $polish = (string) PluginModel::option($nbAiPlugin, 'polish', '1') === '1';

    $endpoint = Request::basePath() . '/plugins/' . $nbAiPlugin . '/api.php';
    $contentId = (int) (is_array($item) ? ($item['id'] ?? 0) : 0);
    ?>
    <style>
        .ai-assist {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin: 0 0 10px;
            padding: 9px 12px;
            border: 1px dashed #cfd8ff;
            border-radius: 10px;
            background: linear-gradient(90deg, #f5f8ff, #fbfaff);
        }
        .ai-assist__btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 30px;
            padding: 0 14px;
            border: 1px solid #3366ff;
            border-radius: 999px;
            background: #3366ff;
            color: #fff;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity .16s, transform .16s;
        }
        .ai-assist__btn:hover { transform: translateY(-1px); }
        .ai-assist__btn[disabled] { opacity: .55; cursor: not-allowed; transform: none; }
        .ai-assist__status { font-size: 12.5px; color: #6b7280; }
        .ai-assist__status.is-ok { color: #15803d; }
        .ai-assist__status.is-err { color: #d64545; }
        .ai-assist__hint { font-size: 12px; color: #9aa3b2; }
    </style>

    <div class="ai-assist" data-ai-assist
         data-endpoint="<?= e($endpoint) ?>"
         data-content-id="<?= $contentId ?>"
         data-auto="<?= $auto ? '1' : '0' ?>"
         data-polish="<?= $polish ? '1' : '0' ?>"
         data-cover="<?= $cover ? '1' : '0' ?>">

        <?php if ($apiKey === ''): ?>
            <span class="ai-assist__hint">
                AI 写作助手已启用，但还没填 DeepSeek API Key ——
                到「插件 → AI 写作助手 → 设置」里填入后即可使用。
            </span>
        <?php else: ?>
            <button class="ai-assist__btn" type="button" data-ai-run>✨ AI 整理</button>
            <span class="ai-assist__status" data-ai-status>
                自动识别分类、话题、别名、摘要<?= $polish ? '，并整理排版' : '' ?><?= $cover ? '、生成封面' : '' ?>
            </span>
            <?php if ($auto): ?>
                <span class="ai-assist__hint">（已开启「保存时自动整理」）</span>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script>
    (function () {
        if (window.__nbAiAssistBound) { return; }
        window.__nbAiAssistBound = true;

        var box = document.querySelector('[data-ai-assist]');

        if (!box) { return; }

        var form = box.closest('form');
        var btn = box.querySelector('[data-ai-run]');
        var statusEl = box.querySelector('[data-ai-status]');
        var endpoint = box.getAttribute('data-endpoint') || '';
        var auto = box.getAttribute('data-auto') === '1';

        function status(text, kind) {
            if (!statusEl) { return; }

            statusEl.textContent = text;
            statusEl.className = 'ai-assist__status'
                + (kind === 'ok' ? ' is-ok' : (kind === 'err' ? ' is-err' : ''));
        }

        function token() {
            var input = form ? form.querySelector('input[name="_csrf"]') : null;

            return input ? input.value : '';
        }

        function area() {
            return form ? form.querySelector('textarea[name="content"]') : null;
        }

        /** 正文：TinyMCE 在用时取编辑器内容，否则取 textarea */
        function readContent() {
            if (window.tinymce && window.tinymce.activeEditor && form
                && form.contains(window.tinymce.activeEditor.getContainer())) {
                return window.tinymce.activeEditor.getContent();
            }

            var el = area();

            return el ? el.value : '';
        }

        function writeContent(html) {
            if (window.tinymce && window.tinymce.activeEditor && form
                && form.contains(window.tinymce.activeEditor.getContainer())) {
                window.tinymce.activeEditor.setContent(html);

                return;
            }

            var el = area();

            if (el) {
                el.value = html;
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        function fill(name, value, onlyWhenEmpty) {
            if (!form) { return false; }

            var el = form.querySelector('[name="' + name + '"]');

            if (!el) { return false; }

            if (onlyWhenEmpty && String(el.value || '').trim() !== '') {
                return false;
            }

            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));

            return true;
        }

        function run(silent) {
            if (!form || !endpoint) { return Promise.resolve(false); }

            var titleEl = form.querySelector('input[name="title"]');
            var title = titleEl ? String(titleEl.value || '').trim() : '';
            var content = readContent();

            if (title === '' || content.trim() === '') {
                if (!silent) { status('先写个标题和正文，再来整理', 'err'); }

                return Promise.resolve(false);
            }

            if (btn) {
                btn.disabled = true;
                btn.textContent = '🤖 分析中…';
            }

            if (!silent) { status('正在请 DeepSeek 分析，大概 5-15 秒…'); }

            var data = new FormData();
            data.append('_csrf', token());
            data.append('title', title);
            data.append('content', content);
            data.append('content_id', box.getAttribute('data-content-id') || '0');
            data.append('polish', box.getAttribute('data-polish') || '1');
            data.append('make_cover', box.getAttribute('data-cover') || '1');

            return fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: data
            })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    if (!json || json.code !== 0) {
                        status((json && json.msg) || '整理失败，请稍后重试', 'err');

                        return false;
                    }

                    var d = json.data || {};
                    var filled = [];

                    if (d.category_id) {
                        if (fill('category_id', d.category_id, false)) { filled.push('分类'); }
                    }

                    if (d.topics && d.topics.length) {
                        if (fill('topics', d.topics.join(','), false)) { filled.push('话题'); }
                    }

                    // 别名：原值为空、或含中文/非 ASCII 时才覆盖，别把用户手写的英文改掉
                    if (d.slug) {
                        var slugEl = form.querySelector('[name="slug"]');
                        var curSlug = slugEl ? String(slugEl.value || '').trim() : '';

                        if (curSlug === '' || /[^\x20-\x7E]/.test(curSlug)) {
                            if (fill('slug', d.slug, false)) {
                                filled.push(d.slug_fallback ? '别名（兜底，建议改）' : '别名');
                            }
                        }
                    }

                    if (d.excerpt) {
                        if (fill('excerpt', d.excerpt, true)) { filled.push('摘要'); }
                    }

                    if (d.content && d.content_polished) {
                        writeContent(d.content);
                        filled.push('排版');
                    }

                    if (d.cover) {
                        if (fill('cover', d.cover, true)) { filled.push('封面'); }
                    }

                    status('已填写：' + filled.join('、') + '　检查无误后点「保存」', 'ok');

                    return true;
                })
                .catch(function () {
                    status('网络或接口异常，请稍后重试', 'err');

                    return false;
                })
                .finally(function () {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = '✨ AI 整理';
                    }
                });
        }

        if (btn) {
            btn.addEventListener('click', function (event) {
                event.preventDefault();
                run(false);
            });
        }

        // 保存时自动：拦截一次提交，跑完再真正提交
        if (auto && form) {
            var passed = false;

            form.addEventListener('submit', function (event) {
                if (passed) { return; }

                event.preventDefault();

                if (btn) { btn.disabled = true; }

                run(true).then(function () {
                    passed = true;
                    status('整理完成，正在保存…', 'ok');

                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                });
            });
        }
    })();
    </script>
    <?php
});
