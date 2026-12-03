# nbblog

零框架依赖的轻量博客程序。单个 PHP 入口、手写路由与 ORM，装上就能用，不需要 Composer。

> 当前版本 **2.0.11**

## 特性

**内容**
- 文章 / 独立页面 / 碎片（说说）
- 分类、标签、回收站、批量操作
- Markdown 编辑，内置 TinyMCE 富文本与 AI 写作插件（可装）
- 草稿、置顶、定时发布、密码保护

**互动**
- 评论：算术验证、表情面板、防灌水（同 IP 重复内容拦截 / 每小时上限）
- 点赞、收藏、用户投稿
- 友情链接自助申请与后台审核

**用户**
- 前台注册登录、个人中心、头像上传
- 第三方登录：QQ / 微信 / GitHub（插件形式，可单独启停）
- 登录防爆破：失败 3 次要求算术验证码，失败 5 次锁定 15 分钟

**外观**
- 内置 `default` 主题（简洁双栏），其余主题从应用商店安装
- `pjax` 主题：左侧导航 + 时间线卡片 + 右侧信息栏（应用商店可获取）
- 主题自带 `theme.json` 声明，支持选项面板与自定义配色
- 深色模式、响应式布局

**系统**
- 应用商店：主题与插件一键安装、版本检测、AJAX 更新
- 插件机制：钩子驱动，安装即生效
- 程序更新：从商城拉取更新包，实时日志、sha256 校验、自动备份与回滚
- 数据备份 / 恢复、数据迁移（支持 emlog 等导入）

## 环境要求

| 项 | 要求 |
|---|---|
| PHP | 8.1+（需 pdo_mysql、mbstring、gd、zip、curl） |
| MySQL | 5.7+ / 8.0+ |
| Web 服务器 | Nginx（推荐）或 Apache，需支持 URL 重写 |

## 安装

1. 下载安装包并解压到站点根目录（包里没有外层文件夹）

   ```bash
   tar -xzf nbblog2.0.11.tar.gz -C /www/wwwroot/你的站点/
   chown -R www:www /www/wwwroot/你的站点/
   ```

2. 浏览器访问 `https://你的域名/install/`，填写数据库信息与管理员账号

3. 装完后**删除 `install/` 目录**，避免被重复安装

4. 后台 → 应用商店，安装需要的主题与插件

> 未配置伪静态时程序会自动切到动态地址模式（`/index.php/...`），不需要额外设置。

## 目录结构

```
app/            程序本体
  core/         路由、请求、响应、DB、Auth、视图、钩子
  controllers/  前台与后台控制器
  models/       数据模型
  views/        后台模板
install/        安装器与 database.sql
themes/         主题（default 为兜底主题，建议保留）
  default/
  pjax/         可选，从应用商店安装
plugins/        插件目录（从应用商店安装）
storage/        缓存、日志、备份、安装锁
uploads/        用户上传文件
index.php       唯一入口
version.json    版本清单
.env.example    配置模板
```

## 升级

后台 → **程序更新** → 检查更新 → 立即升级。

升级会下载更新包、校验 sha256、备份数据库与代码，然后覆盖 `app/`、`install/`、`version.json`。主题、插件、上传文件不受影响；失败会自动回滚。

## 开发

项目没有 Composer 依赖，`app/bootstrap.php` 里自带 PSR-4 风格的自动加载。

```php
// 路由
$router->get('/hello', fn () => Response::text('hi'));

// 查询
$rows = DB::table('contents')->where('status', 1)->orderBy('id', 'desc')->limit(10)->get();

// 模板
<?= e($title) ?>
```

插件通过 `Hook::add('钩子名', $callback)` 注册行为，可用钩子包括 `app.boot`、`route.register`、`theme.head`、`theme.footer`、`theme.sidebar`、`admin.menu`、`content.body` 等。

## 安全说明

- 全部 SQL 走参数绑定；模板输出统一经过 `e()` 转义
- 所有写操作校验 CSRF
- 登录使用 `password_hash` / `password_verify`，会话带 `auth_version` 校验，改密后旧会话自动失效
- 上传只允许图片类型，校验扩展名与 MIME，随机重命名，目录禁止执行脚本
- 建议部署时：删除 `install/`、后台加 IP 白名单、定期备份到站外

## 许可

MIT
