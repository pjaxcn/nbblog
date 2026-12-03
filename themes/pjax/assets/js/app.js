/* nbblog 主题 Pjax：深色模式（data-theme）、移动端抽屉、复制、评论回复、目录高亮 */
(function () {
    'use strict';

    var root = document.documentElement;
    var KEY = 'nb-theme-pjax';

    /**
     * 前台 AJAX 地址前缀
     *
     * 模板写到 <body data-base>：伪静态 → "/"，动态（未配伪静态）→ "/index.php/"
     * 所有请求都走 nbUrl()，别写死 '/like/xxx' 这类绝对路径。
     */
    var BASE = (document.body && document.body.getAttribute('data-base')) || '/';

    if (BASE.charAt(BASE.length - 1) !== '/') {
        BASE += '/';
    }

    function nbUrl(path) {
        return BASE + String(path || '').replace(/^\/+/, '');
    }

    window.nbUrl = nbUrl;

    function toMinutes(value) {
        var parts = String(value || '').split(':');
        var hours = parseInt(parts[0], 10);
        var minutes = parseInt(parts[1], 10);

        if (isNaN(hours)) {
            hours = 0;
        }

        if (isNaN(minutes)) {
            minutes = 0;
        }

        return hours * 60 + minutes;
    }

    function inDarkRange() {
        var now = new Date();
        var current = now.getHours() * 60 + now.getMinutes();
        var from = toMinutes(window.NB_DARK_FROM || '19:00');
        var to = toMinutes(window.NB_DARK_TO || '07:00');

        if (from === to) {
            return false;
        }

        return from < to ? (current >= from && current < to) : (current >= from || current < to);
    }

    function resolveAuto() {
        var mode = window.NB_COLOR_MODE || 'system';

        if (mode === 'time') {
            return inDarkRange() ? 'dark' : 'light';
        }

        if (mode === 'dark' || mode === 'light') {
            return mode;
        }

        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    function resolve(mode) {
        if (mode === 'dark' || mode === 'light') {
            return mode;
        }

        return resolveAuto();
    }

    function apply(mode) {
        root.setAttribute('data-theme', resolve(mode));
    }

    var savedMode = localStorage.getItem(KEY) || 'auto';

    apply(savedMode);

    // 手动切换：浅色 → 深色 → 自动
    window.toggleTheme = function () {
        var order = ['light', 'dark', 'auto'];
        var index = order.indexOf(savedMode);

        savedMode = order[(index + 1) % 3];
        localStorage.setItem(KEY, savedMode);
        apply(savedMode);
    };

    // 按夜间时段自动时，每分钟检查一次是否跨过边界
    if ((window.NB_COLOR_MODE || 'system') === 'time' && savedMode === 'auto') {
        setInterval(function () {
            apply('auto');
        }, 60000);
    }

    // 移动端抽屉
    function openDrawer() {
        var drawer = document.querySelector('[data-drawer]');
        var mask = document.querySelector('[data-drawer-mask]');
        if (drawer) {
            drawer.classList.add('open');
        }
        if (mask) {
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
        }
        document.body.style.overflow = '';
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-drawer-open]')) {
            openDrawer();
            return;
        }

        if (event.target.closest('[data-drawer-close]') || event.target.closest('[data-drawer-mask]')) {
            closeDrawer();
            return;
        }

        // 抽屉里点了链接（站内导航 / 锚点）就先收起抽屉，再继续走 PJAX 或跳转
        var drawerEl = document.querySelector('[data-drawer]');

        if (drawerEl && drawerEl.classList.contains('open')) {
            var drawerLink = event.target.closest('a[href]');

            if (drawerLink && drawerEl.contains(drawerLink) && drawerLink.target !== '_blank') {
                closeDrawer();
            }
        }

        var copy = event.target.closest('[data-copy-link]');
        if (copy) {
            event.preventDefault();
            copyText(copy.getAttribute('href') || window.location.href, copy);
            return;
        }

        // 评论回复
        var reply = event.target.closest('[data-reply]');
        var replyParent = document.querySelector('[data-reply-parent]');
        var replyHint = document.querySelector('[data-reply-hint]');
        var replyName = document.querySelector('[data-reply-name]');
        var form = document.querySelector('.comment-form');

        if (reply && replyParent) {
            replyParent.value = reply.getAttribute('data-parent') || '0';
            if (replyName) {
                replyName.textContent = reply.getAttribute('data-name') || '';
            }
            if (replyHint) {
                replyHint.hidden = false;
            }
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                var textarea = form.querySelector('textarea');
                if (textarea) {
                    textarea.focus();
                }
            }
            return;
        }

        var cancel = event.target.closest('[data-reply-cancel]');
        if (cancel && replyParent) {
            replyParent.value = '0';
            if (replyHint) {
                replyHint.hidden = true;
            }
        }

        // 笔记编辑器工具栏
        var tool = event.target.closest('[data-md]');
        if (tool) {
            var form = tool.closest('form');
            var input = form ? form.querySelector('[data-editor-input]') : null;
            var kind = tool.getAttribute('data-md') || '';

            if (input || kind === 'image') {
                event.preventDefault();

                if (kind === 'emoji') {
                    toggleEmoji(form);
                    return;
                }

                if (kind === 'image') {
                    var picker = form ? form.querySelector('[data-editor-image]') : null;

                    if (picker) {
                        picker.click();
                    }

                    return;
                }

                if (input) {
                    insertMarkdown(input, kind);
                }
            }
        }

        // 卡片「更多」菜单
        var menuToggle = event.target.closest('[data-menu-toggle]');

        if (menuToggle) {
            event.preventDefault();

            var menu = menuToggle.closest('[data-menu]');
            var pop = menu ? menu.querySelector('[data-menu-pop]') : null;

            if (!pop) {
                return;
            }

            var willOpen = pop.hidden;

            document.querySelectorAll('[data-menu-pop]').forEach(function (item) {
                item.hidden = true;
            });

            pop.hidden = !willOpen;
            return;
        }

        // 删除内容（文章 / 笔记）
        var deleteBtn = event.target.closest('[data-content-delete]');

        if (deleteBtn) {
            event.preventDefault();
            deleteContent(deleteBtn);
            return;
        }

        // 点赞
        var likeBtn = event.target.closest('[data-like]');
        if (likeBtn) {
            event.preventDefault();
            toggleLike(likeBtn);
            return;
        }

        // 回到顶部（整页滚动，与旧站一致）
        if (event.target.closest('[data-to-top]')) {
            event.preventDefault();
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }

        // 找回密码：发送邮箱验证码
        var sendBtn = event.target.closest('[data-send-code]');

        if (sendBtn) {
            event.preventDefault();
            sendResetCode(sendBtn);
            return;
        }

        // 收藏
        var favBtn = event.target.closest('[data-favorite]');
        if (favBtn) {
            event.preventDefault();
            toggleFavorite(favBtn);
            return;
        }

        // 表情分组切换
        var groupTab = event.target.closest('[data-emoji-group]');
        if (groupTab) {
            event.preventDefault();

            var groupPop = groupTab.closest('[data-emoji-pop]');

            if (groupPop) {
                groupPop.querySelectorAll('.emoji-tab').forEach(function (tab) {
                    tab.classList.toggle('is-active', tab === groupTab);
                });

                renderEmoji(groupTab.getAttribute('data-emoji-group') || 'smile', groupPop);
            }

            return;
        }

        // 登录弹窗
        var authOpen = event.target.closest('[data-auth-open]');
        if (authOpen) {
            event.preventDefault();
            openAuth(authOpen.getAttribute('data-auth-open') || 'login');
            return;
        }

        if (event.target.closest('[data-auth-close]')) {
            closeAuth();
            return;
        }

        var authTab = event.target.closest('[data-auth-tab]');
        if (authTab) {
            event.preventDefault();
            switchAuthTab(authTab.getAttribute('data-auth-tab') || 'login');
        }
    });

    var REMEMBER_KEY = 'nb_login_account';

    function authNextValue() {
        var params = new URLSearchParams(location.search);
        var next = params.get('next');

        if (next && next.charAt(0) === '/' && next.charAt(1) !== '/') {
            return next;
        }

        return location.pathname + location.search;
    }

    function openAuth(mode) {
        var modal = document.getElementById('auth-modal');

        if (!modal) {
            location.href = '/';
            return;
        }

        // 登录成功后回到当前页
        modal.querySelectorAll('input[name="next"]').forEach(function (input) {
            input.value = authNextValue();
        });

        // 记住登录信息回填
        var account = modal.querySelector('#auth-login-form input[name="account"]');
        var remember = modal.querySelector('#auth-login-form input[name="remember"]');

        if (account) {
            try {
                var saved = localStorage.getItem(REMEMBER_KEY);

                if (saved && account.value === '') {
                    account.value = saved;

                    if (remember) {
                        remember.checked = true;
                    }
                }
            } catch (error) {
                // 忽略
            }
        }

        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        switchAuthTab(mode);

        var input = modal.querySelector('[data-auth-panel="' + mode + '"] input[name="account"], [data-auth-panel="' + mode + '"] input[name="username"]');

        if (input) {
            setTimeout(function () { input.focus(); }, 60);
        }
    }

    function closeAuth() {
        var modal = document.getElementById('auth-modal');

        if (modal) {
            modal.hidden = true;
            document.body.style.overflow = '';
        }
    }

    function switchAuthTab(mode) {
        var modal = document.getElementById('auth-modal');

        if (!modal) {
            return;
        }

        modal.querySelectorAll('[data-auth-tab]').forEach(function (tab) {
            tab.classList.toggle('active', tab.getAttribute('data-auth-tab') === mode);
        });

        modal.querySelectorAll('[data-auth-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-auth-panel') !== mode;
        });
    }

    // 弹窗内表单 AJAX 提交
    document.addEventListener('submit', function (event) {
        var form = event.target.closest('#auth-modal form[data-auth-panel]');

        if (!form) {
            return;
        }

        event.preventDefault();

        var button = form.querySelector('button[type="submit"]');
        var errorBox = form.querySelector('[data-auth-error]');

        if (errorBox) {
            errorBox.hidden = true;
        }

        // 注册 / 重置密码：先校验两次密码一致
        if (form.id === 'auth-register-form' || form.id === 'auth-reset-form') {
            var pass = form.querySelector('input[name="password"]');
            var confirmPass = form.querySelector('input[name="password_confirm"]');

            if (pass && confirmPass && pass.value !== '' && pass.value !== confirmPass.value) {
                if (errorBox) {
                    errorBox.textContent = '两次输入的密码不一致';
                    errorBox.hidden = false;
                }

                return;
            }
        }

        if (button) {
            button.disabled = true;
        }

        fetch(form.getAttribute('action'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.code === 0) {
                    // 重置密码成功：回到登录面板并带出邮箱
                    if (form.id === 'auth-reset-form') {
                        var resetEmail = form.querySelector('input[name="email"]');
                        var loginAccount = document.querySelector('#auth-login-form input[name="account"]');
                        var loginBox = document.querySelector('#auth-login-form [data-auth-error]');

                        if (resetEmail && loginAccount && resetEmail.value !== '') {
                            loginAccount.value = resetEmail.value.trim();
                        }

                        form.querySelectorAll('input[name="code"], input[name="password"], input[name="password_confirm"]').forEach(function (input) {
                            input.value = '';
                        });

                        switchAuthTab('login');
                        showAuthError(loginBox, data.msg || '密码已重置，请使用新密码登录', true);
                        return;
                    }

                    // 勾选「记住登录信息」时记住账号
                    try {
                        var rememberInput = form.querySelector('input[name="remember"]');
                        var accountInput = form.querySelector('input[name="account"]');

                        if (form.id === 'auth-login-form' && rememberInput && rememberInput.checked && accountInput) {
                            localStorage.setItem(REMEMBER_KEY, accountInput.value.trim());
                        }
                    } catch (error) {
                        // 忽略
                    }

                    closeAuth();

                    var next = data.next || location.href;

                    // 用 PJAX 换内容，不整页刷新——正在播放的音乐不会中断
                    if (typeof window.nbPjaxLoad === 'function' && document.getElementById('pjax-container')) {
                        var target = new URL(next, location.href);
                        var same = target.pathname === location.pathname && target.search === location.search;

                        window.nbPjaxLoad(target.href, !same);

                        return;
                    }

                    location.href = next;
                    return;
                }

                if (errorBox) {
                    errorBox.textContent = (data && data.msg) || '操作失败';
                    errorBox.hidden = false;
                }
            })
            .catch(function () {
                if (errorBox) {
                    errorBox.textContent = '网络错误，请稍后再试';
                    errorBox.hidden = false;
                }
            })
            .finally(function () {
                if (button) {
                    button.disabled = false;
                }
            });
    });

    // 表情面板与图片插入
    document.addEventListener('click', function (event) {
        var emoji = event.target.closest('[data-emoji]');

        if (emoji) {
            event.preventDefault();

            var form = emoji.closest('form');
            var input = form ? form.querySelector('[data-editor-input]') : null;

            if (input) {
                insertText(input, emoji.getAttribute('data-emoji') || '');
            }

            return;
        }

        if (!event.target.closest('[data-emoji-pop]') && !event.target.closest('[data-md="emoji"]')) {
            document.querySelectorAll('[data-emoji-pop]').forEach(function (pop) {
                pop.hidden = true;
            });
        }
    });

    document.addEventListener('change', function (event) {
        var picker = event.target.closest('[data-editor-image]');

        if (!picker || !picker.files || !picker.files.length) {
            return;
        }

        var form = picker.closest('form');
        var input = form ? form.querySelector('[data-editor-input]') : null;
        var status = form ? form.querySelector('[data-editor-status]') : null;
        var meta = document.querySelector('meta[name="csrf-token"]');
        var data = new FormData();

        data.append('image', picker.files[0]);

        if (status) {
            status.textContent = '上传中…';
        }

        fetch(nbUrl('upload/image'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': meta ? (meta.getAttribute('content') || '') : '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: data
        })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (result && result.code === 0) {
                    if (input) {
                        insertText(input, '![](' + result.url + ')');
                    }

                    if (status) {
                        status.textContent = '已插入图片';
                    }
                } else if (status) {
                    status.textContent = (result && result.msg) || '上传失败';
                }
            })
            .catch(function () {
                if (status) {
                    status.textContent = '上传失败';
                }
            })
            .finally(function () {
                picker.value = '';
            });
    });

    var EMOJI_GROUPS = {
        smile: [
            '😀', '😃', '😄', '😁', '😆', '😅', '😂', '🤣', '😊', '😇',
            '🙂', '😉', '😍', '🥰', '😘', '😗', '😙', '😋', '😛', '😜',
            '🤪', '😝', '🤑', '🤗', '🤭', '🤫', '🤔', '🤨', '😐', '😑',
            '😶', '😏', '😒', '🙄', '😬', '😮', '😯', '😲', '😳', '🥺',
            '😢', '😭', '😤', '😠', '😡', '🤯', '🥵', '🥶', '😱', '😨'
        ],
        gesture: [
            '👍', '👎', '👌', '✌️', '🤞', '🤟', '🤘', '🤙', '👈', '👉',
            '👆', '👇', '☝️', '✋', '🤚', '🖐️', '🖖', '👋', '🤝', '🙏',
            '💪', '👏', '🙌', '👐', '🤲', '🤜', '🤛', '✊', '👊', '🫶'
        ],
        object: [
            '☕', '🍵', '🍺', '🍰', '🎂', '🍎', '📝', '✏️', '📌', '📎',
            '📷', '📸', '🎧', '🎵', '🎬', '💻', '⌨️', '🖥️', '📱', '🖱️',
            '💾', '📀', '🔌', '🔋', '💡', '🔑', '🔒', '📚', '📖', '📦',
            '🎁', '🚀', '✈️', '🚗', '⏰', '⌛', '🌂', '🧭', '🗂️', '📊'
        ],
        symbol: [
            '❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '💔', '💕',
            '💞', '💓', '💗', '💖', '💘', '💝', '⭐', '🌟', '✨', '⚡',
            '🔥', '💥', '💫', '🌈', '☀️', '🌙', '⛅', '❄️', '💧', '🎉',
            '🎊', '🎈', '🏆', '🥇', '✅', '❌', '❓', '❗', '💯', '🔔'
        ],
        kaomoji: [
            '(๑•̀ㅂ•́)و✧', '(╯°□°)╯︵ ┻━┻', '┬─┬ノ( º _ ºノ)', 'ಠ_ಠ', '(￣▽￣)',
            '(・ω・)', '(๑´ω`๑)', '(｡•́︿•̀｡)', '(づ｡◕‿‿◕｡)づ', '¯\\_(ツ)_/¯',
            '(☞ﾟ∀ﾟ)☞', '(ノ°∀°)ノ⌒·*·.·*·', '(＾▽＾)', '(￣ε￣)', '(>_<)',
            '(T_T)', '(๑•́ ₃ •̀๑)', '┐(￣ヘ￣)┌', '( •̀ ω •́ )✧', '(*/ω＼*)'
        ]
    };

    function renderEmoji(group, pop) {
        var grid = pop ? pop.querySelector('[data-emoji-grid]') : null;

        if (!grid) {
            return;
        }

        var list = EMOJI_GROUPS[group] || EMOJI_GROUPS.smile;

        grid.className = 'emoji-grid' + (group === 'kaomoji' ? ' emoji-grid--text' : '');
        grid.innerHTML = '';

        list.forEach(function (item) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'emoji-item';
            button.setAttribute('data-emoji', item);
            button.textContent = item;
            grid.appendChild(button);
        });
    }

    function toggleEmoji(form) {
        if (!form) {
            return;
        }

        var pop = form.querySelector('[data-emoji-pop]');

        if (!pop) {
            return;
        }

        if (pop.hidden) {
            var active = pop.querySelector('.emoji-tab.is-active');
            renderEmoji(active ? active.getAttribute('data-emoji-group') : 'smile', pop);
        }

        pop.hidden = !pop.hidden;
    }

    function showAuthError(box, text, ok) {
        if (!box) {
            return;
        }

        box.textContent = text;
        box.hidden = false;
        box.style.color = ok ? '#16a34a' : '#dc2626';
        box.style.background = ok ? 'rgba(22, 163, 74, .1)' : 'rgba(220, 38, 38, .1)';
    }

    function sendResetCode(button) {
        var form = button.closest('form');
        var emailInput = form ? form.querySelector('input[name="email"]') : null;
        var box = form ? form.querySelector('[data-auth-error]') : null;
        var meta = document.querySelector('meta[name="csrf-token"]');
        var email = emailInput ? emailInput.value.trim() : '';

        if (email === '' || email.indexOf('@') === -1) {
            showAuthError(box, '请先填写注册时使用的邮箱', false);

            if (emailInput) {
                emailInput.focus();
            }

            return;
        }

        var origin = button.textContent;

        button.disabled = true;
        button.textContent = '发送中…';

        var body = new URLSearchParams();
        body.append('email', email);

        var sendUrl = button.getAttribute('data-send-url') || '/password/send';

        fetch(sendUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': meta ? (meta.getAttribute('content') || '') : '',
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                showAuthError(box, (data && data.msg) || '发送失败', !!(data && data.code === 0));

                if (!data || data.code !== 0) {
                    button.disabled = false;
                    button.textContent = origin;
                    return;
                }

                var left = 60;
                button.textContent = left + 's 后重发';

                var timer = setInterval(function () {
                    left -= 1;

                    if (left <= 0) {
                        clearInterval(timer);
                        button.disabled = false;
                        button.textContent = origin;
                    } else {
                        button.textContent = left + 's 后重发';
                    }
                }, 1000);
            })
            .catch(function () {
                showAuthError(box, '网络错误，请稍后再试', false);
                button.disabled = false;
                button.textContent = origin;
            });
    }

    function toggleFavorite(button) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var id = button.getAttribute('data-favorite');

        if (!id || button.disabled) {
            return;
        }

        button.disabled = true;

        fetch(nbUrl('favorite/' + id), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': meta ? (meta.getAttribute('content') || '') : '',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || data.code !== 0) {
                    if (data && data.need_login) {
                        openAuth('login');
                    }

                    return;
                }

                button.classList.toggle('is-active', !!data.favorited);

                var favLabel = button.querySelector('[data-fav-label]');
                if (favLabel) {
                    favLabel.textContent = data.favorited ? '已收藏' : '收藏';
                }
            })
            .catch(function () {
                // 忽略
            })
            .finally(function () {
                button.disabled = false;
            });
    }

    function insertText(input, text) {
        if (!text) {
            return;
        }

        var start = typeof input.selectionStart === 'number' ? input.selectionStart : input.value.length;
        var end = typeof input.selectionEnd === 'number' ? input.selectionEnd : start;

        input.value = input.value.slice(0, start) + text + input.value.slice(end);
        input.focus();

        var pos = start + text.length;
        input.setSelectionRange(pos, pos);
    }

    function insertMarkdown(input, type) {
        var start = input.selectionStart || 0;
        var end = input.selectionEnd || 0;
        var value = input.value;
        var selected = value.slice(start, end);

        function wrap(before, after, placeholder) {
            var text = selected || placeholder;
            input.value = value.slice(0, start) + before + text + after + value.slice(end);
            var pos = start + before.length + text.length + after.length;
            input.focus();
            input.setSelectionRange(pos, pos);
        }

        if (type === 'bold') {
            wrap('**', '**', '粗体');
        } else if (type === 'italic') {
            wrap('*', '*', '斜体');
        } else if (type === 'code') {
            wrap('`', '`', '代码');
        } else if (type === 'link') {
            wrap('[', '](https://)', '链接文字');
        } else if (type === 'list') {
            input.value = value + (value !== '' && value.slice(-1) !== '\n' ? '\n' : '') + '- ';
            input.focus();
        } else if (type === 'topic') {
            // 插入 #话题：后面没有空格时补一个，方便继续输入
            var needsSpace = value !== '' && !/\s$/.test(value.slice(0, start));
            var insert = (needsSpace ? ' ' : '') + '#';

            input.value = value.slice(0, start) + insert + value.slice(end);
            input.focus();
            input.setSelectionRange(start + insert.length, start + insert.length);
        }
    }

    // ---------------------------------------------------------------- 拖动排序（分类导航 / 页面导航 / 右栏）
    var dragItem = null;
    var dragList = null;

    document.addEventListener('dragstart', function (event) {
        var item = event.target.closest('[data-sort-id], [data-rail]');

        if (!item) {
            return;
        }

        var list = item.closest('[data-sort-list]');

        if (!list) {
            return;
        }

        dragItem = item;
        dragList = list;
        item.classList.add('is-dragging');

        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';

            try {
                event.dataTransfer.setData('text/plain', '');
            } catch (error) {
                // 忽略
            }
        }
    });

    document.addEventListener('dragover', function (event) {
        if (!dragItem || !dragList) {
            return;
        }

        var over = event.target.closest('[data-sort-id], [data-rail]');

        if (!over || over === dragItem || !dragList.contains(over)) {
            return;
        }

        event.preventDefault();

        var rect = over.getBoundingClientRect();

        // 用过中线判断，并避免"插入后立刻又插回去"的抖动（错位感就来自这里）
        var next = (event.clientY - rect.top) > rect.height / 2
            ? over.nextElementSibling
            : over;

        if (next !== dragItem) {
            dragList.insertBefore(dragItem, next);
        }
    });

    document.addEventListener('drop', function (event) {
        if (dragItem) {
            event.preventDefault();
        }
    });

    document.addEventListener('dragend', function () {
        if (!dragItem || !dragList) {
            return;
        }

        dragItem.classList.remove('is-dragging');

        var type = dragList.getAttribute('data-sort-list');
        var request = null;

        if (type === 'category' || type === 'page') {
            var ids = Array.prototype.map.call(
                dragList.querySelectorAll('[data-sort-id]'),
                function (element) { return element.getAttribute('data-sort-id'); }
            );

            request = {
                url: nbUrl(type === 'page' ? 'admin/pages/sort' : 'admin/categories/sort'),
                body: { ids: ids.join(',') }
            };
        } else {
            var keys = Array.prototype.map.call(
                dragList.querySelectorAll('[data-rail]'),
                function (element) { return element.getAttribute('data-rail'); }
            );

            request = { url: nbUrl('admin/theme/right-order'), body: { order: keys.join(',') } };
        }

        dragItem = null;
        dragList = null;

        if (request) {
            postSort(request.url, request.body);
        }
    });

    function postSort(url, body) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var headers = { 'X-Requested-With': 'XMLHttpRequest' };

        if (meta) {
            headers['X-CSRF-Token'] = meta.getAttribute('content') || '';
        }

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: headers,
            body: new URLSearchParams(body)
        }).catch(function () {
            // 忽略
        });
    }

    // 点空白处 / 按 Esc 关闭卡片菜单
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-menu]')) {
            return;
        }

        document.querySelectorAll('[data-menu-pop]').forEach(function (pop) {
            pop.hidden = true;
        });
    });

    function deleteContent(button) {
        var id = button.getAttribute('data-content-delete');
        var meta = document.querySelector('meta[name="csrf-token"]');

        if (!id) {
            return;
        }

        window.uiConfirm('删除后可在后台回收站找回，确定删除吗？', {
            title: '删除确认',
            danger: true,
            okText: '确定删除'
        }).then(function (ok) {
            if (!ok) {
                return;
            }

            button.disabled = true;

            fetch(nbUrl('content/' + id + '/delete'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': meta ? (meta.getAttribute('content') || '') : '',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (!data || data.code !== 0) {
                        button.disabled = false;
                        window.uiAlert((data && data.msg) || '删除失败');
                        return;
                    }

                    // 详情页删除后回首页，列表页直接移除卡片
                    if (/^\/(post|note)\//.test(location.pathname)) {
                        location.href = '/';
                        return;
                    }

                    var card = button.closest('.note-card');

                    if (card) {
                        card.remove();
                    }
                })
                .catch(function () {
                    button.disabled = false;
                    window.uiAlert('网络错误，请稍后再试');
                });
        });
    }

    function toggleLike(button) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var id = button.getAttribute('data-like');

        if (!meta || !id || button.disabled) {
            return;
        }

        button.disabled = true;

        fetch(nbUrl('like/' + id), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': meta.getAttribute('content') || '',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (!data || data.code !== 0) {
                    return;
                }

                button.classList.toggle('is-active', !!data.liked);

                var counter = button.querySelector('[data-like-count]');
                if (counter) {
                    counter.textContent = data.likes;
                }

                var label = button.querySelector('[data-label]');
                if (label) {
                    label.textContent = data.liked ? '已赞' : '点赞';
                }
            })
            .catch(function () {
                // 忽略网络错误
            })
            .finally(function () {
                button.disabled = false;
            });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDrawer();
        }
    });

    function copyText(text, element) {
        if (!text) {
            return;
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                var original = element.textContent;
                element.textContent = '已复制';
                setTimeout(function () {
                    element.textContent = original;
                }, 1400);
            });
        }
    }

    // 目录滚动高亮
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

    // 从 /login、/register 跳转过来时自动打开弹窗，并清掉地址栏参数
    (function () {
        var auth = new URLSearchParams(location.search).get('auth');

        if (!auth) {
            return;
        }

        var runner = function () {
            var mode = (auth === 'register' || auth === 'reset') ? auth : 'login';

            openAuth(mode);

            if (window.history && window.history.replaceState) {
                try {
                    var clean = new URL(location.href);
                    clean.searchParams.delete('auth');
                    history.replaceState({}, '', clean.toString());
                } catch (error) {
                    // 忽略
                }
            }
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', runner);
        } else {
            runner();
        }
    })();

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeAuth();
        }
    });

    // ---------------------------------------------------------------- 站内对话框（不用浏览器原生弹窗）
    (function () {
        function openDialog(options) {
            return new Promise(function (resolvePromise) {
                var opts = options || {};
                var mask = document.createElement('div');

                mask.className = 'nb-dialog';
                mask.innerHTML = '<div class="nb-dialog__mask"></div><div class="nb-dialog__body" role="dialog" aria-modal="true">'
                    + '<h3 class="nb-dialog__title"></h3>'
                    + '<p class="nb-dialog__text"></p>'
                    + '<div class="nb-dialog__foot">'
                    + '<button type="button" class="btn btn-sm" data-dialog-cancel></button>'
                    + '<button type="button" class="btn btn-sm btn-primary" data-dialog-ok></button>'
                    + '</div></div>';

                var okBtn = mask.querySelector('[data-dialog-ok]');
                var cancelBtn = mask.querySelector('[data-dialog-cancel]');

                mask.querySelector('.nb-dialog__title').textContent = opts.title || (opts.cancelText ? '确认操作' : '提示');
                mask.querySelector('.nb-dialog__text').textContent = opts.message || '';
                okBtn.textContent = opts.okText || '确定';
                cancelBtn.textContent = opts.cancelText || '取消';
                cancelBtn.style.display = opts.cancelText ? '' : 'none';

                if (opts.danger) {
                    okBtn.style.background = '#e5484d';
                    okBtn.style.borderColor = '#e5484d';
                }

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

        // data-confirm 表单二次确认
        document.addEventListener('submit', function (event) {
            var form = event.target.closest('form[data-confirm]');

            if (!form || form.dataset.confirmed === '1') {
                return;
            }

            event.preventDefault();

            var submitter = event.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
            var danger = form.hasAttribute('data-danger')
                || (submitter && /(is-danger|btn-danger)/.test(submitter.className || ''));

            window.uiConfirm(form.getAttribute('data-confirm'), {
                title: danger ? '删除确认' : '确认操作',
                danger: danger,
                okText: danger ? '确定删除' : '确定'
            }).then(function (ok) {
                if (ok) {
                    form.dataset.confirmed = '1';
                    form.submit();
                }
            });
        });
    })();

    // ---------------------------------------------------------------- 页内锚点（目录、脚注等）
    (function () {
        var headerHeight = function () {
            var value = getComputedStyle(document.documentElement).getPropertyValue('--header-h').trim();
            var num = parseInt(value, 10);

            return isNaN(num) ? 64 : num;
        };

        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            var link = event.target.closest('a[href^="#"]');

            if (!link) {
                return;
            }

            var raw = link.getAttribute('href');

            if (!raw || raw === '#') {
                return;
            }

            var id = raw.slice(1);
            var target = null;

            try {
                target = document.getElementById(id) || document.getElementById(decodeURIComponent(id));
            } catch (error) {
                target = document.getElementById(id);
            }

            if (!target) {
                return;
            }

            event.preventDefault();

            // 预留出吸顶导航与顶部遮罩的高度，避免标题被挡住
            var offset = headerHeight() + 16;
            var top = target.getBoundingClientRect().top + window.pageYOffset - offset;

            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });

            if (window.history && history.replaceState) {
                try {
                    history.replaceState(null, '', '#' + id);
                } catch (error) {
                    // 忽略
                }
            }
        });
    })();

    // 滚动后显示中间栏顶部遮罩的圆角补角（未滚动时不显示，避免多余弧线）
    (function () {
        var sync = function () {
            document.body.classList.toggle('is-scrolled', window.scrollY > 8);
        };

        window.addEventListener('scroll', sync, { passive: true });
        sync();
    })();

    // ---------------------------------------------------------------- 移动端搜索（点击图标先展开，再点提交）
    (function () {
        document.addEventListener('click', function (event) {
            var btn = event.target.closest('.search__btn');

            if (!btn) {
                return;
            }

            var form = btn.closest('form.search');

            if (!form) {
                return;
            }

            var input = form.querySelector('input[name="q"]');
            var mobile = window.matchMedia('(max-width: 860px)').matches;

            if (mobile && !form.classList.contains('is-open')) {
                event.preventDefault();
                form.classList.add('is-open');

                if (input) {
                    input.focus();
                }

                return;
            }
        });

        // 点别处 / 按 Esc 收起
        document.addEventListener('click', function (event) {
            if (event.target.closest('.search')) {
                return;
            }

            document.querySelectorAll('.search.is-open').forEach(function (form) {
                form.classList.remove('is-open');
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') {
                return;
            }

            document.querySelectorAll('.search.is-open').forEach(function (form) {
                form.classList.remove('is-open');
            });
        });
    })();

    // ---------------------------------------------------------------- 无刷新导航（PJAX）
    if (window.NB_PJAX !== false && window.fetch && window.history && window.history.pushState) {
        initPjax();
    }

    function initPjax() {
        var container = document.getElementById('pjax-container');

        if (!container) {
            return;
        }

        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            var link = event.target.closest('a');

            if (!link || link.target === '_blank' || link.hasAttribute('download') || link.dataset.noPjax !== undefined) {
                return;
            }

            var href = link.getAttribute('href');

            if (!href || href.charAt(0) === '#') {
                return;
            }

            var url = link.href;

            if (url.indexOf(location.origin) !== 0) {
                return;
            }

            // 同一页面的锚点跳转交给浏览器
            var here = location.href.split('#')[0];
            if (url.split('#')[0] === here) {
                return;
            }

            event.preventDefault();
            loadPage(url, true);
        });

        window.addEventListener('popstate', function () {
            loadPage(location.href, false);
        });
    }

    var pjaxLoading = false;

    /** 同步 #pjax-container 之外的登录态区块（顶部头像、抽屉按钮） */
    function syncHeaderSlots(doc) {
        ['header-user-slot', 'drawer-user-slot'].forEach(function (id) {
            var from = doc.getElementById(id);
            var to = document.getElementById(id);

            if (from && to) {
                to.innerHTML = from.innerHTML;
            }
        });
    }

    // 供登录等流程调用：换页但不整页刷新
    window.nbPjaxLoad = function (url, push) {
        loadPage(url, push !== false);
    };

    function loadPage(url, push) {
        if (pjaxLoading) {
            return;
        }

        pjaxLoading = true;
        document.documentElement.classList.add('is-pjax-loading');

        fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'pjax' } })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('http ' + response.status);
                }

                return response.text();
            })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var next = doc.getElementById('pjax-container');
                var current = document.getElementById('pjax-container');

                if (!next || !current) {
                    location.href = url;
                    return;
                }

                current.innerHTML = next.innerHTML;
                document.title = doc.title;

                // 顶部头像 / 抽屉里的登录态在容器之外，单独同步
                syncHeaderSlots(doc);

                if (push) {
                    history.pushState({ pjax: 1 }, '', url);
                }

                window.scrollTo(0, 0);

                // 通知其它模块（提示条、第三方脚本）页面已换好
                document.dispatchEvent(new CustomEvent('pjax:complete', { detail: { url: url } }));
            })
            .catch(function () {
                location.href = url;
            })
            .finally(function () {
                pjaxLoading = false;
                document.documentElement.classList.remove('is-pjax-loading');
            });
    }
})();

// ---------------------------------------------------------------- 顶部提示条：2 秒后淡出（兼容 PJAX）
(function () {
    function dismiss() {
        document.querySelectorAll('.alert').forEach(function (el) {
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
            }, 2000);
        });
    }

    dismiss();
    document.addEventListener('pjax:complete', dismiss);
})();

// ---------------------------------------------------------------- 评论：AJAX 提交，只换评论区，不打断音乐
(function () {
    if (window.__nbCommentBound) { return; }
    window.__nbCommentBound = true;

    function tip(form, text, ok) {
        if (!form) { return; }

        var el = form.querySelector('[data-comment-msg]');

        if (!el) {
            el = document.createElement('p');
            el.className = 'small';
            el.setAttribute('data-comment-msg', '1');
            el.style.margin = '8px 0 0';
            form.appendChild(el);
        }

        el.textContent = text;
        el.style.color = ok ? '#15803d' : '#d64545';
    }

    // 评论区整块重新拉取并替换（服务端渲染，结构最准）
    function refreshComments(done) {
        fetch(location.href, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'pjax' }
        })
            .then(function (res) { return res.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var fresh = doc.getElementById('comments');
                var current = document.getElementById('comments');

                if (fresh && current) {
                    current.innerHTML = fresh.innerHTML;
                }

                if (typeof done === 'function') { done(); }
            })
            .catch(function () {
                if (typeof done === 'function') { done(); }
            });
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!form || form.id !== 'comment-form') {
            return;
        }

        event.preventDefault();

        var button = form.querySelector('button[type="submit"]');
        var area = form.querySelector('textarea[name="content"]');

        if (button) { button.disabled = true; }

        fetch(form.getAttribute('action') || '/comment', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data && data.code === 0) {
                    if (area) { area.value = ''; }

                    // 清掉「正在回复 X」
                    var parent = document.querySelector('[data-reply-parent]');
                    var hint = document.querySelector('[data-reply-hint]');

                    if (parent) { parent.value = '0'; }
                    if (hint) { hint.hidden = true; }

                    refreshComments(function () {
                        tip(
                            document.getElementById('comment-form'),
                            data.audit ? '评论已提交，审核通过后显示' : '评论成功',
                            true
                        );
                    });

                    return;
                }

                tip(form, (data && data.msg) || '评论提交失败', false);

                if (data && data.need_login) {
                    var open = document.querySelector('[data-auth-open="login"]');

                    if (open) { open.click(); }
                }
            })
            .catch(function () {
                tip(form, '网络异常，请稍后重试', false);
            })
            .finally(function () {
                if (button) { button.disabled = false; }
            });
    });
})();

// ---------------------------------------------------------------- 退出登录：AJAX + 局部刷新，不打断音乐
(function () {
    if (window.__nbLogoutBound) { return; }
    window.__nbLogoutBound = true;

    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[href*="/logout"]');

        if (!link || link.origin !== location.origin) {
            return;
        }

        event.preventDefault();

        fetch(link.href, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) {
                return res.json().catch(function () {
                    return { code: 0, msg: '已退出登录' };
                });
            })
            .then(function (data) {
                var next = (data && data.next) || '/';

                if (typeof window.nbPjaxLoad !== 'function') {
                    location.href = next;

                    return;
                }

                window.nbPjaxLoad(next, true);
            })
            .catch(function () {
                location.href = link.href;
            });
    });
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

    // 插到光标处（没有光标就追加到末尾）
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

    // Esc 关面板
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
