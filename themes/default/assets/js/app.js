/* nbblog 前台脚本（主题自带）：深色模式、复制链接、评论回复、目录高亮 */
(function () {
    // 前台 AJAX 前缀：由 <body data-base> 提供，兼容「动态模式」（/index.php/）
    var BASE = (document.body && document.body.getAttribute('data-base')) || '/';

    if (BASE.charAt(BASE.length - 1) !== '/') { BASE += '/'; }

    function nbUrl(path) {
        return BASE + String(path || '').replace(/^\/+/, '');
    }

    window.nbUrl = window.nbUrl || nbUrl;
    'use strict';

    var root = document.documentElement;
    var KEY = 'nb-theme-front';

    function resolve(mode) {
        if (mode === 'dark' || mode === 'light') {
            return mode;
        }
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    function apply(mode) {
        root.setAttribute('data-mode', resolve(mode));
    }

    apply(localStorage.getItem(KEY) || 'auto');

    // ---------------------------------------------------------------- 轻提示弹窗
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
                + '<button type="button" class="btn btn-primary" data-dialog-ok></button>'
                + '</div></div>';

            mask.querySelector('.ui-dialog__title').textContent = opts.title || '提示';
            mask.querySelector('.ui-dialog__text').textContent = opts.message || '';
            mask.querySelector('[data-dialog-ok]').textContent = opts.okText || '知道了';

            var cancel = mask.querySelector('[data-dialog-cancel]');
            cancel.style.display = opts.cancelText ? '' : 'none';
            cancel.textContent = opts.cancelText || '取消';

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

            mask.querySelector('[data-dialog-ok]').addEventListener('click', function () { close(true); });
            cancel.addEventListener('click', function () { close(false); });
            mask.addEventListener('click', function (event) {
                if (event.target === mask) {
                    close(false);
                }
            });
            document.addEventListener('keydown', onKey);
            document.body.appendChild(mask);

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
            title: opts.title,
            message: message,
            okText: opts.okText,
            autoClose: opts.autoClose || 3000
        });
    };

    window.uiConfirm = function (message, options) {
        var opts = options || {};

        return openDialog({
            title: opts.title,
            message: message,
            okText: opts.okText || '确定',
            cancelText: opts.cancelText || '取消'
        });
    };

    // ---------------------------------------------------------------- 点击行为
    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('[data-theme-toggle]');
        if (toggle) {
            var next = root.getAttribute('data-mode') === 'dark' ? 'light' : 'dark';
            localStorage.setItem(KEY, next);
            apply(next);
            return;
        }

        var copy = event.target.closest('[data-copy-link]');
        if (copy) {
            event.preventDefault();
            copyText(copy.getAttribute('href') || window.location.href, copy);
            return;
        }

        var copyUrl = event.target.closest('[data-copy-url]');
        if (copyUrl) {
            event.preventDefault();
            copyText(copyUrl.getAttribute('data-copy-url') || '', copyUrl);
            return;
        }

        // 评论回复
        var reply = event.target.closest('[data-reply]');
        var replyParent = document.querySelector('[data-reply-parent]');
        var replyHint = document.querySelector('[data-reply-hint]');
        var replyName = document.querySelector('[data-reply-name]');
        var commentForm = document.querySelector('.comment-form');

        if (reply && replyParent) {
            replyParent.value = reply.getAttribute('data-parent') || '0';
            if (replyName) {
                replyName.textContent = reply.getAttribute('data-name') || '';
            }
            if (replyHint) {
                replyHint.hidden = false;
            }
            if (commentForm) {
                commentForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                var textarea = commentForm.querySelector('textarea');
                if (textarea) {
                    textarea.focus();
                }
            }
            return;
        }

        var cancelReply = event.target.closest('[data-reply-cancel]');
        if (cancelReply && replyParent) {
            replyParent.value = '0';
            if (replyHint) {
                replyHint.hidden = true;
            }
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

    // ---------------------------------------------------------------- 目录高亮
    var tocLinks = document.querySelectorAll('.toc a[href^="#"]');
    var headings = [];

    tocLinks.forEach(function (link) {
        var target = document.getElementById(link.getAttribute('href').slice(1));
        if (target) {
            headings.push({ target: target, link: link });
        }
    });

    if (headings.length && 'IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }
                headings.forEach(function (item) {
                    item.link.classList.toggle('is-active', item.target === entry.target);
                });
            });
        }, { rootMargin: '-80px 0px -70% 0px' });

        headings.forEach(function (item) {
            observer.observe(item.target);
        });
    }
})();

// ---------------------------------------------------------------- 头像上传（个人中心）
// 用事件委托实现：pjax 无刷新跳转后新插入的节点无需重新绑定也能用
(function () {
    if (window.__nbAvatarBound) { return; }
    window.__nbAvatarBound = true;

    function boxOf(el) {
        return el ? el.closest('[data-avatar]') : null;
    }

    function metaToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function tip(box, text, ok) {
        if (!box) { return; }

        var el = box.querySelector('[data-avatar-tip]');

        if (!el) { return; }

        el.textContent = text;
        el.hidden = false;
        el.style.color = ok ? '#15803d' : '#d64545';
    }

    function render(box, url, name) {
        if (!box) { return; }

        var preview = box.querySelector('[data-avatar-preview]');

        if (!preview) { return; }

        if (url) {
            preview.innerHTML = '<img src="' + url.replace(/"/g, '&quot;') + '" alt="">';
            return;
        }

        var letter = (name || '?').trim().charAt(0) || '?';
        preview.innerHTML = '<span class="me-avatar__empty">' + letter + '</span>';
    }

    document.addEventListener('click', function (event) {
        var up = event.target.closest('[data-avatar-upload]');

        if (up) {
            var upBox = boxOf(up);
            var upFile = upBox ? upBox.querySelector('[data-avatar-file]') : null;

            if (upFile) {
                upFile.click();
            }

            return;
        }

        var clear = event.target.closest('[data-avatar-clear]');

        if (!clear) {
            return;
        }

        event.preventDefault();

        var box = boxOf(clear);

        if (!box) { return; }

        var input = box.querySelector('[data-avatar-input]');
        var file = box.querySelector('[data-avatar-file]');
        var form = box.closest('form');
        var nick = form ? form.querySelector('[name="nickname"]') : null;

        if (input) { input.value = ''; }
        if (file) { file.value = ''; }

        render(box, '', nick ? nick.value : '');
        tip(box, '已清除，保存后生效', true);
    });

    document.addEventListener('input', function (event) {
        var input = event.target.closest('[data-avatar-input]');

        if (!input) { return; }

        render(boxOf(input), input.value.trim(), '');
    });

    document.addEventListener('change', function (event) {
        var file = event.target.closest('[data-avatar-file]');

        if (!file || !file.files || !file.files.length) {
            return;
        }

        var box = boxOf(file);

        if (!box) { return; }

        var input = box.querySelector('[data-avatar-input]');
        var uploadBtn = box.querySelector('[data-avatar-upload]');
        var data = new FormData();

        data.append('image', file.files[0]);

        if (uploadBtn) {
            uploadBtn.disabled = true;
            uploadBtn.textContent = '上传中…';
        }

        tip(box, '上传中…', true);

        fetch(nbUrl('upload/image'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': metaToken(),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: data
        })
            .then(function (res) { return res.json(); })
            .then(function (result) {
                if (result && result.code === 0) {
                    if (input) {
                        input.value = result.url;
                    }

                    render(box, result.url, '');
                    tip(box, '已上传，点「保存资料」后生效', true);
                } else {
                    tip(box, (result && result.msg) || '上传失败', false);
                }
            })
            .catch(function () {
                tip(box, '上传失败，请重试', false);
            })
            .finally(function () {
                file.value = '';

                if (uploadBtn) {
                    uploadBtn.disabled = false;
                    uploadBtn.textContent = '上传图片';
                }
            });
    });
})();