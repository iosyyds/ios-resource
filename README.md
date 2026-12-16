# iOS 资源站

一个「**GitHub Pages 前台 + 宝塔一键部署后台**」的 iOS 资源/文章站：

- **前台**：纯静态站点（`site/`），推送即自动发布到 GitHub Pages，支持分类筛选、搜索、文章详情、深色模式、移动端适配
- **后台**：ThinkPHP 8 + Swoole（`think-swoole`），自带管理后台（文章、分类、站点设置、图片上传），一条命令部署到宝塔面板
- **接口**：RESTful JSON API，前后端完全分离

```
┌──────────────────────────┐        HTTPS / JSON        ┌────────────────────────────────────┐
│  GitHub Pages（site/）    │  ───────────────────────▶  │  宝塔服务器                         │
│  纯静态前台                │                            │  Nginx ──▶ Swoole (think-swoole)    │
│  搜索 / 分类 / 文章详情     │                            │            └─ ThinkPHP 8 + MySQL    │
└──────────────────────────┘                            │  /admin/ 管理后台   /uploads/ 图片   │
                                                        └────────────────────────────────────┘
```

## 目录结构

```
ios-resource/
├── site/                         # 前台静态站点（GitHub Pages 发布目录）
│   ├── index.html                # 首页：搜索、分类、文章列表
│   ├── article.html              # 文章详情页
│   └── assets/
│       ├── css/style.css
│       └── js/
│           ├── config.js         # ★ 填写后台 API 地址
│           ├── api.js
│           ├── demo-data.js      # 未连接后台时的演示数据
│           ├── index.js
│           └── article.js
├── server/                       # 后台（ThinkPHP 8 + Swoole）
│   ├── app/
│   │   ├── controller/api/       # 公开接口：site / categories / articles
│   │   ├── controller/api/admin/ # 后台接口：登录、文章、分类、设置、上传、统计
│   │   ├── middleware/           # CORS、后台 Token 鉴权
│   │   ├── model/                # Article / Category / Admin
│   │   └── service/              # Token 签发、站点设置
│   ├── config/swoole.php         # Swoole 配置（端口 9501、worker 数等）
│   ├── route/app.php             # 路由定义
│   ├── public/admin/index.html   # 后台管理界面（单文件，无需构建）
│   ├── scripts/install.php       # 建表 + 初始数据 + 管理员初始化（支持 MySQL / SQLite）
│   ├── database/schema.sql       # MySQL 建表 SQL（手动导入用）
│   ├── .env.example              # 环境变量示例
│   └── composer.json
├── deploy/bt-deploy.sh           # ★ 宝塔一键部署脚本
└── .github/workflows/deploy-pages.yml  # 自动发布前台到 GitHub Pages
```

---

## 一、前台：GitHub Pages 自动发布

1. 把本仓库推送到 GitHub（本仓库默认分支 `main`）。
2. 仓库 **Settings → Pages → Build and deployment → Source** 选择 **GitHub Actions**（工作流首次运行时会自动尝试开启）。
3. 推送 `site/` 下的任意改动，`.github/workflows/deploy-pages.yml` 会自动把 `site/` 发布到：
   `https://iosyyds.github.io/ios-resource/`
4. 站点默认以「演示数据」模式展示示例文章。部署完后台后，打开 `site/assets/js/config.js`：

   ```js
   window.SITE_CONFIG = {
     apiBase: 'https://api.yourdomain.com', // 改成你的后台域名（不要带 /api）
     pageSize: 9
   };
   ```

   提交并推送，前台即展示后台的真实文章。

> 前台是纯静态页面，**接口域名必须支持 HTTPS**（GitHub Pages 是 HTTPS，浏览器会拦截 HTTP 接口的混合内容）。后台部署脚本支持在宝塔为域名一键申请 SSL，见下文。

---

## 二、后台：宝塔一键部署

### 0. 服务器准备（宝塔面板）

- 已安装 **Nginx**、**MySQL 5.7 / 8.0**
- 已安装 **PHP 8.0+**（推荐 8.2），并在「软件商店 → PHP → 设置 → 安装扩展」中安装 **swoole** 扩展（同一页面确认已安装 `fileinfo`，禁用函数中不要禁用 `proc_open`、`putenv`）
- 域名（例如 `api.yourdomain.com`）已解析到服务器 IP，服务器安全组 / 防火墙放行 80、443 端口
- MySQL 数据库：脚本可尝试自动创建；如果失败，请先在宝塔「数据库」页添加数据库（默认：库名 `ios_resource`、用户 `ios_resource`，密码随部署参数或脚本自动生成）

### 1. 一键部署命令（在宝塔终端以 root 执行）

**方式 A：标准一键部署**

```bash
curl -fsSL https://raw.githubusercontent.com/iosyyds/ios-resource/main/deploy/bt-deploy.sh \
  | bash -s -- --domain api.yourdomain.com --admin-pass 'Admin@123456'
```

**方式 B：知道 MySQL root 密码，让脚本自动建库建用户**

```bash
curl -fsSL https://raw.githubusercontent.com/iosyyds/ios-resource/main/deploy/bt-deploy.sh \
  | bash -s -- --domain api.yourdomain.com --db-root-pass '你的MySQL_root密码' --admin-pass 'Admin@123456'
```

**方式 C：仓库已克隆到服务器 `/www/wwwroot/ios-resource`**

```bash
cd /www/wwwroot/ios-resource
bash deploy/bt-deploy.sh --domain api.yourdomain.com --admin-pass 'Admin@123456'
```

脚本会依次完成：

1. 自动挑选装有 `swoole` 扩展的 PHP（8.0+）
2. 安装 Composer 依赖（ThinkPHP 8 + think-swoole 4 + think-orm 3）
3. 生成 `server/.env`（随机 `APP_KEY`、数据库配置、Swoole 端口 9501）
4. 建表 + 写入默认分类、4 篇示例文章、站点设置、管理员账号
5. 注册并启动 systemd 常驻服务 `ios-resource-api`（`php think swoole`，仅监听 `127.0.0.1:9501`）
6. 写入 Nginx 反向代理配置并重载，最后自动验证接口可访问

部署完成后会输出：后台地址、管理员账号密码、前台配置步骤。

### 2. 开启 HTTPS（必须）

- **推荐流程**：先在宝塔面板「网站」添加一个 **纯静态站点**
  - 域名：`api.yourdomain.com`
  - 根目录：`/www/wwwroot/ios-resource/server/public`
  - 不要创建数据库

  然后重新执行一次部署命令（或只刷新 Nginx 配置）：

  ```bash
  bash deploy/bt-deploy.sh --domain api.yourdomain.com --patch-only
  ```

  脚本会识别到这个宝塔站点，把反向代理配置写入该站点的配置文件中（`#IOS-RESOURCE-START` 区块）。接着在宝塔面板 → 网站 → 该站点 → **SSL** → **Let's Encrypt** 一键申请证书并开启强制 HTTPS 即可。

- **或者**：自行准备好证书后执行：

  ```bash
  bash deploy/bt-deploy.sh --domain api.yourdomain.com --ssl-cert /path/fullchain.pem --ssl-key /path/privkey.pem --patch-only
  ```

> 若脚本首次部署时没找到宝塔站点，会生成独立配置文件 `/www/server/panel/vhost/nginx/ios-resource-api.conf`（可在宝塔「网站」能看到该域名，但不在面板数据库里）。按上面推荐流程操作后，脚本会改用宝塔站点自己的配置文件，之后就能在面板里正常管理 SSL。

### 3. 参数速查

执行 `bash deploy/bt-deploy.sh --help` 查看全部参数，常用参数：

| 参数 | 说明 | 默认值 |
| --- | --- | --- |
| `--domain` | 后台访问域名（必填） | — |
| `--admin-user` / `--admin-pass` | 后台管理员账号 / 密码 | `admin` / 随机生成并打印 |
| `--reset-admin` | 重置已存在管理员的密码 | — |
| `--port` | Swoole 本地监听端口（首次生成 .env 时生效） | `9501` |
| `--dir` | 部署目录 | `/www/wwwroot/ios-resource` |
| `--db-name` / `--db-user` / `--db-pass` | 数据库配置（首次生成 .env 时生效） | `ios_resource` / `ios_resource` / 随机生成 |
| `--db-root-pass` | MySQL root 密码，用于自动建库 | — |
| `--patch-only` | 只刷新 Nginx 反代配置并重载 | — |
| `--skip-nginx` / `--skip-systemd` | 跳过 Nginx / systemd | — |
| `--ssl-cert` / `--ssl-key` | 独立站点模式下启用 HTTPS 的证书与私钥 | — |

### 4. 常用运维命令

```bash
# 查看服务状态 / 重启 / 停止
systemctl status ios-resource-api
systemctl restart ios-resource-api
systemctl stop ios-resource-api

# 查看日志
journalctl -u ios-resource-api -n 100 --no-pager
tail -n 100 /www/wwwroot/ios-resource/server/runtime/swoole.log
tail -n 100 /www/wwwroot/ios-resource/server/runtime/log/$(date +%Y%m)/$(date +%d).log

# 更新代码并重启
cd /www/wwwroot/ios-resource
git pull
cd server && composer install --no-dev --optimize-autoloader && cd ..
bash deploy/bt-deploy.sh --domain api.yourdomain.com --no-pull --reset-admin   # 可省略 --reset-admin
```

> 修改 `.env`（如数据库密码、端口）后需要 `systemctl restart ios-resource-api`。

---

## 三、后台使用

后台地址：`https://api.yourdomain.com/admin/`

- **仪表盘**：已发布 / 草稿数量、分类数、累计浏览量、最近更新文章
- **文章管理**：搜索、状态筛选、分类筛选、编辑、删除、置顶
- **写文章**：标题、正文（支持 HTML，如 `<h2>` `<p>` `<ul>` `<img>` `<blockquote>` `<pre><code>`）、摘要（留空自动截取）、分类、标签（最多 6 个）、发布时间、封面图上传（jpg/png/gif/webp ≤ 5MB）、立即发布 / 存为草稿
- **分类管理**：新增、改名、排序、删除（分类下有文章时禁止删除）
- **站点设置**：站点名称、描述、关键词、公告、页脚版权、GitHub 链接、ICP 备案号、联系方式（保存后前台刷新即生效）
- **账号安全**：修改登录密码

---

## 四、接口文档

统一响应格式：`{"code":0,"msg":"ok","data":{...}}`，`code != 0` 表示失败。

### 公开接口

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `/api/site` | 站点信息（站点名称、描述、公告、备案号等） |
| GET | `/api/categories` | 分类列表（含已发布文章数） |
| GET | `/api/articles?page=1&limit=12&category=&keyword=` | 已发布文章列表（分页、分类、关键词搜索） |
| GET | `/api/articles/:id` | 文章详情（自动 +1 浏览量） |

### 后台接口（需要请求头 `Authorization: Bearer <token>`）

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `/api/admin/login` | 登录（`username`、`password`），返回 7 天有效 token |
| GET | `/api/admin/me` | 当前管理员信息 |
| POST | `/api/admin/password` | 修改密码（`old_password`、`new_password`） |
| GET | `/api/admin/dashboard` | 仪表盘统计 |
| GET | `/api/admin/articles?page=&limit=&keyword=&status=&category=` | 文章列表（含草稿） |
| GET | `/api/admin/articles/:id` | 文章详情（编辑用） |
| POST | `/api/admin/articles` | 新建文章 |
| POST | `/api/admin/articles/:id` | 更新文章 |
| DELETE | `/api/admin/articles/:id` | 删除文章 |
| GET / POST / DELETE | `/api/admin/categories[/:id]` | 分类管理 |
| GET / POST | `/api/admin/settings` | 站点设置 |
| POST | `/api/admin/upload` | 上传图片（multipart 字段名 `file`） |

---

## 五、本地开发调试

不依赖宝塔 / MySQL 也可以用 SQLite 跑起来：

```bash
cd server
cp .env.example .env
# 修改 .env：DB_CONNECTION = sqlite  DB_DATABASE = /绝对路径/server/runtime/database.sqlite
composer install
php scripts/install.php --admin-user=admin --admin-pass=admin123456
php think run --host 127.0.0.1 --port 8000   # 或 php think swoole（需 swoole 扩展）
```

另开一个终端预览前台：

```bash
cd site && python3 -m http.server 8080
# 浏览器访问 http://127.0.0.1:8080；如需联调真实接口，把 config.js 的 apiBase 改为 http://127.0.0.1:8000
```

---

## 六、常见问题

**1. 前台一片空白 / 还是演示文章？**
检查 `site/assets/js/config.js` 的 `apiBase` 是否改成了后台域名；打开浏览器控制台看接口请求是否被拦截（HTTPS 页面请求 HTTP 接口会被拦截）。

**2. 部署脚本提示找不到 swoole？**
宝塔面板 → 软件商店 → PHP 8.2 → 设置 → 安装扩展 → 找到 **swoole** 安装；安装后重新执行部署命令。

**3. 数据库连接失败？**
先在宝塔「数据库」页创建数据库和用户（或提供 `--db-root-pass` 让脚本自动建库），确认 `server/.env` 中 `DB_HOST / DB_NAME / DB_USER / DB_PASS` 正确后重跑脚本。

**4. 后台上传图片成功但前台不显示？**
封面地址保存的是相对路径 `/uploads/xxxx.png`，前台会自动拼接 API 域名；请确认 HTTPS 下 `https://api.yourdomain.com/uploads/...` 可直接打开（Nginx 的 `location ^~ /uploads/` 已由脚本配置）。

**5. 如何在宝塔面板管理这个站点 / 申请 SSL？**
见「二、2. 开启 HTTPS」：先添加纯静态站点（根目录 `server/public`），再执行 `--patch-only`，脚本会把反向代理写入该站点配置，之后可在面板里正常申请证书、改配置。

**6. 更新了后台代码怎么生效？**
`git pull` 后执行 `systemctl restart ios-resource-api`（或 `php think swoole` 重载）。前台改动推送后由 GitHub Actions 自动发布。

---

## 七、安全说明

- `.env`、`vendor/`、`runtime/`、上传目录内容不会提交到 Git（见 `.gitignore`）
- 后台密码使用 PHP `password_hash`（bcrypt）存储；登录 Token 使用 HMAC-SHA256 签名，默认有效期 7 天；连续 5 次密码错误锁定 10 分钟
- 生产环境 `APP_DEBUG = false`；建议在部署后立即修改管理员密码
- 文章正文按「可信管理员输入的 HTML」处理，请仅授权可信人员使用后台；前台输出前已做基本转义，但正文内的 HTML 会原样渲染
- 数据库、`.env` 不要提交到公开仓库；Swoole 只监听 `127.0.0.1`，由 Nginx 对外提供服务
