-- =============================================================================
-- iOS 资源网 · MySQL 数据表结构（参考文件）
--
-- 说明：日常部署不需要手动导入本文件，部署脚本 / `php scripts/install.php`
--       会自动建表并写入默认分类、示例文章、站点设置与管理员账号。
--       仅当你需要手动建表时使用；表前缀默认 ir_，如修改过 DB_PREFIX 请同步替换。
-- =============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `ir_admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `nickname` VARCHAR(50) NOT NULL DEFAULT '',
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `last_login_ip` VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ir_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(30) NOT NULL,
  `sort` INT NOT NULL DEFAULT '0',
  `created_at` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ir_articles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(150) NOT NULL,
  `summary` VARCHAR(300) NOT NULL DEFAULT '',
  `cover` VARCHAR(255) NOT NULL DEFAULT '',
  `category_id` INT UNSIGNED NOT NULL DEFAULT '0',
  `tags` VARCHAR(255) NOT NULL DEFAULT '',
  `content` LONGTEXT NOT NULL,
  `status` TINYINT UNSIGNED NOT NULL DEFAULT '0' COMMENT '0草稿 1已发布',
  `is_top` TINYINT UNSIGNED NOT NULL DEFAULT '0',
  `views` INT UNSIGNED NOT NULL DEFAULT '0',
  `published_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_published` (`status`, `published_at`),
  KEY `idx_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ir_settings` (
  `name` VARCHAR(50) NOT NULL,
  `value` TEXT NULL,
  `created_at` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
