<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\HttpException;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\PluginModel;

/**
 * 后台插件管理
 */
final class PluginController
{
    public function index(Request $request): Response
    {
        return View::render('admin/plugin/index', [
            'title'   => '插件',
            'plugins' => PluginModel::all(),
        ], 'admin/layout');
    }

    /** 上传插件压缩包安装 */
    public function upload(Request $request): Response
    {
        if (!Auth::isSuper()) {
            flash('error', '只有超级管理员可以安装插件');

            return Response::redirect(url('/admin/plugins'));
        }

        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/plugins'));
        }

        $file = $request->file('package');

        if ($file === null) {
            flash('error', '请选择要上传的插件压缩包');

            return Response::redirect(url('/admin/plugins'));
        }

        // 手动上传同名插件时直接覆盖旧版本（内部先备份，失败自动还原）
        $result = \Nb\Model\PackageModel::installPlugin($file, true);

        if ($result['ok']) {
            Log::warning('安装插件包', ['plugin' => $result['id'], 'user' => Auth::id()]);
        }

        // 上传进度条走 AJAX，直接返回 JSON
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            return Response::json([
                'code' => $result['ok'] ? 0 : 1,
                'msg'  => $result['message'],
                'id'   => $result['id'] ?? '',
            ]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/plugins'));
    }

    public function enable(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试']);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/plugins'));
        }

        $id     = $request->str('id');
        $result = PluginModel::enable($id);

        if ($result['ok']) {
            Log::info('启用插件', ['plugin' => $id, 'user' => Auth::id()]);
        }

        // 应用商店里点「去启用」走这里
        if ($ajax) {
            return Response::json([
                'code' => $result['ok'] ? 0 : 1,
                'msg'  => (string) $result['message'],
                'data' => ['id' => $id, 'type' => 'plugin', 'active' => (bool) $result['ok']],
            ]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/plugins'));
    }

    public function disable(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试']);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/plugins'));
        }

        $id     = $request->str('id');
        $result = PluginModel::disable($id);

        if ($result['ok']) {
            Log::info('停用插件', ['plugin' => $id, 'user' => Auth::id()]);
        }

        if ($ajax) {
            return Response::json([
                'code' => $result['ok'] ? 0 : 1,
                'msg'  => (string) $result['message'],
                'data' => ['id' => $id, 'type' => 'plugin', 'active' => !$result['ok']],
            ]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/plugins'));
    }

    public function destroy(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/plugins'));
        }

        $result = PluginModel::delete($request->str('id'));

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('删除插件', ['plugin' => $request->str('id'), 'user' => Auth::id()]);
        }

        return Response::redirect(url('/admin/plugins'));
    }

    public function settings(Request $request, string $id): Response
    {
        if (!is_file(PluginModel::dir() . '/' . $id . '/plugin.json')) {
            throw new HttpException(404, '插件不存在');
        }

        $meta = PluginModel::meta($id);

        return View::render('admin/plugin/settings', [
            'title'   => '插件设置',
            'meta'    => $meta,
            'config'  => PluginModel::config($id),
            'enabled' => PluginModel::isEnabled($id),
        ], 'admin/layout');
    }

    public function saveSettings(Request $request): Response
    {
        $ajax = $request->wantsJson();

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/plugins'));
        }

        $id     = $request->str('id');
        $values = (array) $request->post('opt', []);
        $result = PluginModel::saveConfig($id, $values);

        if ($result['ok']) {
            Log::info('保存插件配置', ['plugin' => $id, 'user' => Auth::id()]);
        }

        if ($ajax) {
            return Response::json(['code' => $result['ok'] ? 0 : 1, 'msg' => $result['message']]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return Response::redirect(url('/admin/plugins/' . $id . '/settings'));
    }
}
