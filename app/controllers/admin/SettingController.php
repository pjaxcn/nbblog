<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\Mailer;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\BackupModel;
use Nb\Model\UpdateModel;

/**
 * 后台站点设置
 */
final class SettingController
{
    /** 设置项定义（分组 → 键 → 控件） */
    private const GROUPS = [
        'site' => [
            'title'       => '基本信息',
            'description' => '站点名称、简介、上传与展示偏好',
            'items'       => [
                'site.name'          => ['label' => '站点名称', 'type' => 'text', 'default' => 'nbblog', 'hint' => '显示在导航与浏览器标题'],
                'site.subtitle'      => ['label' => '副标题', 'type' => 'text', 'hint' => '显示在站名下方，可留空'],
                'site.description'   => ['label' => '站点描述', 'type' => 'textarea', 'hint' => '用于首页副标题与 SEO 描述'],
                'site.domain'        => [
                    'label' => '站点域名',
                    'type'  => 'text',
                    'hint'  => '用于邮件链接与分享地址；留空会自动识别为当前访问地址',
                ],
                'site.icp'           => ['label' => '备案号', 'type' => 'text', 'hint' => '显示在页脚，可留空'],
                'site.copyright'     => ['label' => '版权信息', 'type' => 'text', 'hint' => '显示在页脚，可留空'],
                'site.per_page'      => ['label' => '每页内容数', 'type' => 'number', 'hint' => '前台列表分页大小'],
                'site.theme_default' => [
                    'label'   => '默认配色',
                    'type'    => 'select',
                    'options' => ['auto' => '跟随系统', 'light' => '浅色', 'dark' => '深色'],
                ],
                'site.start_date'    => ['label' => '建站日期', 'type' => 'text', 'hint' => '格式 YYYY-MM-DD'],
                'site.social_github' => ['label' => 'GitHub 地址', 'type' => 'text', 'hint' => '显示在侧栏'],
                'site.social_mail'   => ['label' => '联系邮箱', 'type' => 'text', 'hint' => '显示在侧栏'],
                'storage.max_size'   => [
                    'label' => '单张图片上限（MB）',
                    'type'  => 'number',
                    'hint'  => '媒体库上传限制，同时受 PHP 的 upload_max_filesize 影响',
                ],
            ],
        ],
        'seo' => [
            'title'       => 'SEO 与统计',
            'description' => '搜索引擎与统计代码',
            'items'       => [
                'site.url_mode'   => [
                    'label'   => '连接方式',
                    'type'    => 'select',
                    'default' => 'auto',
                    'options' => [
                        'auto'   => '自动识别（推荐）',
                        'pretty' => '伪静态 /admin/login',
                        'plain'  => '动态 /index.php/admin/login',
                    ],
                    'hint'    => '服务器配了重写就用伪静态；没配（或 Apache 未开 AllowOverride）时选动态，地址会带 index.php',
                ],
                'seo.title'       => ['label' => 'SEO 标题', 'type' => 'text'],
                'seo.description' => ['label' => 'SEO 描述', 'type' => 'textarea'],
                'seo.keywords'    => ['label' => 'SEO 关键词', 'type' => 'text', 'hint' => '英文逗号分隔'],
                'seo.stat_code'   => ['label' => '统计代码', 'type' => 'textarea', 'hint' => '原样输出到页面底部，支持 HTML'],
            ],
        ],
        'comment' => [
            'title'       => '评论',
            'description' => '评论开关与审核策略',
            'items'       => [
                'comment.enabled'      => ['label' => '开启评论', 'type' => 'switch'],
                'comment.audit'        => ['label' => '评论需审核', 'type' => 'switch', 'hint' => '开启后需在后台审核通过才显示'],
                'comment.allow_guest'  => ['label' => '允许游客评论', 'type' => 'switch'],
                'comment.interval'     => ['label' => '评论间隔（秒）', 'type' => 'number'],
                'comment.hourly_limit' => ['label' => '每小时上限', 'type' => 'number'],
                'comment.min_length'   => [
                    'label' => '最少字数',
                    'type'  => 'number',
                    'hint'  => '少于该字数的评论会被拒绝（防「顶」「666」这类灌水）；填 1 表示不限制',
                ],
                'comment.block_repeat' => [
                    'label' => '拦截重复内容',
                    'type'  => 'switch',
                    'hint'  => '同一 IP 24 小时内提交完全相同的内容会被拒绝',
                ],
                'comment.verify'       => [
                    'label'   => '评论验证',
                    'type'    => 'select',
                    'default' => 'off',
                    'options' => [
                        'off'  => '关闭',
                        'math' => '算术题（推荐，防机器人灌水）',
                    ],
                    'hint'    => '开启后评论框下方出现一道算术题，答对才能提交',
                ],
                'comment.sensitive'    => ['label' => '敏感词', 'type' => 'textarea', 'hint' => '英文逗号分隔，命中后被拒绝'],
            ],
        ],
        'user' => [
            'title'       => '用户',
            'description' => '注册相关开关',
            'items'       => [
                'user.register_enabled' => ['label' => '开放注册', 'type' => 'switch', 'hint' => '关闭后仅管理员可创建账号'],
                'user.register_verify_email' => [
                    'label' => '注册邮箱验证',
                    'type'  => 'switch',
                    'hint'  => '开启后注册需要填写邮箱收到的 6 位验证码；需先在「邮件」里配置好发信',
                ],
            ],
        ],
        'sidebar' => [
            'title'       => '右侧边栏模块',
            'description' => '勾选后对应页面右栏显示该模块；内容详情页顺序固定：文章目录 → 作者卡 → 相关推荐，其他页面：作者卡 → 页面信息 → 友链说明 → 数据统计 → 发布热力图 → 热门话题 → 分类列表 → 订阅卡片',
            'items'       => [
                'sidebar.modules_home' => [
                    'label'   => '首页',
                    'type'    => 'checks',
                    'default' => 'profile,stats,heatmap,topics,categories,cta',
                    'options' => [
                        'profile'    => '作者卡',
                        'stats'      => '数据统计',
                        'heatmap'    => '发布热力图',
                        'topics'     => '热门话题',
                        'categories' => '分类列表',
                        'cta'        => '订阅卡片',
                    ],
                ],
                'sidebar.modules_category' => [
                    'label'   => '分类页（分类 / 话题 / 搜索）',
                    'type'    => 'checks',
                    'default' => 'profile,stats,heatmap,topics,categories,cta',
                    'options' => [
                        'profile'    => '作者卡',
                        'stats'      => '数据统计',
                        'heatmap'    => '发布热力图',
                        'topics'     => '热门话题',
                        'categories' => '分类列表',
                        'cta'        => '订阅卡片',
                    ],
                ],
                'sidebar.modules_content' => [
                    'label'   => '内容详情页（文章 / 笔记）',
                    'type'    => 'checks',
                    'default' => 'toc,profile,related',
                    'hint'    => '显示顺序固定：文章目录 → 作者卡 → 相关推荐 → 数据统计 → 发布热力图 → 热门话题 → 分类列表 → 订阅卡片',
                    'options' => [
                        'toc'        => '文章目录',
                        'profile'    => '作者卡',
                        'related'    => '相关推荐',
                        'stats'      => '数据统计',
                        'heatmap'    => '发布热力图',
                        'topics'     => '热门话题',
                        'categories' => '分类列表',
                        'cta'        => '订阅卡片',
                    ],
                ],
                'sidebar.modules_page' => [
                    'label'   => '独立页面（关于 / 友链 / 归档 / 排行等）',
                    'type'    => 'checks',
                    'default' => 'profile,pageinfo,linksnote,stats,categories,cta',
                    'options' => [
                        'profile'    => '作者卡',
                        'pageinfo'   => '页面信息',
                        'linksnote'  => '友链说明',
                        'stats'      => '数据统计',
                        'heatmap'    => '发布热力图',
                        'topics'     => '热门话题',
                        'categories' => '分类列表',
                        'cta'        => '订阅卡片',
                    ],
                ],
                'sidebar.modules_me' => [
                    'label'   => '个人中心',
                    'type'    => 'checks',
                    'default' => 'profile,stats,categories,cta',
                    'options' => [
                        'profile'    => '作者卡',
                        'stats'      => '数据统计',
                        'heatmap'    => '发布热力图',
                        'topics'     => '热门话题',
                        'categories' => '分类列表',
                        'cta'        => '订阅卡片',
                    ],
                ],
            ],
        ],
        'mail' => [
            'title'       => '邮件通知',
            'description' => 'SMTP 发信，用于评论通知与密码找回',
            'items'       => [
                'mail.enabled'        => ['label' => '启用邮件服务', 'type' => 'switch', 'hint' => '关闭后评论通知与密码找回不可用'],
                'mail.host'           => ['label' => 'SMTP 服务器', 'type' => 'text', 'hint' => '如 smtp.qq.com、smtp.163.com'],
                'mail.port'           => ['label' => '端口', 'type' => 'number', 'default' => '465', 'hint' => 'SSL 常用 465，STARTTLS 常用 587'],
                'mail.encryption'     => [
                    'label'    => '加密方式',
                    'type'     => 'select',
                    'default'  => 'ssl',
                    'options'  => ['ssl' => 'SSL（465）', 'tls' => 'STARTTLS（587）', 'none' => '不加密'],
                ],
                'mail.username'       => ['label' => '发件账号', 'type' => 'text', 'hint' => '完整邮箱地址'],
                'mail.password'       => ['label' => '密码 / 授权码', 'type' => 'password', 'hint' => 'QQ/163 邮箱需使用「SMTP 授权码」'],
                'mail.from'           => ['label' => '发件地址', 'type' => 'text', 'hint' => '留空则使用发件账号'],
                'mail.from_name'      => ['label' => '发件人名称', 'type' => 'text', 'hint' => '显示在收件箱中的发件人'],
                'mail.notify_email'   => ['label' => '通知接收邮箱', 'type' => 'text', 'hint' => '新评论通知发到这里，留空使用站点联系邮箱'],
                'mail.notify_comment' => ['label' => '新评论通知管理员', 'type' => 'switch', 'default' => '1'],
                'mail.notify_author'  => ['label' => '新评论通知内容作者', 'type' => 'switch', 'default' => '1'],
                'mail.notify_reply'   => ['label' => '回复时通知被回复者', 'type' => 'switch', 'default' => '1'],
            ],
        ],
        // 系统信息与更新源已并入独立的「程序更新」页面，这里不再保留 Tab
    ];

    public function index(Request $request): Response
    {
        $values = [];

        foreach (DB::table('settings')->get() as $row) {
            $values[(string) $row['item_key']] = $row['item_value'];
        }

        // 数据备份 / 程序更新 已并入本页，这里准备它们的数据
        $backupItems = [];
        $backupPager = ['total' => 0, 'page' => 1, 'per_page' => 10, 'pages' => 0];

        try {
            $list        = BackupModel::paginate(1, 10);
            $backupItems = $list['items'];
            $backupPager = $list['pager'];
        } catch (\Throwable) {
            // 忽略
        }

        // 程序更新的状态与记录都在独立页面 /admin/update，这里只传当前版本号

        return View::render('admin/setting/index', [
            'title'         => '站点设置',
            'groups'        => self::GROUPS,
            'values'        => $values,
            'autoDomain'    => self::guessDomain(),
            'info'          => [
                'version'  => NB_VERSION,
                'php'      => PHP_VERSION,
                'database' => (string) env('DB_NAME', ''),
            ],
            'backupItems'   => $backupItems,
            'backupPager'   => $backupPager,
            'updateCurrent' => NB_VERSION,
        ], 'admin/layout');
    }

    public function save(Request $request): Response
    {
        $ajax = $request->wantsJson();

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/settings'));
        }

        $input   = (array) $request->post('s', []);
        $updated = 0;

        foreach (self::GROUPS as $groupKey => $group) {
            foreach ($group['items'] as $key => $definition) {
                if ($definition['type'] === 'switch') {
                    // 该分组根本没提交时保持原值，避免部分提交把其它开关清空
                    if (!array_key_exists($key, $input)) {
                        continue;
                    }

                    $value = (string) $input[$key] === '1' ? '1' : '0';
                } else {
                    if (!array_key_exists($key, $input)) {
                        continue;
                    }

                    // 复选框组：只保留定义里声明的选项
                    if ($definition['type'] === 'checks') {
                        $allowed = array_keys((array) ($definition['options'] ?? []));
                        $picked  = array_values(array_intersect(
                            array_map('strval', (array) $input[$key]),
                            $allowed
                        ));

                        $this->put($groupKey, $key, implode(',', $picked));
                        $updated++;
                        continue;
                    }

                    $value = is_array($input[$key])
                        ? implode(',', array_map('strval', $input[$key]))
                        : trim((string) $input[$key]);

                    if ($definition['type'] === 'number') {
                        $value = (string) max(0, (int) $value);
                    }

                    $value = mb_substr($value, 0, 5000);
                }

                // 站点域名留空时自动识别为当前访问地址，避免邮件链接、分享地址缺域名
                if ($key === 'site.domain' && $value === '') {
                    $value = self::guessDomain();
                }

                $this->put($groupKey, $key, $value);
                $updated++;
            }
        }

        Log::info('保存站点设置', ['count' => $updated, 'user' => Auth::id()]);

        if ($ajax) {
            return Response::json(['code' => 0, 'msg' => '已自动保存']);
        }

        flash('success', '设置已保存');

        return Response::redirect(url('/admin/settings'));
    }

    /**
     * 自动识别站点域名（scheme://host）
     *
     * 兼容反向代理：优先看 X-Forwarded-Proto / X-Forwarded-Host
     */
    public static function guessDomain(): string
    {
        $scheme = 'http';

        $https  = (string) ($_SERVER['HTTPS'] ?? '');
        $proto  = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $forward = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ''));

        if ($https !== '' && strtolower($https) !== 'off') {
            $scheme = 'https';
        } elseif ($proto === 'https' || $forward === 'on') {
            $scheme = 'https';
        } elseif (strtolower((string) ($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https') {
            $scheme = 'https';
        }

        $host = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '');

        // 只保留域名部分（去掉可能的逗号列表）
        if (str_contains($host, ',')) {
            $host = trim(explode(',', $host)[0]);
        }

        if ($host === '') {
            $fallback = trim((string) env('APP_URL', ''));

            return rtrim($fallback, '/');
        }

        return $scheme . '://' . rtrim($host, '/');
    }

    /** 发送测试邮件（验证 SMTP 配置） */
    public function testMail(Request $request): Response
    {
        if (!csrf_verify()) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
        }

        $to = trim((string) $request->str('to'));

        foreach (['mail.notify_email', 'site.social_mail'] as $key) {
            if ($to !== '') {
                break;
            }

            $to = trim((string) setting($key, ''));
        }

        if ($to === '') {
            $admin = Auth::user();
            $to    = (string) ($admin['email'] ?? '');
        }

        if ($to === '') {
            return Response::json(['code' => 1, 'msg' => '没有可用的收件地址，请先填写「通知接收邮箱」']);
        }

        $result = Mailer::send(
            $to,
            '【' . (string) setting('site.name', 'nbblog') . '】邮件配置测试',
            Mailer::wrap('配置测试', '<p style="margin:0">如果你收到这封邮件，说明站点的 SMTP 配置正确可用。</p>'
                . '<p style="margin:12px 0 0;color:#6b7280;font-size:13px">发送时间：' . date('Y-m-d H:i:s') . '</p>')
        );

        return Response::json([
            'code' => $result['ok'] ? 0 : 1,
            'msg'  => $result['message'] . '（收件人：' . $to . '）',
        ]);
    }

    /** 写入单个设置项 */
    private function put(string $group, string $key, string $value): void
    {
        DB::statement(
            'INSERT INTO `' . DB::tableName('settings') . '` (`group_name`,`item_key`,`item_value`,`autoload`,`update_time`)'
            . ' VALUES (?,?,?,1,?)'
            . ' ON DUPLICATE KEY UPDATE `item_value` = VALUES(`item_value`), `group_name` = VALUES(`group_name`), `update_time` = VALUES(`update_time`)',
            [$group, $key, $value, date('Y-m-d H:i:s')]
        );
    }
}
