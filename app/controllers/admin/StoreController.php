<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\PackageModel;
use Nb\Model\PluginModel;
use Nb\Model\ThemeModel;

/**
 * 应用商店：对接 store.pjax.cn，一键安装主题与插件
 */
final class StoreController
{
    /** 商店地址（固定在代码里，不在界面上暴露） */
    private const STORE_URL = 'https://store.pjax.cn';

    private function storeUrl(): string
    {
        return self::STORE_URL;
    }

    public function index(Request $request): Response
    {
        $storeUrl = $this->storeUrl();
        $type     = (string) $request->str('type');
        $keyword  = trim((string) $request->str('q'));
        $page     = max(1, $request->int('page', 1));

        $query = '/api/v1/packages?page=' . $page . '&per_page=12';

        if ($type === 'theme' || $type === 'plugin') {
            $query .= '&type=' . $type;
        }

        if ($keyword !== '') {
            $query .= '&q=' . rawurlencode($keyword);
        }

        $list  = $this->api($query);
        $items = [];

        if ($list !== null && (int) ($list['code'] ?? 1) === 0) {
            $items = (array) ($list['data']['items'] ?? []);

            foreach ($items as &$item) {
                $local = $this->localVersion((string) ($item['type'] ?? 'plugin'), (string) ($item['slug'] ?? ''));

                $item['local_version'] = $local;
                $item['installed']     = $local !== '';
                $item['active']        = $this->isActive((string) ($item['type'] ?? 'plugin'), (string) ($item['slug'] ?? ''));
                $item['thumb']         = $this->thumbUrl(
                    (string) ($item['type'] ?? 'plugin'),
                    (string) ($item['slug'] ?? ''),
                    (string) ($item['icon'] ?? '')
                );
            }
            unset($item);
        }

        return View::render('admin/store/index', [
            'title'   => '应用商店',
            'type'    => $type,
            'keyword' => $keyword,
            'items'   => $items,
            'total'   => (int) ($list['data']['total'] ?? 0),
            'page'    => $page,
            'online'  => $list !== null,
        ], 'admin/layout');
    }

    /** 一键安装：拉最新版本 → 下载 → 校验 SHA-256 → 复用本地安装逻辑 */
    public function install(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        // 统一失败出口：AJAX 给 JSON，普通提交走 flash + 跳回列表
        $fail = static function (string $message) use ($ajax): Response {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => $message]);
            }

            flash('error', $message);

            return Response::redirect(url('/admin/store'));
        };

        if (!Auth::isSuper()) {
            return $fail('只有超级管理员可以安装应用');
        }

        if (!csrf_verify()) {
            return $fail('页面已过期，请刷新后重试');
        }

        $slug = trim((string) $request->str('slug'));
        $type = (string) $request->str('type') === 'theme' ? 'theme' : 'plugin';

        if ($slug === '') {
            return $fail('缺少应用标识');
        }

        $detail = $this->api('/api/v1/package/' . rawurlencode($slug));

        if ($detail === null || (int) ($detail['code'] ?? 1) !== 0) {
            return $fail('无法从商城获取「' . $slug . '」的信息，请检查商店地址或网络');
        }

        $data     = (array) ($detail['data'] ?? []);
        $versions = (array) ($data['versions'] ?? []);

        if ($versions === []) {
            return $fail('这个应用还没有可用版本');
        }

        $latest = $versions[0];
        $url    = (string) ($latest['url'] ?? '');

        if ($url === '') {
            return $fail('商城没有提供下载地址');
        }

        $tmpDir = NB_ROOT . '/storage/tmp';

        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0755, true);
        }

        $tmp = $tmpDir . '/store-' . preg_replace('/[^A-Za-z0-9_-]/', '', $slug)
            . '-' . preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($latest['version'] ?? 'latest')) . '.zip';

        if (!$this->download($this->storeUrl() . $url, $tmp)) {
            return $fail('下载安装包失败');
        }

        $hash     = (string) hash_file('sha256', $tmp);
        $expected = strtolower(trim((string) ($latest['hash'] ?? '')));

        if ($expected !== '' && !hash_equals($expected, $hash)) {
            @unlink($tmp);
            Log::warning('商店安装包校验失败', ['slug' => $slug, 'expected' => $expected, 'actual' => $hash]);

            return $fail('安装包校验失败（SHA-256 不一致），已中止安装');
        }

        $file = [
            'name'     => $slug . '-' . (string) ($latest['version'] ?? '') . '.zip',
            'tmp_name' => $tmp,
            'error'    => UPLOAD_ERR_OK,
            'size'     => (int) filesize($tmp),
        ];

        // 从商城安装/更新允许覆盖同名同 id 的旧版本（内部会先备份，失败自动还原）
        $result = $type === 'theme'
            ? PackageModel::installTheme($file, true)
            : PackageModel::installPlugin($file, true);

        @unlink($tmp);

        if ($result['ok']) {
            Log::warning('从商店安装应用', ['slug' => $slug, 'type' => $type, 'version' => $latest['version'] ?? '', 'user' => Auth::id()]);
        }

        if ($ajax) {
            return Response::json([
                'code' => $result['ok'] ? 0 : 1,
                'msg'  => (string) $result['message'],
                'data' => [
                    'slug'    => $slug,
                    'type'    => $type,
                    'version' => (string) ($latest['version'] ?? ''),
                    'name'    => (string) ($data['name'] ?? ''),
                    'active'  => $this->isActive($type, $slug),
                ],
            ]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/store'));
    }

    // ---------------------------------------------------------------- 内部

    /**
     * 卡片缩略图地址
     *
     * 优先级：商城的 icon → 本地主题目录里的 screenshot（png/jpg/webp）→ 空（走小卡）
     */
    private function thumbUrl(string $type, string $slug, string $icon): string
    {
        if ($icon !== '') {
            if (str_starts_with($icon, 'http://') || str_starts_with($icon, 'https://')) {
                return $icon;
            }

            return rtrim(self::STORE_URL, '/') . '/' . ltrim($icon, '/');
        }

        if ($type !== 'theme' || $slug === '') {
            return '';
        }

        foreach (['screenshot.png', 'screenshot.jpg', 'screenshot.jpeg', 'screenshot.webp'] as $name) {
            $file = NB_ROOT . '/themes/' . $slug . '/' . $name;

            if (is_file($file)) {
                return static_url('/themes/' . $slug . '/' . $name) . '?v=' . filemtime($file);
            }
        }

        return '';
    }

    /** 是否已启用（主题看当前启用项，插件看 enabled 开关） */
    private function isActive(string $type, string $slug): bool
    {
        if ($slug === '') {
            return false;
        }

        try {
            if ($type === 'theme') {
                return ThemeModel::active() === $slug;
            }

            return PluginModel::isEnabled($slug);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 本地已安装版本（未安装返回空串）
     *
     * 不能依赖 ThemeModel/PluginModel::meta()，它们对不存在的 id 也会返回带默认值的数组，
     * 这里直接看目录与清单文件是否真实存在。
     */
    private function localVersion(string $type, string $id): string
    {
        if ($id === '' || !preg_match('/^[A-Za-z0-9_-]{1,50}$/', $id)) {
            return '';
        }

        $base     = ($type === 'theme' ? ThemeModel::dir() : PluginModel::dir()) . '/' . $id;
        $manifest = $base . '/' . ($type === 'theme' ? 'theme.json' : 'plugin.json');

        if (!is_dir($base) || !is_file($manifest)) {
            return '';
        }

        $meta = json_decode((string) @file_get_contents($manifest), true);

        if (!is_array($meta)) {
            return '';
        }

        return trim((string) ($meta['version'] ?? ''));
    }

    /** 调用商城 API */
    private function api(string $path): ?array
    {
        $url = $this->storeUrl() . $path;
        $ch  = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT      => 'nbblog-store/' . NB_VERSION,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);

        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($body === false || $code !== 200) {
            return null;
        }

        $data = json_decode((string) $body, true);

        return is_array($data) ? $data : null;
    }

    /** 下载到本地文件 */
    private function download(string $url, string $dest): bool
    {
        $fp = @fopen($dest, 'wb');

        if ($fp === false) {
            return false;
        }

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT      => 'nbblog-store/' . NB_VERSION,
        ]);

        $ok   = curl_exec($ch) !== false;
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);
        fclose($fp);

        if (!$ok || $code !== 200 || !is_file($dest) || filesize($dest) === 0) {
            @unlink($dest);

            return false;
        }

        return true;
    }
}
