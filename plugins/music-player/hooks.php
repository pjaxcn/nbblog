<?php
/**
 * 插件：音乐播放器
 *
 * 支持网易云、QQ 音乐、酷狗，以及自定义直链。
 * 网易云走官方外链，其余走公共 meting 代理；任一地址失败会自动换备用地址。
 */

declare(strict_types=1);

use Nb\Core\Hook;
use Nb\Model\PluginModel;

$nbMusicPlugin = 'music-player';

/**
 * 解析后台填写的歌曲列表
 *
 * 每行：平台:ID | 歌名 | 歌手 | 封面地址
 * 平台可省略（默认网易云）：163 / qq / kugou / url
 * 自定义直链写法：url:https://example.com/a.mp3|歌名|歌手
 */
$nbMusicParse = static function (string $raw, string $proxy = 'https://store.pjax.cn/meting/'): array {
    $proxy = rtrim($proxy, '/');

    $aliases = [
        '163'     => 'netease',
        'netease' => 'netease',
        'wangyi'  => 'netease',
        'wy'      => 'netease',
        '网易云'   => 'netease',
        'qq'      => 'tencent',
        'tencent' => 'tencent',
        'qqmusic' => 'tencent',
        'qq音乐'   => 'tencent',
        'kugou'   => 'kugou',
        'kg'      => 'kugou',
        '酷狗'     => 'kugou',
        'url'     => 'url',
        'link'    => 'url',
        '直链'     => 'url',
    ];

    $labels = [
        'netease' => '网易云',
        'tencent' => 'QQ',
        'kugou'   => '酷狗',
        'url'     => '直链',
    ];

    $meting = static function (string $server, string $id) use ($proxy): string {
        return $proxy . '/?type=url&server=' . $server . '&id=' . rawurlencode($id);
    };

    $songs = [];

    foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $parts = array_map('trim', explode('|', $line));
        $first = (string) ($parts[0] ?? '');

        $platform = 'netease';
        $id       = $first;

        // 平台前缀：qq:003xxx / kugou:2kLmZ / url:https://…
        if (str_contains($first, ':')) {
            [$prefix, $rest] = explode(':', $first, 2);
            $key = strtolower(trim($prefix));

            if (isset($aliases[$key])) {
                $platform = $aliases[$key];
                $id       = trim($rest);
            }
        }

        if ($id === '') {
            continue;
        }

        $url = '';
        $alt = '';

        switch ($platform) {
            case 'url':
                $url = $id;

                if (!preg_match('#^https?://#i', $url)) {
                    continue 2;
                }
                break;

            case 'tencent':
                $url = $meting('tencent', $id);
                break;

            case 'kugou':
                $url = $meting('kugou', $id);
                break;

            default:
                // 网易云：官方外链优先，失败时用 meting 兜底
                $numeric = (string) preg_replace('/\D/', '', $id);

                if ($numeric !== '') {
                    $url = 'https://music.163.com/song/media/outer/url?id=' . $numeric . '.mp3';
                    $alt = $meting('netease', $numeric);
                } else {
                    $url = $meting('netease', $id);
                }
                break;
        }

        $songs[] = [
            'id'       => $id,
            'platform' => $platform,
            'label'    => $labels[$platform] ?? '',
            'title'    => (string) ($parts[1] ?? '') !== '' ? (string) $parts[1] : ($labels[$platform] ?? '音乐') . ' ' . $id,
            'artist'   => (string) ($parts[2] ?? '') !== '' ? (string) $parts[2] : ($labels[$platform] ?? '音乐'),
            'cover'    => (string) ($parts[3] ?? ''),
            'url'      => $url,
            'alt'      => $alt,
        ];
    }

    return $songs;
};

Hook::add('theme.footer', static function () use ($nbMusicPlugin, $nbMusicParse): void {
    $raw = (string) PluginModel::option($nbMusicPlugin, 'songs', '');

    if (trim($raw) === '') {
        return;
    }

    $proxy = (string) PluginModel::option($nbMusicPlugin, 'proxy', 'https://store.pjax.cn/meting/');
    $proxy = trim($proxy) !== '' ? trim($proxy) : 'https://store.pjax.cn/meting/';

    $songs = $nbMusicParse($raw, $proxy);

    if ($songs === []) {
        return;
    }

    $autoplay   = (string) PluginModel::option($nbMusicPlugin, 'autoplay', '0') === '1';
    $loop       = (string) PluginModel::option($nbMusicPlugin, 'loop', '1') === '1';
    $showMobile = (string) PluginModel::option($nbMusicPlugin, 'show_on_mobile', '1') === '1';
    $volume     = (int) PluginModel::option($nbMusicPlugin, 'volume', '70');
    $volume     = max(0, min(100, $volume));

    $json = json_encode($songs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
    ?>
<style>
.nbmp{position:fixed;left:22px;bottom:22px;z-index:58;font-family:inherit}
.nbmp-fab{width:48px;height:48px;border:0;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;color:#fff;background:linear-gradient(135deg,var(--brand,var(--accent,#3366ff)),color-mix(in srgb,var(--brand,var(--accent,#3366ff)) 65%,#7b5cff));box-shadow:0 10px 26px -10px rgba(40,60,150,.7);transition:transform .18s ease}
.nbmp-fab:hover{transform:translateY(-2px)}
.nbmp-fab svg{width:22px;height:22px;animation:nbmp-spin 6s linear infinite;animation-play-state:paused}
.nbmp.is-playing .nbmp-fab svg{animation-play-state:running}
@keyframes nbmp-spin{to{transform:rotate(360deg)}}

.nbmp-panel{position:absolute;left:0;bottom:60px;width:320px;padding:14px;border-radius:16px;background:var(--surface,var(--card,#fff));border:1px solid var(--line,var(--border,#e8ebf2));box-shadow:0 22px 50px -20px rgba(20,30,60,.4)}
.nbmp-panel[hidden]{display:none}
.nbmp-head{display:flex;align-items:center;gap:10px}
.nbmp-cover{position:relative;width:52px;height:52px;flex:0 0 auto;border-radius:12px;overflow:hidden;background:linear-gradient(135deg,#dfe7ff,#c9d6ff);display:flex;align-items:center;justify-content:center}
.nbmp-cover img{width:100%;height:100%;object-fit:cover;display:none}
.nbmp-cover img.is-on{display:block}
.nbmp-cover__ph{font-size:20px;color:#5b6bff}
.nbmp-meta{min-width:0;flex:1}
.nbmp-title{font-size:13.5px;font-weight:600;color:var(--text,var(--text-1,#1a1f2b));white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.nbmp-artist{font-size:12px;color:var(--muted,var(--faint,#8a92a6));margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.nbmp-close{width:24px;height:24px;flex:0 0 auto;border:0;border-radius:50%;background:var(--surface-2,var(--bg,#f3f5fa));color:var(--muted,#8a92a6);font-size:15px;line-height:1;cursor:pointer}

.nbmp-progress{display:flex;align-items:center;gap:8px;margin:12px 0 6px}
.nbmp-progress span{font-size:11px;color:var(--faint,var(--muted,#8a92a6));min-width:32px;text-align:center;font-variant-numeric:tabular-nums}
.nbmp-seek{flex:1;height:4px;-webkit-appearance:none;appearance:none;border-radius:999px;background:var(--line,var(--border,#e3e8f2));outline:none;cursor:pointer}
.nbmp-seek::-webkit-slider-thumb{-webkit-appearance:none;width:12px;height:12px;border-radius:50%;background:var(--brand,var(--accent,#3366ff));border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.2)}
.nbmp-seek::-moz-range-thumb{width:12px;height:12px;border:2px solid #fff;border-radius:50%;background:var(--brand,var(--accent,#3366ff))}

.nbmp-controls{display:flex;align-items:center;justify-content:center;gap:8px;margin-top:6px}
.nbmp-controls button{border:0;background:transparent;color:var(--muted,#6d7688);cursor:pointer;width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:50%;font-size:13px;transition:background-color .15s,color .15s}
.nbmp-controls button:hover{background:var(--surface-2,var(--bg,#f1f4fa));color:var(--brand,var(--accent,#3366ff))}
.nbmp-play{width:44px!important;height:44px!important;border-radius:50%!important;background:var(--brand,var(--accent,#3366ff))!important;color:#fff!important}
.nbmp-play:hover{filter:brightness(1.06)}

.nbmp-list{margin:10px 0 0;padding:6px 0 0;list-style:none;max-height:168px;overflow-y:auto;border-top:1px solid var(--line,var(--border,#eef1f7))}
.nbmp-list[hidden]{display:none}
.nbmp-list li{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:8px;font-size:12.5px;color:var(--text-2,var(--text,#4a5366));cursor:pointer}
.nbmp-list li:hover{background:var(--surface-2,var(--bg,#f3f6fc))}
.nbmp-list li.is-active{color:var(--brand,var(--accent,#3366ff));font-weight:600}
.nbmp-list em{font-style:normal;color:var(--faint,#9aa2b4);font-size:11.5px;margin-left:auto;white-space:nowrap}
.nbmp-tag{font-style:normal;margin-left:6px;padding:0 6px;border-radius:999px;font-size:10.5px;line-height:1.7;white-space:nowrap;background:var(--surface-2,var(--bg,#f3f6fc));color:var(--faint,#9aa2b4)}
.nbmp-tag--netease{color:#c62f2f;background:rgba(198,47,47,.09)}
.nbmp-tag--tencent{color:#1677d2;background:rgba(22,119,210,.1)}
.nbmp-tag--kugou{color:#1e9ee0;background:rgba(30,158,224,.1)}
.nbmp-tag--url{color:#7a5af8;background:rgba(122,90,248,.1)}

.nbmp-tip{position:absolute;left:0;bottom:60px;padding:6px 10px;border-radius:8px;background:rgba(20,26,38,.85);color:#fff;font-size:12px;white-space:nowrap;display:none}
.nbmp-tip.is-on{display:block}

@media (max-width: 760px){
  .nbmp{left:14px;bottom:70px}
  .nbmp-panel{position:fixed;left:10px;right:10px;bottom:76px;width:auto}
}
<?php if (!$showMobile): ?>
@media (max-width: 760px){ .nbmp{display:none} }
<?php endif; ?>
</style>

<div class="nbmp" data-nbmp>
    <button class="nbmp-fab" type="button" data-nbmp-toggle aria-label="音乐播放器" title="音乐播放器">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
            <circle cx="12" cy="12" r="9"/>
            <circle cx="12" cy="12" r="2.4" fill="currentColor" stroke="none"/>
            <path d="M12 3v6.6"/>
        </svg>
    </button>

    <div class="nbmp-panel" data-nbmp-panel hidden>
        <div class="nbmp-head">
            <div class="nbmp-cover">
                <img data-nbmp-cover alt="">
                <span class="nbmp-cover__ph">♪</span>
            </div>

            <div class="nbmp-meta">
                <div class="nbmp-title" data-nbmp-title>还没开始播放</div>
                <div class="nbmp-artist" data-nbmp-artist>点下面的列表选一首</div>
            </div>

            <button class="nbmp-close" type="button" data-nbmp-close aria-label="收起">×</button>
        </div>

        <div class="nbmp-progress">
            <span data-nbmp-cur>0:00</span>
            <input class="nbmp-seek" type="range" min="0" max="1000" value="0" step="1" data-nbmp-seek aria-label="播放进度">
            <span data-nbmp-dur>0:00</span>
        </div>

        <div class="nbmp-controls">
            <button type="button" data-nbmp-prev title="上一首">⏮</button>
            <button class="nbmp-play" type="button" data-nbmp-play title="播放 / 暂停">▶</button>
            <button type="button" data-nbmp-next title="下一首">⏭</button>
            <button type="button" data-nbmp-list-toggle title="播放列表">☰</button>
        </div>

        <ul class="nbmp-list" data-nbmp-list hidden></ul>
    </div>

    <audio data-nbmp-audio preload="none"></audio>
</div>

<script>
(function () {
    'use strict';

    var box = document.querySelector('[data-nbmp]');

    if (!box || box.dataset.ready === '1') {
        return;
    }

    box.dataset.ready = '1';

    var songs = <?= $json ?>;
    var loop = <?= $loop ? 'true' : 'false' ?>;
    var autoPlay = <?= $autoplay ? 'true' : 'false' ?>;
    var volume = <?= $volume ?>;

    var audio = box.querySelector('[data-nbmp-audio]');
    var fab = box.querySelector('[data-nbmp-toggle]');
    var panel = box.querySelector('[data-nbmp-panel]');
    var cover = box.querySelector('[data-nbmp-cover]');
    var titleEl = box.querySelector('[data-nbmp-title]');
    var artistEl = box.querySelector('[data-nbmp-artist]');
    var curEl = box.querySelector('[data-nbmp-cur]');
    var durEl = box.querySelector('[data-nbmp-dur]');
    var seek = box.querySelector('[data-nbmp-seek]');
    var playBtn = box.querySelector('[data-nbmp-play]');
    var listEl = box.querySelector('[data-nbmp-list]');

    var index = -1;
    var seeking = false;

    try {
        var savedVolume = localStorage.getItem('nbmp-volume');

        if (savedVolume !== null) {
            volume = parseInt(savedVolume, 10) || volume;
        }
    } catch (error) {
        // 忽略
    }

    audio.volume = Math.max(0, Math.min(1, volume / 100));

    function fmt(seconds) {
        if (!isFinite(seconds) || seconds < 0) {
            return '0:00';
        }

        var m = Math.floor(seconds / 60);
        var s = Math.floor(seconds % 60);

        return m + ':' + (s < 10 ? '0' + s : s);
    }

    function renderList() {
        listEl.innerHTML = '';

        songs.forEach(function (song, i) {
            var li = document.createElement('li');
            li.dataset.index = String(i);

            if (i === index) {
                li.className = 'is-active';
            }

            var name = document.createElement('span');
            name.textContent = song.title;

            var artist = document.createElement('em');
            artist.textContent = song.artist;

            li.appendChild(name);
            li.appendChild(artist);

            if (song.label) {
                var tag = document.createElement('i');
                tag.className = 'nbmp-tag nbmp-tag--' + (song.platform || 'netease');
                tag.textContent = song.label;
                li.appendChild(tag);
            }

            listEl.appendChild(li);
        });
    }

    function load(i, play) {
        if (i < 0 || i >= songs.length) {
            return;
        }

        index = i;

        var song = songs[i];

        audio.src = song.url;
        titleEl.textContent = song.title;
        artistEl.textContent = song.artist;

        if (song.cover) {
            cover.src = song.cover;
            cover.classList.add('is-on');
            box.querySelector('.nbmp-cover__ph').style.display = 'none';
        } else {
            cover.classList.remove('is-on');
            cover.removeAttribute('src');
            box.querySelector('.nbmp-cover__ph').style.display = '';
        }

        curEl.textContent = '0:00';
        durEl.textContent = '0:00';
        seek.value = '0';

        renderList();

        if (play) {
            playAudio();
        }
    }

    function playAudio() {
        var result = audio.play();

        if (result && typeof result.catch === 'function') {
            result.catch(function () {
                // 浏览器拦截自动播放，等用户点击
                setPlaying(false);
            });
        }
    }

    function setPlaying(on) {
        box.classList.toggle('is-playing', on);
        playBtn.textContent = on ? '❚❚' : '▶';
    }

    function next(step) {
        if (songs.length === 0) {
            return;
        }

        var i = index + step;

        if (i >= songs.length) {
            if (!loop) {
                setPlaying(false);
                return;
            }

            i = 0;
        }

        if (i < 0) {
            i = songs.length - 1;
        }

        load(i, true);
    }

    fab.addEventListener('click', function () {
        panel.hidden = !panel.hidden;

        if (!panel.hidden && index < 0 && songs.length > 0) {
            load(0, autoPlay);
        }
    });

    box.querySelector('[data-nbmp-close]').addEventListener('click', function () {
        panel.hidden = true;
    });

    box.querySelector('[data-nbmp-list-toggle]').addEventListener('click', function () {
        listEl.hidden = !listEl.hidden;
    });

    playBtn.addEventListener('click', function () {
        if (index < 0) {
            load(0, true);
            return;
        }

        if (audio.paused) {
            playAudio();
        } else {
            audio.pause();
        }
    });

    box.querySelector('[data-nbmp-prev]').addEventListener('click', function () {
        next(-1);
    });

    box.querySelector('[data-nbmp-next]').addEventListener('click', function () {
        next(1);
    });

    listEl.addEventListener('click', function (event) {
        var li = event.target.closest('li[data-index]');

        if (!li) {
            return;
        }

        load(parseInt(li.getAttribute('data-index'), 10), true);
    });

    audio.addEventListener('play', function () {
        setPlaying(true);
    });

    audio.addEventListener('pause', function () {
        setPlaying(false);
    });

    audio.addEventListener('loadedmetadata', function () {
        durEl.textContent = fmt(audio.duration);
    });

    audio.addEventListener('timeupdate', function () {
        if (seeking) {
            return;
        }

        curEl.textContent = fmt(audio.currentTime);

        if (audio.duration > 0) {
            seek.value = String(Math.round(audio.currentTime / audio.duration * 1000));
        }
    });

    audio.addEventListener('ended', function () {
        next(1);
    });

    audio.addEventListener('error', function () {
        var song = index >= 0 ? songs[index] : null;

        // 首选地址失效时换备用地址（网易云：官方外链 → meting）
        if (song && song.alt && !song.fallback) {
            song.fallback = true;
            audio.src = song.alt;
            playAudio();
            return;
        }

        // 仍然失败就跳过这一首
        if (songs.length > 1) {
            next(1);
        } else {
            setPlaying(false);
            artistEl.textContent = '这首歌暂时无法播放，换一首试试';
        }
    });

    seek.addEventListener('input', function () {
        seeking = true;

        if (audio.duration > 0) {
            curEl.textContent = fmt(seek.value / 1000 * audio.duration);
        }
    });

    seek.addEventListener('change', function () {
        if (audio.duration > 0) {
            audio.currentTime = seek.value / 1000 * audio.duration;
        }

        seeking = false;
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !panel.hidden) {
            panel.hidden = true;
        }
    });

    // 媒体键 / 锁屏控制
    if ('mediaSession' in navigator) {
        navigator.mediaSession.setActionHandler('play', function () { playAudio(); });
        navigator.mediaSession.setActionHandler('pause', function () { audio.pause(); });
        navigator.mediaSession.setActionHandler('previoustrack', function () { next(-1); });
        navigator.mediaSession.setActionHandler('nexttrack', function () { next(1); });
    }

    audio.addEventListener('play', function () {
        if ('mediaSession' in navigator && index >= 0) {
            navigator.mediaSession.metadata = new MediaMetadata({
                title: songs[index].title,
                artist: songs[index].artist,
                album: <?= json_encode((string) setting('site.name', 'nbblog'), JSON_UNESCAPED_UNICODE) ?>,
                artwork: songs[index].cover ? [{ src: songs[index].cover }] : []
            });
        }
    });

    renderList();
})();
</script>
    <?php
});
