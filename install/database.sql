SET NAMES utf8mb4;

-- ============================================================ 用户与权限
DROP TABLE IF EXISTS `{{prefix}}users`;
CREATE TABLE `{{prefix}}users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL DEFAULT '' COMMENT '登录名',
  `email` varchar(120) NOT NULL DEFAULT '' COMMENT '邮箱',
  `password` varchar(255) NOT NULL DEFAULT '' COMMENT 'password_hash',
  `nickname` varchar(50) NOT NULL DEFAULT '' COMMENT '昵称',
  `avatar` varchar(255) NOT NULL DEFAULT '' COMMENT '头像',
  `bio` varchar(255) NOT NULL DEFAULT '' COMMENT '一句话简介',
  `role_id` int unsigned NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1正常 0禁用',
  `last_login_time` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) NOT NULL DEFAULT '',
  `auth_version` int unsigned NOT NULL DEFAULT '0' COMMENT '会话版本',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  UNIQUE KEY `uk_email` (`email`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户';

DROP TABLE IF EXISTS `{{prefix}}roles`;
CREATE TABLE `{{prefix}}roles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `slug` varchar(50) NOT NULL DEFAULT '',
  `permissions` text COMMENT 'JSON 权限点数组',
  `is_super` tinyint NOT NULL DEFAULT '0',
  `sort` int NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='角色';

-- ============================================================ 设置
DROP TABLE IF EXISTS `{{prefix}}settings`;
CREATE TABLE `{{prefix}}settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `group_name` varchar(30) NOT NULL DEFAULT '' COMMENT '分组',
  `item_key` varchar(80) NOT NULL DEFAULT '',
  `item_value` longtext,
  `autoload` tinyint NOT NULL DEFAULT '1' COMMENT '1 随请求预载',
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key` (`item_key`),
  KEY `idx_group` (`group_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点设置';

-- ============================================================ 内容
DROP TABLE IF EXISTS `{{prefix}}contents`;
CREATE TABLE `{{prefix}}contents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(10) NOT NULL DEFAULT 'note' COMMENT 'note/post',
  `title` varchar(200) NOT NULL DEFAULT '',
  `slug` varchar(200) NOT NULL DEFAULT '',
  `excerpt` varchar(500) NOT NULL DEFAULT '',
  `content` longtext,
  `cover` varchar(255) NOT NULL DEFAULT '',
  `category_id` int unsigned NOT NULL DEFAULT '0',
  `author_id` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(10) NOT NULL DEFAULT 'publish' COMMENT 'draft/pending/publish/private/trash',
  `template` varchar(30) NOT NULL DEFAULT '' COMMENT '单篇指定模板',
  `extra` longtext COMMENT 'JSON 扩展字段（插件用）',
  `is_top` tinyint NOT NULL DEFAULT '0',
  `allow_comment` tinyint NOT NULL DEFAULT '1',
  `views` int unsigned NOT NULL DEFAULT '0',
  `likes` int unsigned NOT NULL DEFAULT '0',
  `comments` int unsigned NOT NULL DEFAULT '0',
  `word_count` int unsigned NOT NULL DEFAULT '0',
  `published_at` datetime DEFAULT NULL,
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_type_time` (`status`,`type`,`published_at`),
  KEY `idx_category` (`category_id`),
  KEY `idx_author` (`author_id`),
  KEY `idx_slug` (`slug`),
  KEY `idx_top` (`is_top`,`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='内容（文章 + 笔记）';

DROP TABLE IF EXISTS `{{prefix}}categories`;
CREATE TABLE `{{prefix}}categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int unsigned NOT NULL DEFAULT '0' COMMENT '0 为顶级',
  `name` varchar(50) NOT NULL DEFAULT '',
  `slug` varchar(80) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  `icon` varchar(50) NOT NULL DEFAULT '',
  `sort` int NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_parent_sort` (`parent_id`,`sort`),
  KEY `idx_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='分类';

DROP TABLE IF EXISTS `{{prefix}}topics`;
CREATE TABLE `{{prefix}}topics` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `slug` varchar(80) NOT NULL DEFAULT '',
  `content_count` int NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='话题';

DROP TABLE IF EXISTS `{{prefix}}content_topic`;
CREATE TABLE `{{prefix}}content_topic` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `content_id` int unsigned NOT NULL DEFAULT '0',
  `topic_id` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_content_topic` (`content_id`,`topic_id`),
  KEY `idx_topic` (`topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='内容话题关联';

DROP TABLE IF EXISTS `{{prefix}}pages`;
CREATE TABLE `{{prefix}}pages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL DEFAULT '',
  `slug` varchar(120) NOT NULL DEFAULT '',
  `content` longtext,
  `template` varchar(30) NOT NULL DEFAULT 'default',
  `status` varchar(10) NOT NULL DEFAULT 'publish',
  `in_nav` tinyint NOT NULL DEFAULT '0',
  `icon` varchar(30) NOT NULL DEFAULT '',
  `sort` int NOT NULL DEFAULT '0',
  `seo_title` varchar(200) NOT NULL DEFAULT '',
  `seo_description` varchar(255) NOT NULL DEFAULT '',
  `views` int unsigned NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='独立页面';

-- ============================================================ 互动
DROP TABLE IF EXISTS `{{prefix}}comments`;
CREATE TABLE `{{prefix}}comments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `content_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `parent_id` int unsigned NOT NULL DEFAULT '0',
  `nickname` varchar(50) NOT NULL DEFAULT '',
  `email` varchar(120) NOT NULL DEFAULT '',
  `website` varchar(120) NOT NULL DEFAULT '',
  `content` text,
  `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending/approved/spam/trash',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `user_agent` varchar(255) NOT NULL DEFAULT '',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_content_status` (`content_id`,`status`),
  KEY `idx_status_time` (`status`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='评论';

DROP TABLE IF EXISTS `{{prefix}}links`;
CREATE TABLE `{{prefix}}links` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `url` varchar(255) NOT NULL DEFAULT '',
  `description` varchar(120) NOT NULL DEFAULT '',
  `logo` varchar(255) NOT NULL DEFAULT '',
  `sort` int NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1显示 0隐藏 2待审',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_sort` (`status`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='友情链接';

-- ============================================================ 媒体与文件
DROP TABLE IF EXISTS `{{prefix}}media`;
CREATE TABLE `{{prefix}}media` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(120) NOT NULL DEFAULT '',
  `path` varchar(255) NOT NULL DEFAULT '',
  `url` varchar(255) NOT NULL DEFAULT '',
  `mime` varchar(60) NOT NULL DEFAULT '',
  `ext` varchar(10) NOT NULL DEFAULT '',
  `size` int unsigned NOT NULL DEFAULT '0',
  `width` int unsigned NOT NULL DEFAULT '0',
  `height` int unsigned NOT NULL DEFAULT '0',
  `hash` varchar(40) NOT NULL DEFAULT '',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_hash` (`hash`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='媒体库';

DROP TABLE IF EXISTS `{{prefix}}tool_files`;
CREATE TABLE `{{prefix}}tool_files` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL DEFAULT '',
  `description` varchar(500) NOT NULL DEFAULT '',
  `file_name` varchar(255) NOT NULL DEFAULT '',
  `path` varchar(255) NOT NULL DEFAULT '',
  `link_url` varchar(500) NOT NULL DEFAULT '',
  `ext` varchar(20) NOT NULL DEFAULT '',
  `size` int unsigned NOT NULL DEFAULT '0',
  `downloads` int unsigned NOT NULL DEFAULT '0',
  `front_visible` tinyint NOT NULL DEFAULT '1',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_create` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='工具下载/附件';

-- ============================================================ 主题与插件
DROP TABLE IF EXISTS `{{prefix}}themes`;
CREATE TABLE `{{prefix}}themes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `theme_id` varchar(50) NOT NULL DEFAULT '',
  `name` varchar(80) NOT NULL DEFAULT '',
  `version` varchar(20) NOT NULL DEFAULT '1.0.0',
  `author` varchar(80) NOT NULL DEFAULT '',
  `screenshot` varchar(255) NOT NULL DEFAULT '',
  `config` longtext COMMENT 'JSON 主题设置值',
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '1 启用',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_theme_id` (`theme_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='已安装主题';

DROP TABLE IF EXISTS `{{prefix}}plugins`;
CREATE TABLE `{{prefix}}plugins` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `plugin_id` varchar(50) NOT NULL DEFAULT '',
  `name` varchar(80) NOT NULL DEFAULT '',
  `version` varchar(20) NOT NULL DEFAULT '1.0.0',
  `author` varchar(80) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  `requires` longtext COMMENT 'JSON 依赖声明',
  `permissions` longtext COMMENT 'JSON 权限声明',
  `hooks` longtext COMMENT 'JSON 钩子声明',
  `config` longtext COMMENT 'JSON 配置值',
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '1 启用',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_plugin_id` (`plugin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='已安装插件';

DROP TABLE IF EXISTS `{{prefix}}hooks`;
CREATE TABLE `{{prefix}}hooks` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `plugin_id` varchar(50) NOT NULL DEFAULT '',
  `name` varchar(100) NOT NULL DEFAULT '',
  `priority` int NOT NULL DEFAULT '10',
  `status` tinyint NOT NULL DEFAULT '1',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_hook` (`name`),
  KEY `idx_plugin` (`plugin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='插件钩子快照';

-- ============================================================ 系统
DROP TABLE IF EXISTS `{{prefix}}updates`;
CREATE TABLE `{{prefix}}updates` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL DEFAULT 'update' COMMENT 'update/store/plugin',
  `title` varchar(200) NOT NULL DEFAULT '',
  `version` varchar(30) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'done',
  `message` text,
  `backup_id` int unsigned NOT NULL DEFAULT '0',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_type_time` (`type`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='更新与商店操作日志';

DROP TABLE IF EXISTS `{{prefix}}migrations`;
CREATE TABLE `{{prefix}}migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `filename` varchar(160) NOT NULL DEFAULT '',
  `batch` int NOT NULL DEFAULT '1',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_filename` (`filename`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='已执行的增量 SQL';

DROP TABLE IF EXISTS `{{prefix}}backups`;
CREATE TABLE `{{prefix}}backups` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `filename` varchar(160) NOT NULL DEFAULT '',
  `size` int unsigned NOT NULL DEFAULT '0',
  `type` varchar(10) NOT NULL DEFAULT 'db',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='备份记录';

-- ============================================================ 基础角色
INSERT INTO `{{prefix}}roles` (`id`,`name`,`slug`,`permissions`,`is_super`,`sort`,`create_time`,`update_time`) VALUES
(1,'超级管理员','super','[]',1,1,NOW(),NOW()),
(2,'副站长','editor','["content.view","content.create","content.edit","content.publish","content.delete","content.manage","comment.moderate","category.manage","topic.manage","link.manage","page.manage","media.upload","media.delete","stat.view"]',0,2,NOW(),NOW()),
(3,'作者','author','["content.view","content.create","content.edit","media.upload"]',0,3,NOW(),NOW()),
(4,'注册用户','member','[]',0,4,NOW(),NOW());


-- ----------------------------
-- 点赞记录（content likes）
-- ----------------------------
CREATE TABLE IF NOT EXISTS `{{prefix}}content_likes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `content_id` int unsigned NOT NULL DEFAULT 0,
  `user_id` int unsigned NOT NULL DEFAULT 0,
  `ip_hash` varchar(64) NOT NULL DEFAULT '',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_content_hash` (`content_id`,`ip_hash`),
  KEY `idx_content` (`content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='点赞记录';

-- ----------------------------
-- 收藏记录（content favorites）
-- ----------------------------
CREATE TABLE IF NOT EXISTS `{{prefix}}content_favorites` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `content_id` int unsigned NOT NULL DEFAULT 0,
  `user_id` int unsigned NOT NULL DEFAULT 0,
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_content_user` (`content_id`,`user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='收藏记录';

-- ----------------------------
-- 密码重置验证码（password resets）
-- ----------------------------
CREATE TABLE IF NOT EXISTS `{{prefix}}password_resets` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(120) NOT NULL DEFAULT '',
  `code` char(6) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `used` tinyint NOT NULL DEFAULT 0,
  `expires_at` datetime DEFAULT NULL,
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='密码重置验证码';
-- ----------------------------
-- 邮箱验证码（email codes）：注册验证与找回密码共用
-- ----------------------------
CREATE TABLE IF NOT EXISTS `{{prefix}}email_codes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(120) NOT NULL DEFAULT '',
  `code` varchar(10) NOT NULL DEFAULT '',
  `purpose` varchar(20) NOT NULL DEFAULT '' COMMENT 'register 注册 / reset 找回密码',
  `used` tinyint NOT NULL DEFAULT '0',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `expires_at` datetime DEFAULT NULL,
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_email_purpose` (`email`,`purpose`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='邮箱验证码';

-- ----------------------------
-- 第三方账号绑定（user oauth）：QQ / 微信 / GitHub 登录共用
-- ----------------------------
CREATE TABLE IF NOT EXISTS `{{prefix}}user_oauth` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `provider` varchar(20) NOT NULL DEFAULT '' COMMENT 'qq / wechat / github',
  `openid` varchar(80) NOT NULL DEFAULT '',
  `nickname` varchar(80) NOT NULL DEFAULT '',
  `avatar` varchar(255) NOT NULL DEFAULT '',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_provider_openid` (`provider`,`openid`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='第三方账号绑定';