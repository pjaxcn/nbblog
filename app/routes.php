<?php
declare(strict_types=1);

use Nb\Controller\Admin\AuthController as AdminAuthController;
use Nb\Controller\Admin\BackupController as AdminBackupController;
use Nb\Controller\Admin\CategoryController as AdminCategoryController;
use Nb\Controller\Admin\CommentController as AdminCommentController;
use Nb\Controller\Admin\ContentController as AdminContentController;
use Nb\Controller\Admin\DashboardController;
use Nb\Controller\Admin\MediaController as AdminMediaController;
use Nb\Controller\Admin\LinkController as AdminLinkController;
use Nb\Controller\Admin\PageController as AdminPageController;
use Nb\Controller\Admin\PluginController as AdminPluginController;
use Nb\Controller\Admin\SettingController as AdminSettingController;
use Nb\Controller\Admin\StoreController as AdminStoreController;
use Nb\Controller\Admin\ThemeController as AdminThemeController;
use Nb\Controller\Admin\UpdateController as AdminUpdateController;
use Nb\Controller\Admin\UserController as AdminUserController;
use Nb\Controller\ArchiveController;
use Nb\Controller\AuthController as FrontAuthController;
use Nb\Controller\CategoryController;
use Nb\Controller\CommentController;
use Nb\Controller\ContentController;
use Nb\Controller\ContentActionController;
use Nb\Controller\FavoriteController;
use Nb\Controller\FeedController;
use Nb\Controller\HomeController;
use Nb\Controller\LikeController;
use Nb\Controller\MeController;
use Nb\Controller\NoteController;
use Nb\Controller\PasswordController;
use Nb\Controller\PageController;
use Nb\Controller\SearchController;
use Nb\Controller\UploadController;
use Nb\Controller\TopicController;
use Nb\Core\Auth;
use Nb\Core\Hook;
use Nb\Core\Response;
use Nb\Core\Router;

/**
 * 路由表：前台 + 后台 + 预留 API
 * 插件可通过 route.register 钩子注册自己的路由
 */
return static function (Router $router): void {
    // ---------------------------------------------------------- 前台
    $router->get('/', [HomeController::class, 'index']);

    $router->get('/post/{slug}', [ContentController::class, 'post']);
    $router->get('/note/{slug}', [ContentController::class, 'note']);

    $router->get('/category/{slug}', [CategoryController::class, 'show']);
    $router->get('/topic/{slug}', [TopicController::class, 'show']);

    // 归档是独立页面（后台「独立页面」里可编辑），月份视图仍由 ArchiveController 处理
    $router->get('/archives', [PageController::class, 'showArchive']);
    $router->get('/archives/{month}', [ArchiveController::class, 'month']);

    $router->get('/search', [SearchController::class, 'index']);

    // ---------------------------------------------------------- 前台账号
    $router->get('/login', [FrontAuthController::class, 'showLogin']);
    $router->post('/login', [FrontAuthController::class, 'login']);
    $router->get('/register', [FrontAuthController::class, 'showRegister']);
    $router->post('/register', [FrontAuthController::class, 'register']);
    $router->post('/register/send', [FrontAuthController::class, 'sendRegisterCode']);
    $router->get('/logout', [FrontAuthController::class, 'logout']);

    // ---------------------------------------------------------- 评论 / 笔记
    $router->post('/comment', [CommentController::class, 'store']);
    $router->post('/note/publish', [NoteController::class, 'publish']);
    $router->post('/content/{id}/delete', [ContentActionController::class, 'delete']);
    $router->post('/like/{id}', [LikeController::class, 'toggle']);
    $router->post('/upload/image', [UploadController::class, 'image']);
    $router->post('/favorite/{id}', [FavoriteController::class, 'toggle']);

    // 密码找回（邮箱验证码）
    $router->post('/password/send', [PasswordController::class, 'sendCode']);
    $router->post('/password/reset', [PasswordController::class, 'reset']);

    // RSS
    $router->get('/feed', [FeedController::class, 'index']);

    // ---------------------------------------------------------- 个人中心（需登录）
    $frontAuth = [Auth::middleware('', '/login')];

    $router->get('/me', [MeController::class, 'index'], $frontAuth);
    $router->post('/me/profile', [MeController::class, 'updateProfile'], $frontAuth);
    $router->post('/me/password', [MeController::class, 'updatePassword'], $frontAuth);
    $router->post('/me/unbind', [MeController::class, 'unbind'], $frontAuth);

    // ---------------------------------------------------------- 后台（无需登录）
    $router->get('/admin/login', [AdminAuthController::class, 'showLogin']);
    $router->post('/admin/login', [AdminAuthController::class, 'login']);
    $router->get('/admin/logout', [AdminAuthController::class, 'logout']);

    // ---------------------------------------------------------- 后台（需登录）
    $router->group('/admin', static function (Router $r): void {
        $r->get('', [DashboardController::class, 'index']);
        $r->get('/dashboard', [DashboardController::class, 'index']);

        // 内容管理
        $r->get('/contents', [AdminContentController::class, 'index']);
        $r->get('/contents/create', [AdminContentController::class, 'create']);
        $r->get('/contents/{id}/edit', [AdminContentController::class, 'edit']);
        $r->post('/contents/save', [AdminContentController::class, 'save']);
        $r->post('/contents/preview', [AdminContentController::class, 'preview']);
        $r->post('/contents/quick', [AdminContentController::class, 'quick']);
        $r->post('/contents/delete', [AdminContentController::class, 'delete']);
        $r->post('/contents/empty-trash', [AdminContentController::class, 'emptyTrash']);
        $r->post('/contents/toggle-top', [AdminContentController::class, 'toggleTop']);
        $r->post('/contents/batch', [AdminContentController::class, 'batch']);

        // 分类管理
        $r->get('/categories', [AdminCategoryController::class, 'index']);
        $r->post('/categories/save', [AdminCategoryController::class, 'save']);
        $r->post('/categories/delete', [AdminCategoryController::class, 'delete']);
        $r->post('/categories/sort', [AdminCategoryController::class, 'sort']);
        $r->post('/categories/toggle-status', [AdminCategoryController::class, 'toggleStatus']);

        // 独立页面
        $r->get('/pages', [AdminPageController::class, 'index']);
        $r->get('/pages/create', [AdminPageController::class, 'create']);
        $r->get('/pages/{id}/edit', [AdminPageController::class, 'edit']);
        $r->post('/pages/save', [AdminPageController::class, 'save']);
        $r->post('/pages/delete', [AdminPageController::class, 'destroy']);
        $r->post('/pages/sort', [AdminPageController::class, 'sort']);
        $r->post('/pages/toggle-nav', [AdminPageController::class, 'toggleNav']);

        // 友情链接
        $r->get('/links', [AdminLinkController::class, 'index']);
        $r->post('/links/save', [AdminLinkController::class, 'save']);
        $r->post('/links/approve', [AdminLinkController::class, 'approve']);
        $r->post('/links/delete', [AdminLinkController::class, 'destroy']);

        // 评论管理
        $r->get('/comments', [AdminCommentController::class, 'index']);
        $r->post('/comments/status', [AdminCommentController::class, 'setStatus']);
        $r->post('/comments/delete', [AdminCommentController::class, 'delete']);

        // 媒体库
        $r->get('/media', [AdminMediaController::class, 'index']);
        $r->post('/media/upload', [AdminMediaController::class, 'upload']);
        $r->post('/media/delete', [AdminMediaController::class, 'delete']);

        // 用户管理
        $r->get('/users', [AdminUserController::class, 'index']);
        $r->post('/users/save', [AdminUserController::class, 'save']);
        $r->post('/users/unbind', [AdminUserController::class, 'unbind']);
        $r->post('/users/delete', [AdminUserController::class, 'delete']);

        // 数据备份
        $r->get('/backups', [AdminBackupController::class, 'index']);
        $r->post('/backups/create', [AdminBackupController::class, 'create']);
        $r->get('/backups/{id}/download', [AdminBackupController::class, 'download']);
        $r->post('/backups/delete', [AdminBackupController::class, 'delete']);
        $r->post('/backups/create-full', [AdminBackupController::class, 'createFull']);
        $r->post('/backups/restore', [AdminBackupController::class, 'restore']);
        $r->post('/backups/import', [AdminBackupController::class, 'import']);

        // 主题
        $r->get('/themes', [AdminThemeController::class, 'index']);
        $r->post('/themes/enable', [AdminThemeController::class, 'enable']);
        $r->post('/themes/delete', [AdminThemeController::class, 'destroy']);
        $r->post('/themes/upload', [AdminThemeController::class, 'upload']);
        $r->get('/themes/{id}/settings', [AdminThemeController::class, 'settings']);
        $r->post('/themes/save', [AdminThemeController::class, 'saveSettings']);
        $r->post('/theme/right-order', [AdminThemeController::class, 'saveRightOrder']);

        // 插件
        $r->get('/plugins', [AdminPluginController::class, 'index']);
        $r->post('/plugins/enable', [AdminPluginController::class, 'enable']);
        $r->post('/plugins/disable', [AdminPluginController::class, 'disable']);
        $r->post('/plugins/delete', [AdminPluginController::class, 'destroy']);
        $r->post('/plugins/upload', [AdminPluginController::class, 'upload']);
        $r->get('/plugins/{id}/settings', [AdminPluginController::class, 'settings']);
        $r->post('/plugins/save', [AdminPluginController::class, 'saveSettings']);

        // 应用商店（占位）
        $r->get('/store', [AdminStoreController::class, 'index']);
        $r->post('/store/save', [AdminStoreController::class, 'save']);
        $r->post('/store/install', [AdminStoreController::class, 'install']);

        // 程序更新
        $r->get('/update', [AdminUpdateController::class, 'index']);
        $r->post('/update/check', [AdminUpdateController::class, 'check']);
        $r->post('/update/apply', [AdminUpdateController::class, 'apply']);

        // 站点设置
        $r->get('/settings', [AdminSettingController::class, 'index']);
        $r->post('/settings', [AdminSettingController::class, 'save']);
        $r->post('/settings/test-mail', [AdminSettingController::class, 'testMail']);
    }, [Auth::middleware()]);

    // ---------------------------------------------------------- 预留 API
    $router->get('/api/ping', static fn (): Response => Response::json([
        'code'    => 0,
        'msg'     => 'pong',
        'version' => NB_VERSION,
    ]));

    // 插件注册路由
    Hook::run('route.register', ['router' => $router]);

    // ---------------------------------------------------------- 独立页面兜底（必须最后）
    $router->get('/{slug}', [PageController::class, 'show']);
};
