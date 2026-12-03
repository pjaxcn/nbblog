/* nbblog 后台脚本：对话框、确认提交、主题切换、侧栏、复制、媒体上传、编辑器辅助 */
(function () {
    'use strict';

    var root = document.documentElement;
    var KEY = 'nb-theme-admin';

    /**
     * 后台 AJAX 地址前缀
     *
     * 由模板写进 <body data-base>：
     *   伪静态 → "/"        动态（未配伪静态）→ "/index.php/"
     * 所有 fetch 都走 nbUrl()，写死 "/admin/xxx" 在动态模式下会直接 404。
     */
    var BASE = (document.body && document.body.getAttribute('data-base')) || '/';

    if (BASE.charAt(BASE.length - 1) !== '/') {
        BASE += '/';
    }

    function nbUrl(path) {
        return BASE + String(path || '').replace(/^\/+/, '');
    }

    window.nbUrl = nbUrl;

    function resolve(mode) {
        if (mode === 'dark' || mode === 'light') {
            return mode;
        }
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    function apply(mode) {
        root.setAttribute('data-theme', resolve(mode));
    }

    function currentMode() {
        return root.getAttribute('data-theme') || 'light';
    }

    apply(localStorage.getItem(KEY) || 'auto');

    // ---------------------------------------------------------------- 站内对话框
    function openDialog(options) {
        return new Promise(function (resolvePromise) {
            var opts = options || {};
            var mask = document.createElement('div');
            mask.className = 'ui-dialog-mask';
            mask.innerHTML = '<div class="ui-dialog" role="dialog" aria-modal="true">'
                + '<h3 class="ui-dialog__title"></h3>'
                + '<p class="ui-dialog__text"></p>'
                + '<div class="ui-dialog__actions">'
                + '<button type="button" class="btn" data-dialog-cancel></button>'
                + '<button type="button" class="btn" data-dialog-ok></button>'
                + '</div></div>';

            var okBtn = mask.querySelector('[data-dialog-ok]');
            var cancelBtn = mask.querySelector('[data-dialog-cancel]');

            mask.querySelector('.ui-dialog__title').textContent = opts.title || (opts.cancelText ? '确认操作' : '提示');
            mask.querySelector('.ui-dialog__text').textContent = opts.message || '';
            okBtn.textContent = opts.okText || '确定';
            okBtn.className = 'btn ' + (opts.danger ? 'btn-danger' : 'btn-primary');
            cancelBtn.textContent = opts.cancelText || '取消';
            cancelBtn.style.display = opts.cancelText ? '' : 'none';

            function close(result) {
                mask.remove();
                document.removeEventListener('keydown', onKey);
                resolvePromise(result);
            }

            function onKey(event) {
                if (event.key === 'Escape') {
                    close(false);
                }
            }

            okBtn.addEventListener('click', function () { close(true); });
            cancelBtn.addEventListener('click', function () { close(false); });
            mask.addEventListener('click', function (event) {
                if (event.target === mask) {
                    close(false);
                }
            });
            document.addEventListener('keydown', onKey);
            document.body.appendChild(mask);
            okBtn.focus();

            // 只提示信息的弹窗：3 秒后自动关闭
            if (opts.autoClose) {
                setTimeout(function () {
                    close(true);
                }, opts.autoClose);
            }
        });
    }

    window.uiAlert = function (message, options) {
        var opts = options || {};

        return openDialog({
            message: message,
            title: opts.title,
            okText: opts.okText || '知道了',
            autoClose: opts.autoClose || 3000
        });
    };

    window.uiConfirm = function (message, options) {
        var opts = options || {};

        return openDialog({
            message: message,
            title: opts.title,
            okText: opts.okText || '确定',
            cancelText: opts.cancelText || '取消',
            danger: !!opts.danger
        });
    };

    // data-confirm 表单二次确认（不使用浏览器原生 confirm）
    document.addEventListener('submit', function (event) {
        var form = event.target.closest('form[data-confirm]');
        if (!form || form.dataset.confirmed === '1') {
            return;
        }

        event.preventDefault();

        // 只有真正的删除类操作才用「删除」措辞，启用/切换等用中性文案
        var submitter = event.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
        var danger = form.hasAttribute('data-danger')
            || (submitter !== null && /(is-danger|btn-danger)/.test(submitter.className));

        // 允许逐个表单覆盖标题与按钮文案（如「安装确认 / 开始安装」）
        var title = form.getAttribute('data-confirm-title') || (danger ? '删除确认' : '确认操作');
        var okText = form.getAttribute('data-confirm-ok') || (danger ? '确定删除' : '确定');

        if (form.getAttribute('data-confirm-danger') === '0') {
            danger = false;
        }

        window.uiConfirm(form.getAttribute('data-confirm'), {
            title: title,
            danger: danger,
            okText: okText,
            cancelText: '取消'
        }).then(function (ok) {
            if (ok) {
                form.dataset.confirmed = '1';
                form.submit();
            }
        });
    });

    // ---------------------------------------------------------------- 设置页 Tab
    document.addEventListener('click', function (event) {
        var tab = event.target.closest('[data-settings-tab]');

        if (tab) {
            event.preventDefault();

            var key = tab.getAttribute('data-settings-tab');

            document.querySelectorAll('[data-settings-tab]').forEach(function (item) {
                item.classList.toggle('active', item === tab);
            });

            document.querySelectorAll('[data-settings-panel]').forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-settings-panel') !== key;
            });

            // 备份 / 更新 这两个 tab 没有表单，隐藏底部自动保存条
            var autosaveBar = document.querySelector('.settings-savebar');

            if (autosaveBar) {
                autosaveBar.hidden = ['backup', 'update'].indexOf(key) !== -1;
            }

            if (window.history && history.replaceState) {
                history.replaceState(null, '', '#' + key);
            }

            return;
        }

        var testBtn = event.target.closest('[data-test-mail]');

        if (!testBtn) {
            return;
        }

        event.preventDefault();

        var result = document.querySelector('[data-test-mail-result]');
        var token = document.querySelector('input[name="_csrf"]');

        if (result) {
            result.textContent = '正在发送…';
            result.style.color = '';
        }

        testBtn.disabled = true;

        var body = new URLSearchParams();
        body.append('_csrf', token ? token.value : '');

        fetch(nbUrl('admin/settings/test-mail'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (result) {
                    result.textContent = (data && data.msg) || '发送失败';
                    result.style.color = data && data.code === 0 ? '#16a34a' : '#dc2626';
                }
            })
            .catch(function () {
                if (result) {
                    result.textContent = '请求失败';
                }
            })
            .finally(function () {
                testBtn.disabled = false;
            });
    });

    // 打开设置页时按 hash 恢复 Tab
    (function () {
        var hash = (location.hash || '').replace('#', '');

        if (!hash) {
            return;
        }

        var tab = document.querySelector('[data-settings-tab="' + hash + '"]');

        if (tab) {
            tab.click();
        }
    })();

    // ---------------------------------------------------------------- 顺序列表（侧边栏模块顺序）
    function syncOrder(list) {
        var form = list ? list.closest('form') : null;
        var hidden = list ? list.querySelector('[data-order-value]') : null;

        if (!form || !hidden) {
            return;
        }

        var keys = [];

        list.querySelectorAll('[data-order-item]').forEach(function (item) {
            if (item.checked) {
                keys.push(item.value);
            }
        });

        hidden.value = keys.join(',');
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-order-up], [data-order-down]');

        if (!button) {
            return;
        }

        event.preventDefault();

        var row = button.closest('[data-order-row]');
        var list = row ? row.parentNode : null;

        if (!row || !list) {
            return;
        }

        if (button.hasAttribute('data-order-up') && row.previousElementSibling) {
            list.insertBefore(row, row.previousElementSibling);
        } else if (button.hasAttribute('data-order-down') && row.nextElementSibling) {
            list.insertBefore(row.nextElementSibling, row);
        }

        syncOrder(list);
    });

    document.addEventListener('change', function (event) {
        if (event.target && event.target.matches('[data-order-item]')) {
            syncOrder(event.target.closest('[data-order-list]'));
        }
    });

    // ---------------------------------------------------------------- 文件拖拽选择（备份导入）
    (function () {
        document.querySelectorAll('[data-drop-zone]').forEach(function (zone) {
            var input = zone.querySelector('[data-drop-input]');
            var label = zone.querySelector('[data-drop-label]');

            if (!input) {
                return;
            }

            ['dragenter', 'dragover'].forEach(function (name) {
                zone.addEventListener(name, function (event) {
                    event.preventDefault();
                    zone.classList.add('is-drag');
                });
            });

            ['dragleave', 'drop'].forEach(function (name) {
                zone.addEventListener(name, function (event) {
                    event.preventDefault();
                    zone.classList.remove('is-drag');
                });
            });

            zone.addEventListener('drop', function (event) {
                if (!event.dataTransfer || !event.dataTransfer.files.length) {
                    return;
                }

                try {
                    input.files = event.dataTransfer.files;
                } catch (error) {
                    return;
                }

                if (label) {
                    label.textContent = event.dataTransfer.files[0].name;
                }
            });

            input.addEventListener('change', function () {
                if (label && input.files.length) {
                    label.textContent = input.files[0].name;
                }
            });
        });
    })();

    // ---------------------------------------------------------------- 封面上传
    (function () {
        document.querySelectorAll('[data-cover]').forEach(function (box) {
            var input     = box.querySelector('[data-cover-input]');
            var file      = box.querySelector('[data-cover-file]');
            var img       = box.querySelector('[data-cover-img]');
            var empty     = box.querySelector('[data-cover-empty]');
            var preview   = box.querySelector('[data-cover-preview]');
            var uploadBtn = box.querySelector('[data-cover-upload]');
            var clearBtn  = box.querySelector('[data-cover-clear]');
            var token     = document.querySelector('input[name="_csrf"]');

            if (!input || !file) {
                return;
            }

            function render(url) {
                if (!img || !empty) {
                    return;
                }

                if (url) {
                    img.src = url;
                    img.hidden = false;
                    empty.hidden = true;
                } else {
                    img.removeAttribute('src');
                    img.hidden = true;
                    empty.hidden = false;
                }
            }

            function trigger() {
                file.click();
            }

            if (preview) {
                preview.addEventListener('click', trigger);
            }

            if (uploadBtn) {
                uploadBtn.addEventListener('click', trigger);
            }

            input.addEventListener('input', function () {
                render(input.value.trim());
            });

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    input.value = '';
                    file.value = '';
                    render('');
                });
            }

            file.addEventListener('change', function () {
                if (!file.files || !file.files.length) {
                    return;
                }

                var data = new FormData();
                data.append('image', file.files[0]);

                if (uploadBtn) {
                    uploadBtn.disabled = true;
                    uploadBtn.textContent = '上传中…';
                }

                fetch(nbUrl('upload/image'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': token ? token.value : ''
                    },
                    body: data
                })
                    .then(function (response) { return response.json(); })
                    .then(function (res) {
                        if (!res || res.code !== 0) {
                            window.uiAlert((res && res.msg) || '上传失败');
                            return;
                        }

                        input.value = res.url;
                        render(res.url);
                    })
                    .catch(function () {
                        window.uiAlert('上传失败，请检查网络');
                    })
                    .finally(function () {
                        if (uploadBtn) {
                            uploadBtn.disabled = false;
                            uploadBtn.textContent = '上传';
                        }
                    });
            });
        });
    })();

    // ---------------------------------------------------------------- 分类：显示 / 隐藏开关
    document.addEventListener('click', function (event) {
        var sw = event.target.closest('[data-cat-toggle]');

        if (!sw) {
            return;
        }

        event.preventDefault();

        var token = document.querySelector('input[name="_csrf"]');
        var form = new FormData();

        form.append('id', sw.getAttribute('data-cat-toggle') || '');

        sw.disabled = true;

        fetch(nbUrl('admin/categories/toggle-status'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token ? token.value : ''
            },
            body: form
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.code === 0) {
                    sw.classList.toggle('on', Number(data.status) === 1);
                    return;
                }

                window.uiAlert((data && data.msg) || '修改失败');
            })
            .catch(function () {
                window.uiAlert('网络错误，请稍后再试');
            })
            .finally(function () {
                sw.disabled = false;
            });
    });

    // ---------------------------------------------------------------- 独立页面：导航显示开关
    document.addEventListener('click', function (event) {
        var sw = event.target.closest('[data-nav-toggle]');

        if (!sw) {
            return;
        }

        event.preventDefault();

        var token = document.querySelector('input[name="_csrf"]');
        var pageId = sw.getAttribute('data-nav-toggle') || '';
        var form = new FormData();

        form.append('id', pageId);

        sw.disabled = true;

        fetch(nbUrl('admin/pages/toggle-nav'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token ? token.value : ''
            },
            body: form
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.code === 0) {
                    sw.classList.toggle('on', Number(data.in_nav) === 1);
                    return;
                }

                window.uiAlert((data && data.msg) || '修改失败');
            })
            .catch(function () {
                window.uiAlert('网络错误，请稍后再试');
            })
            .finally(function () {
                sw.disabled = false;
            });
    });

    // ---------------------------------------------------------------- 列表内直接切换分类 / 状态
    document.addEventListener('change', function (event) {
        var select = event.target.closest('[data-quick]');

        if (!select) {
            return;
        }

        var token = document.querySelector('input[name="_csrf"]');
        var body = new URLSearchParams();

        body.append('_csrf', token ? token.value : '');
        body.append('id', select.getAttribute('data-id') || '');
        body.append('field', select.getAttribute('data-quick') || '');
        body.append('value', select.value);

        select.disabled = true;

        fetch(nbUrl('admin/contents/quick'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.code === 0) {
                    select.style.borderColor = '#16a34a';

                    setTimeout(function () {
                        select.style.borderColor = '';
                    }, 900);

                    return;
                }

                window.uiAlert((data && data.msg) || '修改失败');
            })
            .catch(function () {
                window.uiAlert('网络错误，请稍后再试');
            })
            .finally(function () {
                select.disabled = false;
            });
    });

    // ---------------------------------------------------------------- 开关文案联动
    // 勾选状态变化时同步「启用 / 关闭」文字
    document.addEventListener('change', function (event) {
        var input = event.target;

        if (!input || input.type !== 'checkbox') {
            return;
        }

        var line = input.closest('.checkbox-line');
        var text = line ? line.querySelector('span') : null;

        if (!text) {
            return;
        }

        var current = (text.textContent || '').trim();

        if (['启用', '关闭', '已开启', '已关闭', '已启用', '已停用'].indexOf(current) === -1) {
            return;
        }

        text.textContent = input.checked ? '启用' : '关闭';
    });

    // ---------------------------------------------------------------- 自动保存（站点设置 / 主题设置 / 插件设置）
    function initAutosave() {
        document.querySelectorAll('form[data-autosave]').forEach(function (form) {
            var status = form.querySelector('[data-autosave-status]');
            var timer = null;
            var saving = false;
            var pending = false;

            function setStatus(text, state) {
                if (!status) {
                    return;
                }

                status.className = 'autosave-status' + (state ? ' is-' + state : '');
                status.textContent = '';

                var dot = document.createElement('i');
                dot.className = 'autosave-dot';

                status.appendChild(dot);
                status.appendChild(document.createTextNode(text));
            }

            function doSave() {
                if (saving) {
                    pending = true;
                    return;
                }

                saving = true;
                setStatus('保存中…', 'saving');

                fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form)
                })
                    .then(function (response) {
                        return response.json().catch(function () {
                            return { code: 0, msg: '已保存' };
                        });
                    })
                    .then(function (data) {
                        if (data && data.code === 0) {
                            var now = new Date();
                            var stamp = ('0' + now.getHours()).slice(-2)
                                + ':' + ('0' + now.getMinutes()).slice(-2)
                                + ':' + ('0' + now.getSeconds()).slice(-2);

                            setStatus('已保存 · ' + stamp, 'saved');
                        } else {
                            setStatus((data && data.msg) || '保存失败', 'error');
                        }
                    })
                    .catch(function () {
                        setStatus('保存失败，请检查网络', 'error');
                    })
                    .finally(function () {
                        saving = false;

                        if (pending) {
                            pending = false;
                            doSave();
                        }
                    });
            }

            function queue() {
                setStatus('有未保存的修改…', 'dirty');
                clearTimeout(timer);
                timer = setTimeout(doSave, 700);
            }

            form.addEventListener('input', queue);
            form.addEventListener('change', queue);

            // 表单内按回车也会保存，但不跳页
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                clearTimeout(timer);
                doSave();
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAutosave);
    } else {
        initAutosave();
    }

    // ---------------------------------------------------------------- 依赖字段联动
    // data-depends-key + data-depends-value：当指定选项不等于期望值时隐藏该行
    function syncDepends() {
        document.querySelectorAll('[data-depends-key]').forEach(function (row) {
            var key = row.getAttribute('data-depends-key');
            var want = row.getAttribute('data-depends-value');
            var control = document.querySelector('[name="opt[' + key + ']"]')
                || document.querySelector('[name="' + key + '"]');

            if (!control) {
                return;
            }

            var current = control.type === 'checkbox'
                ? (control.checked ? '1' : '0')
                : control.value;

            row.hidden = current !== want;
        });
    }

    document.addEventListener('change', function (event) {
        if (event.target && event.target.name) {
            syncDepends();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncDepends);
    } else {
        syncDepends();
    }

    // ---------------------------------------------------------------- 点击行为
    document.addEventListener('click', function (event) {
        var themeToggle = event.target.closest('[data-theme-toggle]');
        if (themeToggle) {
            var next = currentMode() === 'dark' ? 'light' : 'dark';
            localStorage.setItem(KEY, next);
            apply(next);
            return;
        }

        var menuToggle = event.target.closest('[data-menu-toggle]');
        if (menuToggle) {
            document.body.classList.toggle('side-open');
            return;
        }

        if (document.body.classList.contains('side-open') && !event.target.closest('.admin-side')) {
            document.body.classList.remove('side-open');
        }

        var copy = event.target.closest('[data-copy-url]') || event.target.closest('[data-copy-link]');
        if (copy) {
            event.preventDefault();
            var text = copy.getAttribute('data-copy-url') || copy.getAttribute('href') || '';
            copyText(text, copy);
        }
    });

    function copyText(text, element) {
        if (!text) {
            return;
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                flash(element, '已复制');
            }).catch(function () {
                window.uiAlert(text, { title: '复制链接' });
            });
        } else {
            window.uiAlert(text, { title: '复制链接' });
        }
    }

    function flash(element, text) {
        if (!element) {
            return;
        }

        var original = element.textContent;
        element.textContent = text;
        setTimeout(function () {
            element.textContent = original;
        }, 1400);
    }

    // ---------------------------------------------------------------- 媒体上传
    var uploadForm = document.querySelector('[data-upload-form]');
    var uploadInput = document.querySelector('[data-upload-input]');
    var uploadDrop = document.querySelector('[data-upload-drop]');
    var uploadLabel = document.querySelector('[data-upload-selected]');

    function describeFiles(files) {
        if (!uploadLabel) {
            return;
        }
        uploadLabel.textContent = files && files.length
            ? '已选择 ' + files.length + ' 个文件'
            : '未选择文件';
    }

    if (uploadInput) {
        uploadInput.addEventListener('change', function () {
            describeFiles(uploadInput.files);
        });
    }

    if (uploadForm && uploadInput && uploadDrop) {
        ['dragenter', 'dragover'].forEach(function (name) {
            uploadDrop.addEventListener(name, function (event) {
                event.preventDefault();
                uploadDrop.classList.add('is-drag');
            });
        });

        uploadDrop.addEventListener('dragleave', function (event) {
            event.preventDefault();
            uploadDrop.classList.remove('is-drag');
        });

        uploadDrop.addEventListener('drop', function (event) {
            event.preventDefault();
            uploadDrop.classList.remove('is-drag');

            var files = event.dataTransfer && event.dataTransfer.files;

            if (!files || !files.length || typeof DataTransfer === 'undefined') {
                return;
            }

            var transfer = new DataTransfer();
            for (var i = 0; i < files.length; i++) {
                transfer.items.add(files[i]);
            }

            uploadInput.files = transfer.files;
            describeFiles(uploadInput.files);
            uploadForm.submit();
        });
    }

    // ---------------------------------------------------------------- 编辑器：标题自动生成别名
    var titleInput = document.querySelector('.edit-main input[name="title"], input[name="title"].edit-title');
    var slugInput = document.querySelector('input[name="slug"]');

    if (titleInput && slugInput) {
        titleInput.addEventListener('input', function () {
            if (slugInput.dataset.touched === '1') {
                return;
            }
            slugInput.value = titleInput.value
                .trim()
                .toLowerCase()
                .replace(/\s+/g, '-')
                .replace(/[^\w\u4e00-\u9fa5-]+/g, '')
                .replace(/-+/g, '-');
        });

        slugInput.addEventListener('input', function () {
            slugInput.dataset.touched = slugInput.value.trim() === '' ? '0' : '1';
        });
    }
})();

// ---------------------------------------------------------------- 页面顶部提示条：3 秒后淡出
(function () {
    var alerts = document.querySelectorAll('.alert, .flash, [data-flash]');

    if (!alerts.length) {
        return;
    }

    alerts.forEach(function (el) {
        el.style.transition = 'opacity .35s ease, transform .35s ease';

        setTimeout(function () {
            el.style.opacity = '0';
            el.style.transform = 'translateY(-4px)';

            setTimeout(function () {
                el.remove();
            }, 380);
        }, 3000);
    });
})();
// ---------------------------------------------------------------- Markdown 编辑器（写文章 / 编辑文章）
(function () {
    var area = document.querySelector('[data-md-area]');

    if (!area) {
        return;
    }

    var form = area.closest('form');
    var counter = document.querySelector('[data-md-count]');

    function updateCount() {
        if (!counter) {
            return;
        }

        var text = area.value.replace(/\s+/g, '');
        counter.textContent = text.length;
    }

    updateCount();
    area.addEventListener('input', updateCount);

    function insert(before, after, placeholder) {
        var start = area.selectionStart || 0;
        var end = area.selectionEnd || 0;
        var value = area.value;
        var selected = value.slice(start, end);
        var text = selected !== '' ? selected : (placeholder || '');
        var result = before + text + after;

        area.value = value.slice(0, start) + result + value.slice(end);

        var caret = start + before.length + text.length;

        area.focus();
        area.setSelectionRange(caret, caret);
        updateCount();
    }

    var templates = {
        bold:      ['**', '**', '粗体'],
        italic:    ['*', '*', '斜体'],
        strike:    ['~~', '~~', '删除线'],
        code:      ['`', '`', '代码'],
        codeblock: ['```\n', '\n```', '代码块'],
        quote:     ['> ', '', '引用'],
        h1:        ['\n# ', '\n', '标题'],
        h2:        ['\n## ', '\n', '二级标题'],
        h3:        ['\n### ', '\n', '小标题'],
        ul:        ['- ', '', '列表项'],
        ol:        ['1. ', '', '列表项'],
        task:      ['- [ ] ', '', '待办事项'],
        table:     ['\n| 列 1 | 列 2 | 列 3 |\n| --- | --- | --- |\n| 内容 | 内容 | 内容 |\n', '', ''],
        hr:        ['\n---\n', '', ''],
        link:      ['[', '](https://)', '链接文字']
    };

    // ---------------------------------------------------------------- 快捷键
    area.addEventListener('keydown', function (event) {
        var mod = event.ctrlKey || event.metaKey;

        // Tab / Shift+Tab 缩进（列表里也能用）
        if (event.key === 'Tab' && !mod && !event.altKey) {
            event.preventDefault();

            var start = area.selectionStart || 0;
            var end = area.selectionEnd || 0;
            var value = area.value;

            if (event.shiftKey) {
                // 反缩进：删掉行首两个空格
                var lineStart = value.lastIndexOf('\n', start - 1) + 1;
                var head = value.slice(lineStart, start);

                if (head.startsWith('  ')) {
                    area.value = value.slice(0, lineStart) + value.slice(lineStart + 2);
                    area.setSelectionRange(Math.max(lineStart, start - 2), Math.max(lineStart, end - 2));
                }
            } else {
                area.value = value.slice(0, start) + '  ' + value.slice(end);
                area.setSelectionRange(start + 2, start + 2);
            }

            updateCount();

            return;
        }

        if (!mod) {
            return;
        }

        var key = (event.key || '').toLowerCase();

        // Ctrl+S 保存（别让浏览器弹「另存为」）
        if (key === 's') {
            event.preventDefault();

            if (form) {
                var submitBtn = form.querySelector('button[type="submit"]');

                if (submitBtn) {
                    submitBtn.click();
                } else if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                }
            }

            return;
        }

        // Ctrl+Shift+F 专注模式
        if (key === 'f' && event.shiftKey) {
            event.preventDefault();
            toggleFocus();

            return;
        }

        var shortcutMap = { b: 'bold', i: 'italic', k: 'link', '`': 'code' };
        var name = shortcutMap[key];

        if (name && !event.shiftKey) {
            event.preventDefault();

            var tpl = templates[name];

            if (tpl) {
                insert(tpl[0], tpl[1], tpl[2]);
            }
        }
    });

    // ---------------------------------------------------------------- 专注模式
    var editor = area.closest('.md-editor');

    function toggleFocus() {
        if (!editor) {
            return;
        }

        var on = editor.classList.toggle('is-focus');
        document.body.classList.toggle('md-focus-on', on);

        var btn = document.querySelector('[data-md-focus]');

        if (btn) {
            btn.classList.toggle('is-active', on);
            btn.title = on ? '退出专注模式（Esc 或 Ctrl+Shift+F）' : '专注模式（Ctrl+Shift+F）';
        }

        if (on) {
            area.focus();
        }
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && editor && editor.classList.contains('is-focus')) {
            toggleFocus();
        }
    });

    // ---------------------------------------------------------------- 草稿暂存
    // 每 800ms 把正文存进 localStorage，误关页面后能捞回来
    var draftKey = 'nb-md-draft:' + location.pathname;
    var originalValue = area.value;

    function saveDraft() {
        try {
            if (area.value !== originalValue) {
                localStorage.setItem(draftKey, JSON.stringify({
                    value: area.value,
                    title: (form && form.querySelector('[name="title"]') || {}).value || '',
                    time: Date.now()
                }));
            } else {
                localStorage.removeItem(draftKey);
            }
        } catch (error) {
            // 存储满或被禁用时忽略
        }
    }

    var draftTimer = null;
    area.addEventListener('input', function () {
        clearTimeout(draftTimer);
        draftTimer = setTimeout(saveDraft, 800);
    });

    if (form) {
        form.addEventListener('submit', function () {
            try {
                localStorage.removeItem(draftKey);
            } catch (error) {
                // 忽略
            }
        });
    }

    // 有草稿且与当前内容不同 → 顶部提示恢复
    try {
        var saved = localStorage.getItem(draftKey);

        if (saved) {
            var draft = JSON.parse(saved);

            if (draft && typeof draft.value === 'string' && draft.value !== '' && draft.value !== area.value) {
                var bar = document.createElement('div');
                bar.className = 'md-draft-bar';

                var when = new Date(draft.time || Date.now());
                var stamp = when.getMonth() + 1 + '/' + when.getDate() + ' '
                    + String(when.getHours()).padStart(2, '0') + ':' + String(when.getMinutes()).padStart(2, '0');

                bar.innerHTML = '<span>发现 ' + stamp + ' 的本地草稿（与当前内容不同）</span>'
                    + '<button type="button" class="btn btn-xs" data-draft-restore>恢复草稿</button>'
                    + '<button type="button" class="btn btn-xs btn-ghost" data-draft-drop>丢弃</button>';

                if (editor && editor.parentNode) {
                    editor.parentNode.insertBefore(bar, editor);
                }

                bar.querySelector('[data-draft-restore]').addEventListener('click', function () {
                    area.value = draft.value;
                    updateCount();
                    bar.remove();
                });

                bar.querySelector('[data-draft-drop]').addEventListener('click', function () {
                    try {
                        localStorage.removeItem(draftKey);
                    } catch (error) {
                        // 忽略
                    }

                    bar.remove();
                });
            }
        }
    } catch (error) {
        // 忽略
    }

    // ---------------------------------------------------------------- 语法速查
    document.addEventListener('click', function (event) {
        if (!event.target.closest('[data-md-help]')) {
            return;
        }

        event.preventDefault();

        window.uiAlert(
            [
                '【快捷键】',
                'Ctrl+B 加粗 · Ctrl+I 斜体 · Ctrl+K 链接 · Ctrl+` 行内代码',
                'Ctrl+S 保存 · Ctrl+Shift+F 专注模式 · Tab 缩进 · Esc 退出专注',
                '',
                '【常用语法】',
                '# 标题 / ## 二级标题 / ### 三级标题',
                '**加粗** · *斜体* · ~~删除线~~ · `行内代码`',
                '- 无序列表 · 1. 有序列表 · - [ ] 待办',
                '> 引用 · --- 分隔线 · ``` 代码块',
                '| 列 | 列 | 表格（第二行用 --- 分隔）',
                '[文字](链接) · ![描述](图片地址)'
            ].join('\n'),
            { title: 'Markdown 速查', okText: '知道了' }
        );
    });

    // ---------------------------------------------------------------- 正文插图
    // 选一张图 → 传到媒体库 → 在光标处插入 Markdown 图片语法
    var imageInput = document.createElement('input');
    imageInput.type = 'file';
    imageInput.accept = 'image/*';
    imageInput.hidden = true;
    document.body.appendChild(imageInput);

    var imageTip = document.createElement('span');
    imageTip.className = 'md-upload-tip';
    imageTip.hidden = true;

    var mdBar = document.querySelector('.md-bar');

    if (mdBar) {
        mdBar.appendChild(imageTip);
    } else if (form) {
        form.appendChild(imageTip);
    }

    function tip(text, ok) {
        imageTip.textContent = text;
        imageTip.hidden = false;
        imageTip.style.color = ok ? '#15803d' : '#d64545';

        clearTimeout(tip.timer);
        tip.timer = setTimeout(function () {
            imageTip.hidden = true;
        }, 4000);
    }

    imageInput.addEventListener('change', function () {
        if (!imageInput.files || !imageInput.files.length) {
            return;
        }

        var file = imageInput.files[0];
        var token = document.querySelector('input[name="_csrf"]');
        var data = new FormData();

        data.append('image', file);
        tip('上传中…', true);

        fetch(nbUrl('upload/image'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': token ? token.value : '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: data
        })
            .then(function (res) { return res.json(); })
            .then(function (result) {
                if (result && result.code === 0) {
                    var alt = file.name.replace(/\.[^.]+$/, '');
                    insert('![', '](' + result.url + ')', alt);
                    tip('已插入图片', true);
                } else {
                    tip((result && result.msg) || '上传失败', false);
                }
            })
            .catch(function () {
                tip('上传失败，请重试', false);
            })
            .finally(function () {
                imageInput.value = '';
            });
    });

    document.addEventListener('click', function (event) {
        var tool = event.target.closest('[data-md-insert]');

        if (tool && form && form.contains(tool)) {
            event.preventDefault();

            var kind = tool.getAttribute('data-md-insert');

            // 图片走上传，不再插入占位地址
            if (kind === 'image') {
                imageInput.click();

                return;
            }

            var tpl = templates[kind];

            if (tpl) {
                insert(tpl[0], tpl[1], tpl[2]);
            }

            return;
        }

        var previewBtn = event.target.closest('[data-md-preview]');
        var modal = document.querySelector('[data-md-preview-modal]');

        if (previewBtn) {
            event.preventDefault();

            if (!modal) {
                return;
            }

            var box = modal.querySelector('[data-md-preview-content]');
            var token = document.querySelector('input[name="_csrf"]');
            var body = new FormData();

            body.append('content', area.value);
            body.append('_csrf', token ? token.value : '');

            if (box) {
                box.innerHTML = '<p class="faint">正在渲染…</p>';
            }

            modal.hidden = false;

            fetch(nbUrl('admin/contents/preview'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': token ? token.value : ''
                },
                body: body
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (!box) {
                        return;
                    }

                    box.innerHTML = data && data.code === 0
                        ? data.html
                        : '<p class="faint">' + ((data && data.msg) || '预览失败') + '</p>';
                })
                .catch(function () {
                    if (box) {
                        box.innerHTML = '<p class="faint">预览失败，请稍后再试</p>';
                    }
                });

            return;
        }

        if (event.target.closest('[data-md-preview-close]') && modal) {
            modal.hidden = true;
            return;
        }

        if (event.target === modal) {
            modal.hidden = true;
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        var modal = document.querySelector('[data-md-preview-modal]');

        if (modal && !modal.hidden) {
            modal.hidden = true;
        }
    });

    // Ctrl/Cmd + S 直接保存
    document.addEventListener('keydown', function (event) {
        if (!(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 's') {
            return;
        }

        if (!form) {
            return;
        }

        event.preventDefault();

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    });
})();
// ---------------------------------------------------------------- 主题 / 插件压缩包上传：按钮变进度条
(function () {
    document.querySelectorAll('[data-upload-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var input = form.querySelector('[data-drop-input]');
            var button = form.querySelector('[data-upload-btn]');
            var wrap = form.querySelector('[data-upload-progress]');
            var bar = form.querySelector('[data-upload-bar]');
            var text = form.querySelector('[data-upload-text]');

            if (!input || !input.files || !input.files.length) {
                return;
            }

            event.preventDefault();

            var data = new FormData(form);
            var xhr = new XMLHttpRequest();

            if (button) {
                button.hidden = true;
            }

            if (wrap) {
                wrap.hidden = false;
            }

            function setProgress(percent) {
                var value = Math.max(0, Math.min(100, Math.round(percent)));

                if (bar) {
                    bar.style.width = value + '%';
                }

                if (text) {
                    text.textContent = value >= 100 ? '处理中…' : value + '%';
                }
            }

            setProgress(0);

            xhr.upload.addEventListener('progress', function (e) {
                if (e.lengthComputable) {
                    // 上传到 90%，剩下 10% 留给服务器解压
                    setProgress(e.loaded / e.total * 90);
                }
            });

            xhr.upload.addEventListener('load', function () {
                setProgress(95);
            });

            xhr.addEventListener('load', function () {
                setProgress(100);

                var result = null;

                try {
                    result = JSON.parse(xhr.responseText);
                } catch (error) {
                    result = null;
                }

                if (result && typeof result.code !== 'undefined') {
                    if (result.code === 0) {
                        window.uiAlert(result.msg || '安装完成');

                        setTimeout(function () {
                            location.reload();
                        }, 900);
                    } else {
                        window.uiAlert(result.msg || '安装失败');
                        reset();
                    }

                    return;
                }

                // 服务端返回了 HTML（非 AJAX 路径），直接刷新
                location.reload();
            });

            xhr.addEventListener('error', function () {
                window.uiAlert('上传失败，请检查网络后重试');
                reset();
            });

            function reset() {
                if (button) {
                    button.hidden = false;
                }

                if (wrap) {
                    wrap.hidden = true;
                }

                setProgress(0);
            }

            xhr.open('POST', form.action, true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.send(data);
        });
    });
})();
// ---------------------------------------------------------------- 站点域名：一键识别当前地址
(function () {
    if (window.__nbDomainBound) { return; }
    window.__nbDomainBound = true;

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-domain-auto]');

        if (!btn) {
            return;
        }

        event.preventDefault();

        var box = btn.closest('.input-with-btn');
        var input = box ? box.querySelector('[data-domain-input]') : null;

        if (!input) {
            return;
        }

        input.value = window.location.origin;
        // 触发自动保存
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
        input.setSelectionRange(input.value.length, input.value.length);
    });
})();

// ---------------------------------------------------------------- 右上角加载指示器
// 任何 AJAX 都可以用：var l = uiLoading('处理中…'); l.hide();
(function () {
    if (window.uiLoading) { return; }

    var box = null;
    var label = null;

    function ensure() {
        if (box) { return box; }

        box = document.createElement('div');
        box.className = 'nb-loading';
        box.hidden = true;
        box.innerHTML = '<span class="nb-spinner" aria-hidden="true"></span>'
            + '<span class="nb-loading__text"></span>';
        label = box.querySelector('.nb-loading__text');
        document.body.appendChild(box);

        return box;
    }

    // 最短展示时间：接口几十毫秒就返回时，转圈一闪而过反而像没反应
    var MIN_VISIBLE = 420;

    window.uiLoading = function (text) {
        var el = ensure();
        var started = Date.now();

        if (label) {
            label.textContent = text || '处理中…';
        }

        el.hidden = false;

        return {
            text: function (t) {
                if (label) { label.textContent = t; }
            },
            hide: function () {
                var left = MIN_VISIBLE - (Date.now() - started);

                if (left > 0) {
                    setTimeout(function () { el.hidden = true; }, left);

                    return;
                }

                el.hidden = true;
            }
        };
    };

    window.uiLoadingHide = function () {
        if (box) { box.hidden = true; }
    };
})();

// ---------------------------------------------------------------- 程序更新：AJAX 检查
(function () {
    if (window.__nbUpdateBound) { return; }
    window.__nbUpdateBound = true;

    var form = document.querySelector('[data-update-check]');

    if (!form) { return; }

    var btn = form.querySelector('[data-update-btn]');
    var box = document.querySelector('[data-update-result]');
    var endpoint = form.getAttribute('data-update-endpoint') || form.getAttribute('action') || '';
    var defaultLabel = btn ? btn.innerHTML : '';

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        if (btn) {
            btn.disabled = true;
            btn.textContent = '检查中…';
        }

        var loading = window.uiLoading ? window.uiLoading('正在检查更新…') : null;
        var csrf = form.querySelector('input[name="_csrf"]');
        var data = new FormData();

        data.append('_csrf', csrf ? csrf.value : '');

        fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: data
        })
            .then(function (res) { return res.json(); })
            .then(function (json) {
                if (!json || json.code !== 0) {
                    throw new Error((json && json.msg) || '检查失败，请稍后重试');
                }

                if (box) {
                    box.innerHTML = (json.data && json.data.html) || '';
                }

                // 有更新时把按钮从主色降为普通样式
                if (btn && json.data && json.data.has_update) {
                    btn.classList.remove('btn-primary');
                }
            })
            .catch(function (error) {
                if (box) {
                    var alert = document.createElement('div');
                    alert.className = 'alert alert-error mb-16';
                    alert.textContent = (error && error.message) || '网络异常，请稍后重试';
                    box.innerHTML = '';
                    box.appendChild(alert);
                }
            })
            .finally(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = defaultLabel;
                }

                if (loading) { loading.hide(); }
            });
    });
})();

// ---------------------------------------------------------------- 程序更新：AJAX 升级（SSE 实时日志）
(function () {
    if (window.__nbUpdateApplyBound) { return; }
    window.__nbUpdateApplyBound = true;

    var form = document.querySelector('[data-update-apply]');

    if (!form) { return; }

    var btn = form.querySelector('[data-update-apply-btn]');
    var endpoint = form.getAttribute('data-update-endpoint') || form.getAttribute('action') || '';
    var targetVer = form.getAttribute('data-update-to') || '';
    var resultBox = document.querySelector('[data-update-result]');
    var defaultLabel = btn ? btn.innerHTML : '';
    var running = false;
    var finished = false;
    var loading = null;
    var startedAt = 0;

    function panel() {
        var box = document.querySelector('[data-update-log]');

        if (box) { return box; }

        box = document.createElement('div');
        box.className = 'update-log';
        box.setAttribute('data-update-log', '');
        box.innerHTML = '<div class="update-log__head">'
            + '<span class="nb-spinner" aria-hidden="true"></span>'
            + '<span class="update-log__title">正在升级…</span>'
            + '</div>'
            + '<ol class="update-log__list" data-update-log-list></ol>';

        if (resultBox && resultBox.parentNode) {
            resultBox.parentNode.insertBefore(box, resultBox);
        } else {
            document.body.appendChild(box);
        }

        return box;
    }

    function addLine(text, kind) {
        var box = panel();
        var list = box.querySelector('[data-update-log-list]');
        var li = document.createElement('li');

        if (kind) { li.className = 'is-' + kind; }

        li.textContent = text;
        list.appendChild(li);

        if (li.scrollIntoView) {
            li.scrollIntoView({ block: 'nearest' });
        }

        return li;
    }

    function finish(ok, message) {
        finished = true;

        var box = panel();
        var title = box.querySelector('.update-log__title');
        var spinner = box.querySelector('.nb-spinner');
        var head = box.querySelector('.update-log__head');

        box.classList.remove('is-done', 'is-fail');
        box.classList.add(ok ? 'is-done' : 'is-fail');

        if (spinner) { spinner.remove(); }

        if (title) {
            title.textContent = ok ? '升级完成' : '升级失败';
        }

        if (message) {
            addLine(message, ok ? 'ok' : 'fail');
        }

        if (btn) {
            btn.disabled = false;
            btn.innerHTML = defaultLabel;
        }

        running = false;

        if (head) {
            var old = head.querySelector('.update-log__tip');

            if (old) { old.remove(); }

            var tip = document.createElement('span');
            tip.className = 'update-log__tip';

            if (ok) {
                tip.textContent = '页面即将刷新…';

                // 把「正在升级」的胶囊就地改成结果提示，替代页面顶部那条绿色横幅
                if (loading) {
                    loading.text('已升级到 v' + targetVer);
                    setTimeout(function () { loading.hide(); }, 1400);
                }

                setTimeout(function () { window.location.reload(); }, 1500);
            } else {
                tip.textContent = '可对照上方日志排查';

                if (loading) { loading.hide(); }
            }

            head.appendChild(tip);
        }
    }

    function handleEvent(raw) {
        var event = 'message';
        var dataLine = '';

        raw.split('\n').forEach(function (line) {
            if (line.indexOf('event:') === 0) { event = line.slice(6).trim(); }
            if (line.indexOf('data:') === 0) { dataLine += line.slice(5).trim(); }
        });

        if (dataLine === '') { return; }

        var payload = null;

        try { payload = JSON.parse(dataLine); } catch (e) { return; }

        if (event === 'log' && payload && payload.line) {
            addLine(payload.line);

            return;
        }

        if (event === 'done' && payload) {
            finish(!!payload.ok, payload.message || '');
        }
    }

    function run() {
        var csrf = form.querySelector('input[name="_csrf"]');
        var backup = form.querySelector('[data-backup-flag]');
        var data = new FormData();
        var box = panel();
        var title = box.querySelector('.update-log__title');
        var list = box.querySelector('[data-update-log-list]');

        data.append('_csrf', csrf ? csrf.value : '');
        data.append('backup_db', backup ? backup.value : '1');

        box.classList.remove('is-done', 'is-fail');

        if (list) { list.innerHTML = ''; }

        var oldTip = box.querySelector('.update-log__tip');

        if (oldTip) { oldTip.remove(); }

        if (title) { title.textContent = '正在升级到 v' + targetVer + '…'; }

        if (btn) {
            btn.disabled = true;
            btn.textContent = '升级中…';
        }

        finished = false;
        startedAt = Date.now();
        loading = window.uiLoading ? window.uiLoading('正在升级到 v' + targetVer + '…') : null;

        fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: data
        })
            .then(function (res) {
                if (!res.ok || !res.body) {
                    throw new Error('HTTP ' + res.status);
                }

                var reader = res.body.getReader();
                var decoder = new TextDecoder();
                var buffer = '';

                function pump() {
                    return reader.read().then(function (chunk) {
                        if (chunk.done) { return buffer; }

                        buffer += decoder.decode(chunk.value, { stream: true });

                        var idx;

                        while ((idx = buffer.indexOf('\n\n')) >= 0) {
                            handleEvent(buffer.slice(0, idx));
                            buffer = buffer.slice(idx + 2);
                        }

                        return pump();
                    });
                }

                return pump();
            })
            .catch(function (error) {
                finish(false, '连接中断：' + (error && error.message ? error.message : '未知错误'));
            })
            .finally(function () {
                // 成功时胶囊由 finish() 接管（改成「已升级到 vX」再淡出），
                // 这里只兜底「流结束但没收到 done 事件」的异常情况
                if (loading && !finished) {
                    loading.hide();
                }
            });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        if (running) { return; }

        var message = '将下载 v' + targetVer + ' 并覆盖 app/、install/、version.json'
            + '（主题与插件不受影响），升级过程请勿关闭页面。继续吗？';

        window.uiConfirm(message, {
            title: '升级到 v' + targetVer,
            okText: '开始升级',
            danger: true
        }).then(function (ok) {
            if (!ok) { return; }

            running = true;
            run();
        });
    });
})();

// ---------------------------------------------------------------- 编辑页保存后的反馈
// 从右侧栏底部点「发布 / 保存」后整页重载，浏览器会恢复上次滚动位置，
// 导致顶部那条「已保存」提示看不到，用户以为没保存成功。
(function () {
    var alert = document.querySelector('.alert');

    if (!alert) { return; }

    // 只在内容编辑页处理
    if (!document.querySelector('form.edit-grid')) { return; }

    alert.classList.add('alert--sticky');

    if (window.scrollY > 60) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
})();

// ---------------------------------------------------------------- 内容管理：批量操作
(function () {
    if (window.__nbBatchBound) { return; }
    window.__nbBatchBound = true;

    function bar() {
        return document.querySelector('[data-batch-bar]');
    }

    function items() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-check-item]'));
    }

    function selected() {
        return items().filter(function (el) { return el.checked; }).map(function (el) { return el.value; });
    }

    function sync() {
        var box = bar();

        if (!box) { return; }

        var ids = selected();
        var all = document.querySelector('[data-check-all]');
        var count = box.querySelector('[data-batch-count]');

        box.hidden = ids.length === 0;

        if (count) {
            count.textContent = '已选 ' + ids.length + ' 项';
        }

        if (all) {
            all.checked = ids.length > 0 && ids.length === items().length;
            all.indeterminate = ids.length > 0 && ids.length < items().length;
        }

        // 选中行高亮
        items().forEach(function (el) {
            var tr = el.closest('tr');

            if (tr) {
                tr.classList.toggle('is-checked', el.checked);
            }
        });
    }

    document.addEventListener('change', function (event) {
        var target = event.target;

        if (target.matches('[data-check-all]')) {
            items().forEach(function (el) { el.checked = target.checked; });
            sync();

            return;
        }

        if (target.matches('[data-check-item]')) {
            sync();

            return;
        }

        if (target.matches('[data-batch-action]')) {
            var box = bar();
            var cat = box ? box.querySelector('[data-batch-category]') : null;

            if (cat) {
                cat.hidden = target.value !== 'category';
            }
        }
    });

    document.addEventListener('click', function (event) {
        var box = bar();

        if (!box) { return; }

        if (event.target.closest('[data-batch-clear]')) {
            event.preventDefault();

            items().forEach(function (el) { el.checked = false; });
            sync();

            return;
        }

        var apply = event.target.closest('[data-batch-apply]');

        if (!apply) { return; }

        event.preventDefault();

        var ids = selected();

        if (ids.length === 0) { return; }

        var actionEl = box.querySelector('[data-batch-action]');
        var doValue = actionEl ? actionEl.value : '';

        if (doValue === '') {
            window.uiAlert('请先选择要执行的批量操作。', { title: '还没选操作' });

            return;
        }

        // 笔记不参与分类：全是笔记就直接拦下，混合时提示会跳过
        var notes = items().filter(function (el) {
            if (!el.checked) { return false; }

            var tr = el.closest('tr');

            return tr !== null && tr.getAttribute('data-row-type') === 'note';
        }).length;

        if (doValue === 'category') {
            if (notes === ids.length) {
                window.uiAlert('选中的全部是笔记，笔记不参与分类。', { title: '无法修改分类' });

                return;
            }

            var catEl = box.querySelector('[data-batch-category]');

            doValue = 'category:' + (catEl ? catEl.value : '0');
        }

        var labels = {
            trash: '移入回收站',
            force: '彻底删除',
            top: '置顶',
            untop: '取消置顶',
            'status:publish': '设为已发布',
            'status:draft': '设为草稿',
            'status:private': '设为私密'
        };

        var label = labels[doValue] || (doValue.indexOf('category:') === 0 ? '移到指定分类' : '批量更新');
        var danger = doValue === 'force' || doValue === 'trash';
        var message = '将对选中的 ' + ids.length + ' 条内容执行「' + label + '」';

        if (doValue.indexOf('category:') === 0 && notes > 0) {
            message += '（其中 ' + notes + ' 条笔记会被跳过，笔记不参与分类）';
        }

        if (doValue === 'force') {
            message += '，彻底删除后不可恢复（含评论）';
        }

        window.uiConfirm(message + '。', {
            title: '批量' + label,
            okText: danger ? '确定执行' : '确定',
            danger: danger
        }).then(function (ok) {
            if (!ok) { return; }

            var token = box.querySelector('[data-batch-token]');
            var form = document.createElement('form');

            form.method = 'post';
            form.action = box.getAttribute('data-batch-url') || nbUrl('admin/contents/batch');
            form.style.display = 'none';

            function add(name, value) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            }

            add('_csrf', token ? token.value : '');
            add('do', doValue);
            add('back', box.getAttribute('data-batch-back') || '');

            ids.forEach(function (id) { add('ids[]', id); });

            document.body.appendChild(form);
            apply.disabled = true;
            form.submit();
        });
    });
})();

// ---------------------------------------------------------------- 应用商店：安装 / 启用（AJAX）
// 安装按钮点击后转圈，装完变「去启用」；启用完变绿色「已启用」（disabled）
(function () {
    if (window.__nbStoreBound) { return; }
    window.__nbStoreBound = true;

    var SPIN = '<span class="btn-spinner" aria-hidden="true"></span>';

    function csrfToken() {
        var el = document.querySelector('input[name="_csrf"]');

        return el ? el.value : '';
    }

    function post(url, params) {
        var body = new URLSearchParams();

        body.append('_csrf', csrfToken());

        Object.keys(params || {}).forEach(function (key) {
            body.append(key, params[key]);
        });

        return fetch(window.nbUrl ? window.nbUrl(url) : '/' + url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        }).then(function (res) {
            return res.json();
        });
    }

    function stateEl(box) {
        var foot = box.closest('.store-card__foot');

        return foot ? foot.querySelector('[data-store-state]') : null;
    }

    /** 已启用（绿色、禁用） */
    function renderEnabled(box, version) {
        var state = stateEl(box);
        var local = version || box.getAttribute('data-local') || box.getAttribute('data-version') || '';

        box.setAttribute('data-active', '1');
        box.setAttribute('data-local', local);
        box.innerHTML = '<button class="btn btn-xs is-done" type="button" disabled>已启用</button>';

        if (state) {
            state.className = 'store-state is-active';
            state.textContent = '已启用 v' + (local !== '' ? local : '—');
        }
    }

    /** 已安装未启用（可以「去启用」） */
    function renderInstalled(box, version) {
        var state = stateEl(box);

        box.setAttribute('data-installed', '1');
        box.setAttribute('data-local', version || '');
        box.innerHTML = '<button class="btn btn-xs btn-primary" type="button" data-store-enable>去启用</button>';

        if (state) {
            state.className = 'store-state is-installed';
            state.textContent = '已安装 v' + (version !== '' ? version : '—');
        }
    }

    document.addEventListener('click', function (event) {
        var installBtn = event.target.closest('[data-store-install]');
        var enableBtn  = event.target.closest('[data-store-enable]');

        if (!installBtn && !enableBtn) { return; }

        event.preventDefault();

        var box = event.target.closest('[data-store-actions]');

        if (!box) { return; }

        var btn       = installBtn || enableBtn;
        var slug      = box.getAttribute('data-slug') || '';
        var type      = box.getAttribute('data-type') || 'plugin';
        var name      = btn.textContent.trim();
        var isInstall = !!installBtn;
        // 记下更新前的启用状态：更新不该把「已启用」变回「去启用」
        var wasActive = box.getAttribute('data-active') === '1';

        if (slug === '') { return; }

        btn.disabled = true;
        btn.innerHTML = SPIN + (isInstall ? '安装中…' : '启用中…');

        var loading = window.uiLoading
            ? window.uiLoading((isInstall ? '正在安装 ' : '正在启用 ') + '「' + slug + '」…')
            : null;

        var req = isInstall
            ? post('admin/store/install', { slug: slug, type: type })
            : post(type === 'theme' ? 'admin/themes/enable' : 'admin/plugins/enable', { id: slug });

        req.then(function (json) {
            if (!json || json.code !== 0) {
                throw new Error((json && json.msg) || '操作失败，请稍后重试');
            }

            var newVer = (json.data && json.data.version) || '';

            if (isInstall) {
                if (wasActive) {
                    renderEnabled(box, newVer);
                } else {
                    renderInstalled(box, newVer);
                }
            } else {
                renderEnabled(box, '');
            }
        }).catch(function (error) {
            btn.disabled = false;
            btn.textContent = name;

            var msg = (error && error.message) || '网络异常，请稍后重试';

            if (window.uiAlert) {
                window.uiAlert(msg, { title: '操作失败' });
            } else {
                alert(msg);
            }
        }).finally(function () {
            if (loading) { loading.hide(); }
        });
    });
})();


// ---------------------------------------------------------------- 插件页：启用 / 停用（AJAX）
// 操作成功后整页刷新，让「运行中」标记、菜单入口、底部状态一起更新
(function () {
    if (window.__nbPluginBound) { return; }
    window.__nbPluginBound = true;

    var SPIN = '<span class="btn-spinner" aria-hidden="true"></span>';

    function csrfToken() {
        var el = document.querySelector('input[name="_csrf"]');

        return el ? el.value : '';
    }

    function post(url, params) {
        var body = new URLSearchParams();

        body.append('_csrf', csrfToken());

        Object.keys(params || {}).forEach(function (key) {
            body.append(key, params[key]);
        });

        return fetch(window.nbUrl ? window.nbUrl(url) : '/' + url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        }).then(function (res) {
            return res.json();
        });
    }

    document.addEventListener('click', function (event) {
        var enableBtn  = event.target.closest('[data-plugin-enable]');
        var disableBtn = event.target.closest('[data-plugin-disable]');

        if (!enableBtn && !disableBtn) { return; }

        event.preventDefault();

        var btn      = enableBtn || disableBtn;
        var id       = btn.getAttribute('data-id') || '';
        var name     = btn.getAttribute('data-name') || id;
        var isEnable = !!enableBtn;
        var label    = btn.textContent.trim();

        if (id === '') { return; }

        btn.disabled = true;
        btn.innerHTML = SPIN + (isEnable ? '启用中…' : '停用中…');

        var loading = window.uiLoading
            ? window.uiLoading((isEnable ? '正在启用「' : '正在停用「') + name + '」…')
            : null;

        post(isEnable ? 'admin/plugins/enable' : 'admin/plugins/disable', { id: id })
            .then(function (json) {
                if (!json || json.code !== 0) {
                    throw new Error((json && json.msg) || '操作失败，请稍后重试');
                }

                window.location.reload();
            })
            .catch(function (error) {
                btn.disabled = false;
                btn.textContent = label;

                var msg = (error && error.message) || '网络异常，请稍后重试';

                if (window.uiAlert) {
                    window.uiAlert(msg, { title: '操作失败' });
                } else {
                    alert(msg);
                }
            })
            .finally(function () {
                if (loading) { loading.hide(); }
            });
    });
})();


// ---------------------------------------------------------------- 第三方账号：解绑（AJAX）
// 前台 /me 与后台用户页共用：成功后按钮立即变成「绑定」/ 去掉这一行，不刷新整页
(function () {
    if (window.__nbOauthUnbindBound) { return; }
    window.__nbOauthUnbindBound = true;

    var SPIN = '<span class="btn-spinner" aria-hidden="true"></span>';

    function csrfToken() {
        var el = document.querySelector('input[name="_csrf"]');

        return el ? el.value : '';
    }

    function post(url, params) {
        var body = new URLSearchParams();

        body.append('_csrf', csrfToken());

        Object.keys(params || {}).forEach(function (key) {
            body.append(key, params[key]);
        });

        return fetch(window.nbUrl ? window.nbUrl(url) : '/' + url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        }).then(function (res) {
            return res.json();
        });
    }

    function bindUrl(provider) {
        return (window.nbUrl ? window.nbUrl('auth/' + provider) : '/auth/' + provider) + '?bind=1';
    }

    /** 前台个人中心：状态文字改「未绑定」，按钮换成「绑定」 */
    function renderFrontDone(act, provider) {
        var item = act.closest('.me-bind__item') || act.parentNode;
        var state = item ? item.querySelector('[data-oauth-state]') : null;

        if (state) {
            state.textContent = '未绑定';
        }

        act.setAttribute('data-bound', '0');
        act.innerHTML = '<a class="btn btn-sm btn-primary" href="' + bindUrl(provider) + '">绑定</a>';
    }

    /** 后台用户页：解绑后把这一行收掉，并提示还能重新绑定 */
    function renderAdminDone(act, name) {
        if (act && act.parentNode) {
            act.parentNode.removeChild(act);
        }

        var box = document.querySelector('[data-oauth-list]');

        // 如果这个用户的所有第三方都解绑了，显示空提示
        if (box && box.querySelectorAll('[data-oauth-act]').length === 0) {
            var empty = document.createElement('p');
            empty.className = 'tiny faint';
            empty.style.margin = '0';
            empty.textContent = '这个用户还没有绑定第三方账号。';
            box.appendChild(empty);
        }
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-oauth-unbind]');

        if (!btn) { return; }

        event.preventDefault();

        var act      = btn.closest('[data-oauth-act]');
        var provider = act ? act.getAttribute('data-provider') : '';
        var name     = act ? (act.getAttribute('data-name') || provider) : provider;
        var userId   = btn.getAttribute('data-user-id') || (act ? act.getAttribute('data-user') : '') || '';
        var label    = btn.innerHTML;

        if (provider === '') { return; }

        var confirmText = userId !== ''
            ? '解绑后该用户不能再通过' + name + '登录，需要重新授权绑定。账号本身不受影响。'
            : '解绑后就不能用' + name + '登录这个账号了，确定吗？';

        var ask = window.uiConfirm
            ? window.uiConfirm(confirmText, { title: '解绑「' + name + '」', okText: '确定解绑', danger: true })
            : Promise.resolve(window.confirm(confirmText));

        ask.then(function (ok) {
            if (!ok) { return; }

            btn.disabled = true;
            btn.innerHTML = SPIN + '解绑中…';

            var loading = window.uiLoading ? window.uiLoading('正在解绑' + name + '…') : null;

            var params = { provider: provider };

            if (userId !== '') {
                params.user_id = userId;
            }

            post(userId !== '' ? 'admin/users/unbind' : 'me/unbind', params)
                .then(function (json) {
                    if (!json || json.code !== 0) {
                        throw new Error((json && json.msg) || '解绑失败，请稍后重试');
                    }

                    if (userId !== '') {
                        renderAdminDone(act, name);
                    } else {
                        renderFrontDone(act, provider);
                    }

                    if (window.uiToast) {
                        window.uiToast(json.msg || '已解绑');
                    }
                })
                .catch(function (error) {
                    btn.disabled = false;
                    btn.innerHTML = label;

                    var msg = (error && error.message) || '网络异常，请稍后重试';

                    if (window.uiAlert) {
                        window.uiAlert(msg, { title: '解绑失败' });
                    } else {
                        alert(msg);
                    }
                })
                .finally(function () {
                    if (loading) { loading.hide(); }
                });
        });
    });
})();
