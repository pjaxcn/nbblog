/**
 * Default 主题功能扩展
 * 登录弹窗 / 抽屉 / 点赞收藏 / 卡片菜单 / 前台发布笔记
 */
(function () {
    // 前台 AJAX 前缀：由 <body data-base> 提供，兼容「动态模式」（/index.php/）
    var BASE = (document.body && document.body.getAttribute('data-base')) || '/';

    if (BASE.charAt(BASE.length - 1) !== '/') { BASE += '/'; }

    function nbUrl(path) {
        return BASE + String(path || '').replace(/^\/+/, '');
    }

    window.nbUrl = window.nbUrl || nbUrl;
    'use strict';

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function post(url, body, noToken) {
        var headers = { 'X-Requested-With': 'XMLHttpRequest' };

        if (!noToken) {
            headers['X-CSRF-Token'] = csrf();
        }

        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: headers,
            body: body
        });
    }

    /* ------------------------------------------------------------ 登录弹窗 */
    var modal = document.querySelector('[data-auth-modal]');

    function openAuth(mode) {
        if (!modal) {
            return;
        }

        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        switchAuthTab(mode || 'login');
    }

    function closeAuth() {
        if (!modal) {
            return;
        }

        modal.hidden = true;
        document.body.style.overflow = '';
    }

    function switchAuthTab(mode) {
        if (!modal) {
            return;
        }

        modal.querySelectorAll('[data-auth-tab]').forEach(function (tab) {
            tab.classList.toggle('is-active', tab.getAttribute('data-auth-tab') === mode);
        });

        modal.querySelectorAll('[data-auth-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-auth-panel') !== mode;
        });
    }

    function authError(form, text, ok) {
        var box = form ? form.querySelector('[data-auth-error]') : null;

        if (!box) {
            return;
        }

        box.textContent = text;
        box.hidden = false;
        box.style.color = ok ? '#16a34a' : '#d64545';
    }

    /* ------------------------------------------------------------ 抽屉 */
    function openDrawer() {
        var drawer = document.querySelector('[data-drawer]');
        var mask = document.querySelector('[data-drawer-mask]');

        if (drawer) {
            drawer.classList.add('open');
        }

        if (mask) {
            mask.hidden = false;
            mask.classList.add('open');
        }

        document.body.style.overflow = 'hidden';
    }

    function closeDrawer() {
        var drawer = document.querySelector('[data-drawer]');
        var mask = document.querySelector('[data-drawer-mask]');

        if (drawer) {
            drawer.classList.remove('open');
        }

        if (mask) {
            mask.classList.remove('open');
            mask.hidden = true;
        }

        document.body.style.overflow = '';
    }

    /* ------------------------------------------------------------ 点击行为 */
    document.addEventListener('click', function (event) {
        var open = event.target.closest('[data-auth-open]');

        if (open) {
            event.preventDefault();
            openAuth(open.getAttribute('data-auth-open') || 'login');
            return;
        }

        if (event.target.closest('[data-auth-close]')) {
            event.preventDefault();
            closeAuth();
            return;
        }

        var tab = event.target.closest('[data-auth-tab]');

        if (tab && modal && modal.contains(tab)) {
            event.preventDefault();
            switchAuthTab(tab.getAttribute('data-auth-tab') || 'login');
            return;
        }

        if (event.target.closest('[data-drawer-open]')) {
            event.preventDefault();
            openDrawer();
            return;
        }

        if (event.target.closest('[data-drawer-close]') || event.target.closest('[data-drawer-mask]')) {
            event.preventDefault();
            closeDrawer();
            return;
        }

        var drawer = document.querySelector('[data-drawer]');

        if (drawer && drawer.classList.contains('open')) {
            var drawerLink = event.target.closest('a[href]');

            if (drawerLink && drawer.contains(drawerLink) && drawerLink.target !== '_blank') {
                closeDrawer();
            }
        }

        /* 卡片菜单 */
        var menuBtn = event.target.closest('[data-card-menu]');

        if (menuBtn) {
            event.preventDefault();

            var wrap = menuBtn.closest('.card-menu');
            var pop = wrap ? wrap.querySelector('.card-menu__pop') : null;

            document.querySelectorAll('.card-menu__pop').forEach(function (item) {
                if (item !== pop) {
                    item.hidden = true;
                }
            });

            if (pop) {
                pop.hidden = !pop.hidden;
            }

            return;
        }

        if (!event.target.closest('.card-menu')) {
            document.querySelectorAll('.card-menu__pop').forEach(function (item) {
                item.hidden = true;
            });
        }

        var del = event.target.closest('[data-content-delete]');

        if (del) {
            event.preventDefault();
            deleteContent(del);
            return;
        }

        var like = event.target.closest('[data-like]');

        if (like) {
            event.preventDefault();
            toggleLike(like);
            return;
        }

        var fav = event.target.closest('[data-favorite]');

        if (fav) {
            event.preventDefault();
            toggleFavorite(fav);
            return;
        }

        /* Emoji 分组 */
        var emojiTab = event.target.closest('[data-emoji-group]');

        if (emojiTab) {
            event.preventDefault();

            var emojiPop = emojiTab.closest('[data-emoji-pop]');
            var grid = emojiPop ? emojiPop.querySelector('[data-emoji-grid]') : null;

            if (emojiPop) {
                emojiPop.querySelectorAll('[data-emoji-group]').forEach(function (item) {
                    item.classList.toggle('is-active', item === emojiTab);
                });
            }

            if (grid) {
                renderEmoji(grid, emojiTab.getAttribute('data-emoji-group'));
            }

            return;
        }

        /* 编辑器工具 */
        var tool = event.target.closest('[data-md]');

        if (tool) {
            event.preventDefault();
            handleTool(tool);
            return;
        }

        /* 移动端搜索展开 */
        var searchBtn = event.target.closest('.search__btn');

        if (searchBtn) {
            var searchForm = searchBtn.closest('form.search');

            if (searchForm && window.matchMedia('(max-width: 760px)').matches && !searchForm.classList.contains('is-open')) {
                event.preventDefault();
                searchForm.classList.add('is-open');

                var input = searchForm.querySelector('input[name="q"]');

                if (input) {
                    input.focus();
                }
            }
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        closeAuth();
        closeDrawer();

        document.querySelectorAll('.card-menu__pop').forEach(function (item) {
            item.hidden = true;
        });
    });

    /* ------------------------------------------------------------ 登录 / 注册 / 重置 */
    document.addEventListener('submit', function (event) {
        var form = event.target.closest('.auth-form');

        if (!form) {
            return;
        }

        event.preventDefault();

        var box = form.querySelector('[data-auth-error]');

        if (box) {
            box.hidden = true;
        }

        if (form.id === 'auth-register-form' || form.id === 'auth-reset-form') {
            var pwd = form.querySelector('input[name="password"]');
            var confirm = form.querySelector('input[name="password_confirm"]');

            if (pwd && confirm && pwd.value !== confirm.value) {
                authError(form, '两次输入的密码不一致', false);
                return;
            }
        }

        var button = form.querySelector('button[type="submit"]');

        if (button) {
            button.disabled = true;
        }

        fetch(form.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.code === 0) {
                    if (form.id === 'auth-reset-form') {
                        switchAuthTab('login');

                        var loginForm = document.getElementById('auth-login-form');
                        var emailInput = form.querySelector('input[name="email"]');
                        var account = loginForm ? loginForm.querySelector('input[name="account"]') : null;

                        if (emailInput && account) {
                            account.value = emailInput.value.trim();
                        }

                        authError(loginForm, data.msg || '密码已重置，请用新密码登录', true);
                        return;
                    }

                    try {
                        var remember = form.querySelector('input[name="remember"]');
                        var accountInput = form.querySelector('input[name="account"]');

                        if (form.id === 'auth-login-form' && remember && remember.checked && accountInput) {
                            localStorage.setItem('nb-remember-account', accountInput.value.trim());
                        }
                    } catch (error) {
                        // 忽略
                    }

                    location.href = data.next || location.href;
                    return;
                }

                authError(form, (data && data.msg) || '操作失败', false);
            })
            .catch(function () {
                authError(form, '网络错误，请稍后再试', false);
            })
            .finally(function () {
                if (button) {
                    button.disabled = false;
                }
            });
    });

    /* 发送验证码 */
    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-send-code]');

        if (!btn) {
            return;
        }

        event.preventDefault();

        var form = btn.closest('form');
        var email = form ? form.querySelector('input[name="email"]') : null;

        if (!email || email.value.indexOf('@') === -1) {
            authError(form, '请先填写注册时使用的邮箱', false);
            return;
        }

        var origin = btn.textContent;

        btn.disabled = true;
        btn.textContent = '发送中…';

        var body = new URLSearchParams();
        var sendUrl = btn.getAttribute('data-send-url') || '/password/send';

        body.append('email', email.value.trim());

        post(sendUrl, body)
            .then(function (response) { return response.json(); })
            .then(function (data) {
                authError(form, (data && data.msg) || '发送失败', !!(data && data.code === 0));

                if (!data || data.code !== 0) {
                    btn.disabled = false;
                    btn.textContent = origin;
                    return;
                }

                var left = 60;
                btn.textContent = left + 's 后重发';

                var timer = setInterval(function () {
                    left -= 1;

                    if (left <= 0) {
                        clearInterval(timer);
                        btn.disabled = false;
                        btn.textContent = origin;
                    } else {
                        btn.textContent = left + 's 后重发';
                    }
                }, 1000);
            })
            .catch(function () {
                btn.disabled = false;
                btn.textContent = origin;
            });
    });

    /* 自动打开弹窗 */
    (function () {
        var param = new URLSearchParams(location.search).get('auth');

        if (param && modal) {
            openAuth(param === 'register' ? 'register' : (param === 'reset' ? 'reset' : 'login'));
        }
    })();

    /* ------------------------------------------------------------ 点赞 / 收藏 */
    function toggleLike(button) {
        var id = button.getAttribute('data-like');

        if (!id || button.disabled) {
            return;
        }

        button.disabled = true;

        post(nbUrl('like/' + id), new URLSearchParams())
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || data.code !== 0) {
                    if (window.uiAlert) {
                        window.uiAlert((data && data.msg) || '点赞失败');
                    }

                    return;
                }

                button.classList.toggle('is-active', !!data.liked);

                var count = button.querySelector('[data-like-count]');

                if (count) {
                    count.textContent = data.likes;
                }

                var label = button.querySelector('[data-like-label]');

                if (label) {
                    label.textContent = data.liked ? '已赞' : '点赞';
                }
            })
            .catch(function () {
                // 忽略
            })
            .finally(function () {
                button.disabled = false;
            });
    }

    function toggleFavorite(button) {
        var id = button.getAttribute('data-favorite');

        if (!id || button.disabled) {
            return;
        }

        button.disabled = true;

        post(nbUrl('favorite/' + id), new URLSearchParams())
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || data.code !== 0) {
                    if (window.uiAlert) {
                        window.uiAlert((data && data.msg) || '收藏失败');
                    }

                    return;
                }

                button.classList.toggle('is-active', !!data.favorited);

                var label = button.querySelector('[data-fav-label]');

                if (label) {
                    label.textContent = data.favorited ? '已收藏' : '收藏';
                }
            })
            .catch(function () {
                // 忽略
            })
            .finally(function () {
                button.disabled = false;
            });
    }

    /* ------------------------------------------------------------ 删除内容 */
    function deleteContent(button) {
        var id = button.getAttribute('data-content-delete');

        if (!id) {
            return;
        }

        var ask = window.uiConfirm
            ? window.uiConfirm('删除后可在后台回收站找回，确定删除吗？', { title: '删除确认', okText: '确定删除' })
            : Promise.resolve(window.confirm('确定删除吗？'));

        ask.then(function (ok) {
            if (!ok) {
                return;
            }

            post(nbUrl('content/' + id + '/delete'), new URLSearchParams())
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (!data || data.code !== 0) {
                        if (window.uiAlert) {
                            window.uiAlert((data && data.msg) || '删除失败');
                        }

                        return;
                    }

                    var card = button.closest('.post-card');

                    if (card) {
                        card.remove();
                    }

                    if (/^\/(post|note)\//.test(location.pathname)) {
                        location.href = '/';
                    }
                })
                .catch(function () {
                    // 忽略
                });
        });
    }

    /* ------------------------------------------------------------ 发布笔记 */
    var emojiCache = null;

    function emojiData() {
        if (emojiCache) {
            return emojiCache;
        }

        emojiCache = {
            smile: '😀 😄 😁 😂 🤣 😊 😇 🙂 😉 😍 🥰 😘 😜 🤪 😎 🤩 🥳 😏 😢 😭 😤 😱 🤔 😴 🤤 😷 🤒 🥺 😳'.split(' '),
            gesture: '👍 👎 👌 ✌️ 🤞 🤟 🤘 👏 🙌 🙏 💪 🤝 👋 🖐️ ✋ 🤙 👉 👈 👆 👇 ☝️'.split(' '),
            object: '💻 📱 ⌨️ 🖱️ 💡 🔧 🔨 📦 📚 ✏️ 📝 📌 📎 🗂️ ☕ 🍜 🎧 🎮 📷 🎬 🚀 ⭐ 🔥 💯 ✅ ❌ ⚡'.split(' '),
            symbol: '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 ♥️ ★ ☆ ✨ 💫 ⚡ 🔥 ✅ ❌ ➕ ➖ ❓ ❗'.split(' '),
            kaomoji: ['(・∀・)', '(￣▽￣)', '(๑•̀ㅂ•́)و✧', '(╯°□°）╯', 'ヾ(≧▽≦*)o', '(´･ω･`)', 'ᕕ( ᐛ )ᕗ', '(๑´ㅂ`๑)', '~(￣▽￣)~*', '( •̀ ω •́ )✧']
        };

        return emojiCache;
    }

    function renderEmoji(grid, group) {
        if (!grid) {
            return;
        }

        var list = emojiData()[group] || [];
        grid.innerHTML = '';

        list.forEach(function (char) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'emoji-item';
            btn.textContent = char;
            btn.addEventListener('click', function () {
                var form = grid.closest('form');
                var input = form ? form.querySelector('[data-editor-input]') : null;

                if (input) {
                    insertAtCursor(input, char);
                }
            });
            grid.appendChild(btn);
        });
    }

    function insertAtCursor(input, text) {
        var start = input.selectionStart || 0;
        var end = input.selectionEnd || 0;
        var value = input.value;

        input.value = value.slice(0, start) + text + value.slice(end);
        input.focus();
        input.setSelectionRange(start + text.length, start + text.length);
    }

    function handleTool(tool) {
        var form = tool.closest('form');
        var input = form ? form.querySelector('[data-editor-input]') : null;
        var kind = tool.getAttribute('data-md');

        if (!form) {
            return;
        }

        if (kind === 'emoji') {
            var pop = form.querySelector('[data-emoji-pop]');

            if (pop) {
                pop.hidden = !pop.hidden;
                renderEmoji(pop.querySelector('[data-emoji-grid]'), 'smile');
            }

            return;
        }

        if (kind === 'image') {
            var file = form.querySelector('[data-editor-image]');

            if (file) {
                file.click();
            }

            return;
        }

        if (!input) {
            return;
        }

        if (kind === 'topic') {
            var start = input.selectionStart || 0;
            var needsSpace = input.value !== '' && !/\s$/.test(input.value.slice(0, start));
            insertAtCursor(input, (needsSpace ? ' ' : '') + '#');
            return;
        }

        if (kind === 'link') {
            insertAtCursor(input, '[](https://)');
        }
    }

    document.addEventListener('change', function (event) {
        var file = event.target.closest('[data-editor-image]');

        if (!file || !file.files || !file.files.length) {
            return;
        }

        var form = file.closest('form');
        var input = form ? form.querySelector('[data-editor-input]') : null;
        var status = form ? form.querySelector('[data-editor-status]') : null;
        var data = new FormData();

        data.append('image', file.files[0]);

        if (status) {
            status.textContent = '上传中…';
        }

        fetch(nbUrl('upload/image'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrf()
            },
            body: data
        })
            .then(function (response) { return response.json(); })
            .then(function (res) {
                if (!res || res.code !== 0) {
                    if (window.uiAlert) {
                        window.uiAlert((res && res.msg) || '上传失败');
                    }
                } else if (input) {
                    insertAtCursor(input, '![](' + res.url + ')');
                }

                if (status) {
                    status.textContent = '';
                }
            })
            .catch(function () {
                if (status) {
                    status.textContent = '上传失败';
                }
            })
            .finally(function () {
                file.value = '';
            });
    });

    /* 记住上次登录账号 */
    try {
        var remembered = localStorage.getItem('nb-remember-account');
        var accountField = document.querySelector('#auth-login-form input[name="account"]');

        if (remembered && accountField && accountField.value === '') {
            accountField.value = remembered;
        }
    } catch (error) {
        // 忽略
    }
})();

/* ------------------------------------------------------------------
   页面顶部提示条：3 秒后淡出移除
   ------------------------------------------------------------------ */
(function () {
    function dismiss() {
        var alerts = document.querySelectorAll('.alert');

        if (!alerts.length) {
            return;
        }

        alerts.forEach(function (el) {
            if (el.dataset.autoHide === '1') {
                return;
            }

            el.dataset.autoHide = '1';
            el.style.transition = 'opacity .35s ease, transform .35s ease';

            setTimeout(function () {
                el.style.opacity = '0';
                el.style.transform = 'translateY(-4px)';

                setTimeout(function () {
                    el.remove();
                }, 380);
            }, 3000);
        });
    }

    dismiss();
    document.addEventListener('pjax:complete', dismiss);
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
// ---------------------------------------------------------------- 回到顶部
(function () {
    if (window.__nbBackTopBound) { return; }
    window.__nbBackTopBound = true;

    var btn = document.querySelector('[data-to-top]');

    if (!btn) {
        return;
    }

    var threshold = 300;

    function sync() {
        if (window.pageYOffset > threshold) {
            btn.classList.add('is-show');
        } else {
            btn.classList.remove('is-show');
        }
    }

    window.addEventListener('scroll', sync, { passive: true });
    sync();

    btn.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
})();

// ---------------------------------------------------------------- 评论表情面板
(function () {
    if (window.__nbEmojiBound) { return; }
    window.__nbEmojiBound = true;

    function closePanels(except) {
        var panels = document.querySelectorAll('[data-emoji-panel]');

        for (var i = 0; i < panels.length; i++) {
            if (panels[i] !== except) {
                panels[i].hidden = true;
            }
        }

        var toggles = document.querySelectorAll('[data-emoji-toggle]');

        for (var j = 0; j < toggles.length; j++) {
            toggles[j].setAttribute('aria-expanded', 'false');
        }
    }

    function insertEmoji(area, text) {
        if (!area) { return; }

        var start = typeof area.selectionStart === 'number' ? area.selectionStart : area.value.length;
        var end = typeof area.selectionEnd === 'number' ? area.selectionEnd : area.value.length;
        var value = area.value;

        area.value = value.slice(0, start) + text + value.slice(end);
        area.selectionStart = start + text.length;
        area.selectionEnd = start + text.length;
        area.focus();
        area.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('[data-emoji-toggle]');

        if (toggle) {
            event.preventDefault();

            var form = toggle.closest('form');
            var panel = form ? form.querySelector('[data-emoji-panel]') : null;

            if (!panel) { return; }

            var willOpen = panel.hidden;

            closePanels(willOpen ? panel : null);
            panel.hidden = !willOpen;
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');

            return;
        }

        var item = event.target.closest('[data-emoji]');

        if (item) {
            event.preventDefault();

            var owner = item.closest('form');
            var area = owner ? owner.querySelector('textarea[name="content"]') : null;

            insertEmoji(area, item.getAttribute('data-emoji') || '');

            // 选完就收起面板，把注意力还给输入框
            closePanels(null);

            return;
        }

        if (!event.target.closest('[data-emoji-panel]')) {
            closePanels(null);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closePanels(null);
        }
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
