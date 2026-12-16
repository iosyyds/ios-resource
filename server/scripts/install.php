#!/usr/bin/env php
<?php
/**
 * iOS 资源网 · 安装/初始化脚本（幂等，可重复执行）
 *
 * 用法：
 *   php scripts/install.php [--admin-user=admin] [--admin-pass=你的密码] [--reset-admin]
 *
 * 读取 server/.env 中的数据库配置，自动建表、初始化默认分类/示例文章/站点设置/管理员账号。
 * 支持 MySQL（宝塔生产环境）与 SQLite（本地开发调试）。
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from CLI.\n");
}

$root = dirname(__DIR__);
$env  = loadEnv($root . '/.env');

$options    = getopt('', ['admin-user::', 'admin-pass::', 'reset-admin', 'help']);
$adminUser  = trim((string) ($options['admin-user'] ?? ''));
$adminPass  = (string) ($options['admin-pass'] ?? '');
$resetAdmin = array_key_exists('reset-admin', $options);

if (array_key_exists('help', $options)) {
    echo "用法: php scripts/install.php [--admin-user=admin] [--admin-pass=密码] [--reset-admin]\n";
    exit(0);
}
if ($adminUser === '') {
    $adminUser = 'admin';
}

$driver = strtolower((string) ($env['DB_CONNECTION'] ?? 'mysql'));
$prefix = (string) ($env['DB_PREFIX'] ?? 'ir_');
if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
    fwrite(STDERR, "[错误] DB_PREFIX 只允许字母、数字和下划线\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// 1. 连接数据库
// ---------------------------------------------------------------------------
try {
    if ($driver === 'sqlite') {
        $database = (string) ($env['DB_DATABASE'] ?? ($root . '/runtime/database.sqlite'));
        $dir = dirname($database);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $database, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        echo "[数据库] SQLite: {$database}\n";
    } else {
        $host = (string) ($env['DB_HOST'] ?? '127.0.0.1');
        $port = (string) ($env['DB_PORT'] ?? '3306');
        $name = (string) ($env['DB_NAME'] ?? 'ios_resource');
        $user = (string) ($env['DB_USER'] ?? 'ios_resource');
        $pass = (string) ($env['DB_PASS'] ?? '');
        $dsn  = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo  = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        echo "[数据库] MySQL: {$host}:{$port}/{$name}\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[错误] 数据库连接失败：{$e->getMessage()}\n");
    fwrite(STDERR, "请先在宝塔面板『数据库』中创建数据库和用户，并确认 server/.env 中的 DB_HOST / DB_NAME / DB_USER / DB_PASS 正确。\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// 2. 建表
// ---------------------------------------------------------------------------
$tables = $driver === 'sqlite' ? sqliteSchema($prefix) : mysqlSchema($prefix);

foreach ($tables as $sql) {
    $pdo->exec($sql);
}
echo "[数据表] 已就绪（admins / categories / articles / settings）\n";

// ---------------------------------------------------------------------------
// 3. 写入默认设置
// ---------------------------------------------------------------------------
$defaultSettings = [
    'site_name'     => ['iOS 资源站', '站点名称'],
    'site_desc'     => ['iOS 实用教程、签名工具、IPA 资源与玩机技巧分享', '站点描述（SEO 与首页副标题）'],
    'site_keywords' => ['iOS,iPhone,IPA,苹果签名,快捷指令,玩机技巧', '站点关键词，英文逗号分隔'],
    'announcement'  => ['', '首页公告（留空则不显示）'],
    'icp'           => ['', 'ICP 备案号（留空则不显示）'],
    'footer_text'   => ['© iOS 资源站 · 用心分享每一个 iOS 技巧', '页脚版权文案'],
    'github_url'    => ['https://github.com/iosyyds', 'GitHub 主页链接'],
    'contact'       => ['', '联系方式（微信/邮箱等，留空则不显示）'],
];
$now = date('Y-m-d H:i:s');
foreach ($defaultSettings as $name => [$value, $desc]) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$prefix}settings WHERE name = ?");
    $stmt->execute([$name]);
    if ((int) $stmt->fetchColumn() === 0) {
        $insert = $pdo->prepare("INSERT INTO {$prefix}settings (name, value, created_at, updated_at) VALUES (?, ?, ?, ?)");
        $insert->execute([$name, $value, $now, $now]);
    }
}
echo "[站点设置] 已就绪\n";

// ---------------------------------------------------------------------------
// 4. 默认分类
// ---------------------------------------------------------------------------
$defaultCategories = [
    ['iOS 教程', 1],
    ['签名工具', 2],
    ['IPA 资源', 3],
    ['搞机技巧', 4],
    ['快捷指令', 5],
];
$stmt = $pdo->prepare("SELECT COUNT(*) FROM {$prefix}categories WHERE name = ?");
$insertCategory = $pdo->prepare("INSERT INTO {$prefix}categories (name, sort, created_at, updated_at) VALUES (?, ?, ?, ?)");
foreach ($defaultCategories as [$name, $sort]) {
    $stmt->execute([$name]);
    if ((int) $stmt->fetchColumn() === 0) {
        $insertCategory->execute([$name, $sort, $now, $now]);
    }
}
$categoryMap = [];
$rows = $pdo->query("SELECT id, name FROM {$prefix}categories")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $row) {
    $categoryMap[$row['name']] = (int) $row['id'];
}
echo "[文章分类] 已就绪（" . count($rows) . " 个分类）\n";

// ---------------------------------------------------------------------------
// 5. 示例文章（仅当文章表为空时写入，避免覆盖已有内容）
// ---------------------------------------------------------------------------
$articleCount = (int) $pdo->query("SELECT COUNT(*) FROM {$prefix}articles")->fetchColumn();
if ($articleCount === 0) {
    $seedArticles = seedArticles($categoryMap, $now);
    $insertArticle = $pdo->prepare(
        "INSERT INTO {$prefix}articles
        (title, summary, cover, category_id, tags, content, status, is_top, views, published_at, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    foreach ($seedArticles as $a) {
        $insertArticle->execute([
            $a['title'], $a['summary'], '', $a['category_id'], $a['tags'], $a['content'],
            $a['status'], $a['is_top'], $a['views'], $a['published_at'], $a['created_at'], $a['updated_at'],
        ]);
    }
    echo '[示例文章] 已写入 ' . count($seedArticles) . " 篇示例文章\n";
} else {
    echo "[示例文章] 已有 {$articleCount} 篇文章，跳过初始化\n";
}

// ---------------------------------------------------------------------------
// 6. 管理员账号
// ---------------------------------------------------------------------------
$stmt = $pdo->prepare("SELECT id FROM {$prefix}admins WHERE username = ?");
$stmt->execute([$adminUser]);
$existingId = $stmt->fetchColumn();

if ($existingId !== false) {
    if ($resetAdmin) {
        if ($adminPass === '') {
            $adminPass = generatePassword(14);
        }
        $update = $pdo->prepare("UPDATE {$prefix}admins SET password = ?, updated_at = ? WHERE id = ?");
        $update->execute([password_hash($adminPass, PASSWORD_DEFAULT), $now, $existingId]);
        echo "[管理员] 已重置账号 {$adminUser} 的密码\n";
    } else {
        echo "[管理员] 账号 {$adminUser} 已存在（如需重置密码请追加 --reset-admin）\n";
        $adminPass = '';
    }
} else {
    if ($adminPass === '') {
        $adminPass = generatePassword(14);
    }
    $insertAdmin = $pdo->prepare(
        "INSERT INTO {$prefix}admins (username, password, nickname, created_at, updated_at) VALUES (?, ?, ?, ?, ?)"
    );
    $insertAdmin->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT), '站长', $now, $now]);
    echo "[管理员] 已创建账号 {$adminUser}\n";
}

echo "\n================ 初始化完成 ================\n";
if ($adminPass !== '') {
    echo "后台账号：{$adminUser}\n";
    echo "后台密码：{$adminPass}\n";
}
echo "后台地址：/admin/\n";
echo "接口地址：/api/\n";
echo "===========================================\n";

exit(0);

// ===========================================================================
// 函数定义
// ===========================================================================

function loadEnv(string $file): array
{
    $env = [];
    if (!is_file($file)) {
        return $env;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim($value);
        if (strlen($value) >= 2) {
            $first = $value[0];
            $last  = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }
        $env[$key] = $value;
    }
    return $env;
}

function generatePassword(int $length = 14): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $max   = strlen($chars) - 1;
    $pass  = '';
    for ($i = 0; $i < $length; $i++) {
        $pass .= $chars[random_int(0, $max)];
    }
    return $pass;
}

function mysqlSchema(string $p): array
{
    return [
        "CREATE TABLE IF NOT EXISTS `{$p}admins` (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `{$p}categories` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(30) NOT NULL,
            `sort` INT NOT NULL DEFAULT '0',
            `created_at` DATETIME NULL DEFAULT NULL,
            `updated_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_name` (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `{$p}articles` (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `{$p}settings` (
            `name` VARCHAR(50) NOT NULL,
            `value` TEXT NULL,
            `created_at` DATETIME NULL DEFAULT NULL,
            `updated_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}

function sqliteSchema(string $p): array
{
    return [
        "CREATE TABLE IF NOT EXISTS \"{$p}admins\" (
            \"id\" INTEGER PRIMARY KEY AUTOINCREMENT,
            \"username\" TEXT NOT NULL UNIQUE,
            \"password\" TEXT NOT NULL,
            \"nickname\" TEXT NOT NULL DEFAULT '',
            \"last_login_at\" TEXT NULL DEFAULT NULL,
            \"last_login_ip\" TEXT NOT NULL DEFAULT '',
            \"created_at\" TEXT NULL DEFAULT NULL,
            \"updated_at\" TEXT NULL DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS \"{$p}categories\" (
            \"id\" INTEGER PRIMARY KEY AUTOINCREMENT,
            \"name\" TEXT NOT NULL UNIQUE,
            \"sort\" INTEGER NOT NULL DEFAULT 0,
            \"created_at\" TEXT NULL DEFAULT NULL,
            \"updated_at\" TEXT NULL DEFAULT NULL
        )",
        "CREATE TABLE IF NOT EXISTS \"{$p}articles\" (
            \"id\" INTEGER PRIMARY KEY AUTOINCREMENT,
            \"title\" TEXT NOT NULL,
            \"summary\" TEXT NOT NULL DEFAULT '',
            \"cover\" TEXT NOT NULL DEFAULT '',
            \"category_id\" INTEGER NOT NULL DEFAULT 0,
            \"tags\" TEXT NOT NULL DEFAULT '',
            \"content\" TEXT NOT NULL,
            \"status\" INTEGER NOT NULL DEFAULT 0,
            \"is_top\" INTEGER NOT NULL DEFAULT 0,
            \"views\" INTEGER NOT NULL DEFAULT 0,
            \"published_at\" TEXT NULL DEFAULT NULL,
            \"created_at\" TEXT NULL DEFAULT NULL,
            \"updated_at\" TEXT NULL DEFAULT NULL
        )",
        "CREATE INDEX IF NOT EXISTS \"idx_{$p}articles_status\" ON \"{$p}articles\" (\"status\", \"published_at\")",
        "CREATE INDEX IF NOT EXISTS \"idx_{$p}articles_category\" ON \"{$p}articles\" (\"category_id\")",
        "CREATE TABLE IF NOT EXISTS \"{$p}settings\" (
            \"name\" TEXT NOT NULL PRIMARY KEY,
            \"value\" TEXT NULL,
            \"created_at\" TEXT NULL DEFAULT NULL,
            \"updated_at\" TEXT NULL DEFAULT NULL
        )",
    ];
}

function seedArticles(array $categoryMap, string $now): array
{
    $time = strtotime($now) ?: time();
    $fmt  = static fn (int $offsetDays, int $hour = 10): string => date('Y-m-d H:i:s', $time - $offsetDays * 86400 + ($hour - (int) date('H', $time)) * 3600);

    $a1 = <<<'HTML'
<p>刚接触 iOS 签名的新手，最容易被「全面签、轻松签、自签工具、企业证书」这些名词绕晕。这篇教程用最直白的方式帮你理清它们之间的关系。</p>
<h2>一、先搞清楚：为什么要签名？</h2>
<p>iOS 系统只允许安装经过 Apple 签名验证的应用。App Store 之外下载的 IPA 安装包，必须先用自己的证书或描述文件重新签名，系统才会放行安装。</p>
<h2>二、常见签名方式对比</h2>
<ul>
<li><strong>自签（个人开发者证书）</strong>：用 Apple ID 免费申请，7 天有效期，适合个人测试与学习。</li>
<li><strong>企业证书签名</strong>：由企业开发者账号签发，安装方便，但证书容易被封，稳定性一般。</li>
<li><strong>第三方签名工具（如全能签、轻松签）</strong>：把证书、描述文件、IPA 打包成手机端可操作的安装流程，适合不想折腾电脑的用户。</li>
</ul>
<h2>三、新手建议</h2>
<p>如果只是自己用一两个应用，建议先用自签工具熟悉流程；需要长期稳定使用，再考虑购买稳定的签名服务，并注意定期备份重要数据。</p>
<blockquote>提示：请只安装自己信任来源的 IPA，签名工具仅解决安装问题，不代表应用本身安全。</blockquote>
HTML;

    $a2 = <<<'HTML'
<p>很多签名工具和描述文件安装都需要先获取设备的 UDID。下面介绍两种最常用的方式。</p>
<h2>方法一：通过描述文件获取（推荐）</h2>
<ol>
<li>使用 Safari 浏览器打开签名工具提供的 UDID 获取页面。</li>
<li>点击「获取 UDID」，系统会提示下载一个描述文件。</li>
<li>前往「设置 → 已下载描述文件」，点击安装并输入锁屏密码。</li>
<li>安装完成后会自动跳回网页，页面会显示你的设备 UDID，复制保存即可。</li>
</ol>
<h2>方法二：连接电脑获取</h2>
<p>把 iPhone 连接到电脑，使用爱思助手、iMazing 等工具的设备信息页面，也可以直接看到 UDID，长按即可复制。</p>
<h2>常见问题</h2>
<ul>
<li><strong>安装描述文件有风险吗？</strong> 仅用于读取 UDID 的描述文件不会修改设备设置，获取完成后可以在「设置 → 通用 → VPN与设备管理」中移除。</li>
<li><strong>UDID 可以随便给别人吗？</strong> UDID 相当于设备的身份证，只提供给可信的签名平台，不要随意发到公开群聊。</li>
</ul>
HTML;

    $a3 = <<<'HTML'
<p>「快捷指令」是 iOS 自带的自动化工具，不需要安装任何第三方 App 就能实现很多实用功能。这里整理了 5 个几乎人人都能用上的快捷指令玩法。</p>
<h2>1. 一键打开健康码 / 付款码</h2>
<p>把常用的付款码、乘车码添加到快捷指令，并设置为轻点背面两下触发，结账时无需再翻找 App。</p>
<h2>2. 图片批量压缩</h2>
<p>利用「调整图像大小」动作，把照片压缩到指定宽度后再保存，发图不占空间。</p>
<h2>3. 每日待办自动汇总</h2>
<p>读取提醒事项中今天的任务，生成一条提醒通知，每天早上定时推送。</p>
<h2>4. 网页转 Markdown</h2>
<p>配合「获取网页内容」与「文本」动作，把收藏的文章整理成纯文本，方便导入笔记软件。</p>
<h2>5. 低电量模式自动化</h2>
<p>在「自动化」中设置电量低于 30% 时自动开启低电量模式，高于 80% 时自动关闭，延长电池使用寿命。</p>
HTML;

    $a4 = <<<'HTML'
<p>拿到 IPA 文件后，怎样安装到 iPhone 上？根据手头有没有签名证书，常见有以下几种方式。</p>
<h2>一、已有签名好的 IPA</h2>
<p>直接在 Safari 中打开安装链接，点击「安装」即可。如果提示「无法安装此应用」，通常是证书失效或设备未授权，需要重新签名。</p>
<h2>二、使用签名工具安装</h2>
<ol>
<li>在签名工具中导入你的证书和描述文件（.p12 与 .mobileprovision）。</li>
<li>选择「导入 IPA」，选中要安装的安装包。</li>
<li>点击签名并安装，等待桌面出现应用图标。</li>
</ol>
<h2>三、通过电脑侧载</h2>
<p>使用电脑端工具连接设备后，选择「IPA 签名安装」，按提示输入 Apple ID 即可完成自签安装，适合没有证书的新手。</p>
<h2>安装后提示「未受信任的开发者」怎么办？</h2>
<p>前往「设置 → 通用 → VPN与设备管理」，找到对应的开发者证书，点击「信任」即可正常打开应用。</p>
HTML;

    return [
        [
            'title'        => '新手必读：iOS 签名工具怎么选？一次讲清自签、企业签与第三方工具',
            'summary'      => '刚接触 iOS 签名总被各种名词绕晕？本文用最直白的方式讲清自签、企业证书签名和第三方签名工具的区别，帮你选到适合自己的方案。',
            'category_id'  => $categoryMap['iOS 教程'] ?? 0,
            'tags'         => 'iOS签名,新手教程,签名工具',
            'content'      => $a1,
            'status'       => 1,
            'is_top'       => 1,
            'views'        => 128,
            'published_at' => $fmt(1, 10),
            'created_at'   => $fmt(1, 10),
            'updated_at'   => $fmt(1, 10),
        ],
        [
            'title'        => '如何获取 iPhone 的 UDID？描述文件与电脑两种方法详解',
            'summary'      => '签名工具和描述文件安装都需要 UDID。本文介绍通过描述文件和电脑获取 UDID 的完整步骤，并解答描述文件是否安全的常见疑问。',
            'category_id'  => $categoryMap['iOS 教程'] ?? 0,
            'tags'         => 'UDID,描述文件,iPhone',
            'content'      => $a2,
            'status'       => 1,
            'is_top'       => 0,
            'views'        => 86,
            'published_at' => $fmt(2, 15),
            'created_at'   => $fmt(2, 15),
            'updated_at'   => $fmt(2, 15),
        ],
        [
            'title'        => '5 个超实用的 iOS 快捷指令玩法，不用装 App 也能效率翻倍',
            'summary'      => '快捷指令是 iOS 自带的自动化神器。本文整理了一键付款码、图片批量压缩、每日待办汇总等 5 个上手即用的玩法。',
            'category_id'  => $categoryMap['快捷指令'] ?? 0,
            'tags'         => '快捷指令,效率,iOS技巧',
            'content'      => $a3,
            'status'       => 1,
            'is_top'       => 0,
            'views'        => 64,
            'published_at' => $fmt(3, 9),
            'created_at'   => $fmt(3, 9),
            'updated_at'   => $fmt(3, 9),
        ],
        [
            'title'        => 'IPA 文件怎么安装到 iPhone？三种常用安装方式图文教程',
            'summary'      => '拿到 IPA 安装包却不知道怎么装？本文整理了直接安装、签名工具安装和电脑侧载三种方式，以及「未受信任的开发者」的处理方法。',
            'category_id'  => $categoryMap['签名工具'] ?? 0,
            'tags'         => 'IPA,安装教程,签名',
            'content'      => $a4,
            'status'       => 1,
            'is_top'       => 0,
            'views'        => 52,
            'published_at' => $fmt(4, 20),
            'created_at'   => $fmt(4, 20),
            'updated_at'   => $fmt(4, 20),
        ],
    ];
}
