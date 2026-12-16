#!/usr/bin/env bash
# =============================================================================
#  iOS 资源网 · 宝塔面板一键部署脚本
#
#  功能：
#    1. 自动检测/安装依赖（ThinkPHP 8 + think-swoole）
#    2. 生成 .env（APP_KEY / 数据库 / Swoole 端口）
#    3. 初始化数据库（建表 + 默认分类 + 示例文章 + 管理员账号）
#    4. 注册 systemd 常驻服务：php think swoole
#    5. 自动写入 Nginx 反向代理配置（兼容宝塔站点与 SSL）
#
#  快速开始（宝塔终端以 root 执行）：
#    curl -fsSL https://raw.githubusercontent.com/iosyyds/ios-resource/main/deploy/bt-deploy.sh \
#      | bash -s -- --domain api.yourdomain.com --admin-pass 'YourPassword123'
#
#  也可以先把仓库克隆到服务器后执行：bash deploy/bt-deploy.sh --domain api.yourdomain.com
#
#  全部参数：bash deploy/bt-deploy.sh --help
# =============================================================================

set -euo pipefail

APP_NAME="ios-resource"
DEFAULT_DIR="/www/wwwroot/ios-resource"
DEFAULT_REPO="https://github.com/iosyyds/ios-resource.git"

DOMAIN=""
PORT="9501"
APP_DIR="$DEFAULT_DIR"
REPO_URL="$DEFAULT_REPO"
BRANCH="main"
DB_HOST="127.0.0.1"
DB_PORT="3306"
DB_NAME="ios_resource"
DB_USER="ios_resource"
DB_PASS=""
DB_ROOT_PASS=""
DB_PREFIX="ir_"
ADMIN_USER="admin"
ADMIN_PASS=""
RESET_ADMIN=0
PHP_BIN=""
SKIP_NGINX=0
SKIP_SYSTEMD=0
NO_PULL=0
SSL_CERT=""
SSL_KEY=""
PATCH_ONLY=0

# ------------------------------ 输出颜色 ------------------------------
if [ -t 1 ]; then
  C_RED=$'\033[31m'; C_GREEN=$'\033[32m'; C_YELLOW=$'\033[33m'; C_BLUE=$'\033[36m'; C_BOLD=$'\033[1m'; C_NC=$'\033[0m'
else
  C_RED=""; C_GREEN=""; C_YELLOW=""; C_BLUE=""; C_BOLD=""; C_NC=""
fi
info() { echo "${C_BLUE}[信息]${C_NC} $*"; }
ok()   { echo "${C_GREEN}[成功]${C_NC} $*"; }
warn() { echo "${C_YELLOW}[提示]${C_NC} $*"; }
fail() { echo "${C_RED}[错误]${C_NC} $*" >&2; exit 1; }

usage() {
  cat <<'EOF'
iOS 资源网 · 宝塔一键部署脚本

用法：
  bash deploy/bt-deploy.sh --domain api.yourdomain.com [参数...]

常用参数：
  --domain <域名>          必填（跳过 Nginx 时可不填）。API 与后台使用的域名，如 api.yourdomain.com
  --port <端口>            Swoole 监听端口，默认 9501（仅本机监听，由 Nginx 反代）
  --dir <目录>             项目部署目录，默认 /www/wwwroot/ios-resource
  --repo <仓库地址>        仓库地址，默认 https://github.com/iosyyds/ios-resource.git
  --branch <分支>          分支，默认 main
  --php <php路径>          指定 PHP 可执行文件，默认自动挑选已安装 swoole 扩展的 PHP（8.0+）
  --db-host <主机>         MySQL 主机，默认 127.0.0.1
  --db-port <端口>         MySQL 端口，默认 3306
  --db-name <库名>         数据库名，默认 ios_resource
  --db-user <用户>         数据库用户，默认 ios_resource
  --db-pass <密码>         数据库密码，留空则首次部署自动生成
  --db-root-pass <密码>    MySQL root 密码（可选，用于自动创建数据库和用户）
  --db-prefix <前缀>       数据表前缀，默认 ir_
  --admin-user <账号>      后台管理员账号，默认 admin
  --admin-pass <密码>      后台管理员密码，留空则首次部署自动生成
  --reset-admin            重置已存在管理员账号的密码为 --admin-pass
  --ssl-cert <证书路径>     可选：独立站点模式下启用 HTTPS 的证书文件（fullchain.pem）
  --ssl-key <私钥路径>      可选：独立站点模式下启用 HTTPS 的私钥文件（privkey.pem）
  --skip-nginx             跳过 Nginx 配置
  --skip-systemd           跳过 systemd 服务（仅初始化项目与数据库）
  --no-pull                不自动拉取最新代码
  --patch-only             只重新写入 Nginx 反代配置并重载，不改代码/数据库/服务
  -h, --help               显示本帮助

示例：
  1) 标准一键部署（首次）：
     bash deploy/bt-deploy.sh --domain api.yourdomain.com --admin-pass 'Abc12345678'
  2) 数据库还没建，但知道宝塔 MySQL root 密码，自动建库建用户：
     bash deploy/bt-deploy.sh --domain api.yourdomain.com --db-root-pass 'root密码' --admin-pass 'Abc12345678'
  3) 已在宝塔面板为本域名创建了纯静态站点（根目录填 server/public），再执行本脚本：
     脚本会自动识别该站点配置并写入反向代理，之后可直接在宝塔面板申请 SSL。
EOF
}

# ------------------------------ 参数解析 ------------------------------
need_val() { [ "$#" -ge 2 ] || fail "参数 $1 缺少取值"; }

while [ "$#" -gt 0 ]; do
  case "$1" in
    --domain)       need_val "$@"; DOMAIN="$2"; shift 2 ;;
    --domain=*)     DOMAIN="${1#*=}"; shift ;;
    --port)         need_val "$@"; PORT="$2"; shift 2 ;;
    --port=*)       PORT="${1#*=}"; shift ;;
    --dir)          need_val "$@"; APP_DIR="$2"; shift 2 ;;
    --dir=*)        APP_DIR="${1#*=}"; shift ;;
    --repo)         need_val "$@"; REPO_URL="$2"; shift 2 ;;
    --repo=*)       REPO_URL="${1#*=}"; shift ;;
    --branch)       need_val "$@"; BRANCH="$2"; shift 2 ;;
    --branch=*)     BRANCH="${1#*=}"; shift ;;
    --php)          need_val "$@"; PHP_BIN="$2"; shift 2 ;;
    --php=*)        PHP_BIN="${1#*=}"; shift ;;
    --db-host)      need_val "$@"; DB_HOST="$2"; shift 2 ;;
    --db-host=*)    DB_HOST="${1#*=}"; shift ;;
    --db-port)      need_val "$@"; DB_PORT="$2"; shift 2 ;;
    --db-port=*)    DB_PORT="${1#*=}"; shift ;;
    --db-name)      need_val "$@"; DB_NAME="$2"; shift 2 ;;
    --db-name=*)    DB_NAME="${1#*=}"; shift ;;
    --db-user)      need_val "$@"; DB_USER="$2"; shift 2 ;;
    --db-user=*)    DB_USER="${1#*=}"; shift ;;
    --db-pass)      need_val "$@"; DB_PASS="$2"; shift 2 ;;
    --db-pass=*)    DB_PASS="${1#*=}"; shift ;;
    --db-root-pass) need_val "$@"; DB_ROOT_PASS="$2"; shift 2 ;;
    --db-root-pass=*) DB_ROOT_PASS="${1#*=}"; shift ;;
    --db-prefix)    need_val "$@"; DB_PREFIX="$2"; shift 2 ;;
    --db-prefix=*)  DB_PREFIX="${1#*=}"; shift ;;
    --admin-user)   need_val "$@"; ADMIN_USER="$2"; shift 2 ;;
    --admin-user=*) ADMIN_USER="${1#*=}"; shift ;;
    --admin-pass)   need_val "$@"; ADMIN_PASS="$2"; shift 2 ;;
    --admin-pass=*) ADMIN_PASS="${1#*=}"; shift ;;
    --reset-admin)  RESET_ADMIN=1; shift ;;
    --ssl-cert)     need_val "$@"; SSL_CERT="$2"; shift 2 ;;
    --ssl-cert=*)   SSL_CERT="${1#*=}"; shift ;;
    --ssl-key)      need_val "$@"; SSL_KEY="$2"; shift 2 ;;
    --ssl-key=*)    SSL_KEY="${1#*=}"; shift ;;
    --skip-nginx)   SKIP_NGINX=1; shift ;;
    --skip-systemd) SKIP_SYSTEMD=1; shift ;;
    --no-pull)      NO_PULL=1; shift ;;
    --patch-only)   PATCH_ONLY=1; shift ;;
    -h|--help)      usage; exit 0 ;;
    *)              fail "未知参数：$1（使用 --help 查看用法）" ;;
  esac
done

# ------------------------------ 基础校验 ------------------------------
[ "$(id -u)" -eq 0 ] || fail "请使用 root 身份运行本脚本（宝塔终端默认即为 root）。"

if ! [[ "$PORT" =~ ^[0-9]+$ ]] || [ "$PORT" -lt 1 ] || [ "$PORT" -gt 65535 ]; then
  fail "--port 必须是 1-65535 的数字"
fi
if ! [[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ ]] || ! [[ "$DB_USER" =~ ^[A-Za-z0-9_]+$ ]] || ! [[ "$DB_PREFIX" =~ ^[A-Za-z0-9_]+$ ]]; then
  fail "数据库名 / 用户名 / 表前缀只允许字母、数字和下划线"
fi
if [ "$SKIP_NGINX" -eq 0 ] && [ -z "$DOMAIN" ]; then
  fail "请通过 --domain 指定后台访问域名，例如：bash deploy/bt-deploy.sh --domain api.yourdomain.com"
fi
if [ -n "$DOMAIN" ] && ! [[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]]; then
  fail "--domain 格式不正确，只需填写域名，例如 api.yourdomain.com（不要带 http:// 或路径）"
fi
if [ -n "$SSL_CERT" ] || [ -n "$SSL_KEY" ]; then
  [ -n "$SSL_CERT" ] && [ -n "$SSL_KEY" ] || fail "--ssl-cert 与 --ssl-key 必须同时提供"
  [ -f "$SSL_CERT" ] || fail "证书文件不存在：$SSL_CERT"
  [ -f "$SSL_KEY" ] || fail "私钥文件不存在：$SSL_KEY"
fi

gen_pass() {
  local length="${1:-16}" chars='ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789' out="" i idx
  for ((i = 0; i < length; i++)); do
    idx=$((RANDOM % ${#chars}))
    out+="${chars:$idx:1}"
  done
  echo "$out"
}
gen_hex() {
  if command -v openssl >/dev/null 2>&1; then openssl rand -hex "${1:-24}"; else head -c "${1:-24}" /dev/urandom | od -An -tx1 | tr -d ' \n'; fi
}

# ------------------------------ 定位 / 拉取代码 ------------------------------
SCRIPT_DIR=""
if [ -n "${BASH_SOURCE[0]:-}" ] && [ -f "${BASH_SOURCE[0]}" ]; then
  SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
fi

if [ "$PATCH_ONLY" -eq 0 ]; then
  if [ -n "$SCRIPT_DIR" ] && [ -f "$SCRIPT_DIR/../server/composer.json" ]; then
    APP_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
    info "使用当前仓库目录：$APP_DIR"
  elif [ ! -f "$APP_DIR/server/composer.json" ]; then
    info "未检测到项目代码，正在克隆仓库：$REPO_URL（分支 $BRANCH）"
    command -v git >/dev/null 2>&1 || fail "未找到 git，请先在宝塔面板安装 git 或手动上传项目到 $APP_DIR"
    if [ -d "$APP_DIR" ] && [ -n "$(ls -A "$APP_DIR" 2>/dev/null)" ]; then
      fail "目录 $APP_DIR 已存在且非空，请先清空或通过 --dir 指定其他目录"
    fi
    mkdir -p "$(dirname "$APP_DIR")"
    git clone --depth 1 -b "$BRANCH" "$REPO_URL" "$APP_DIR" || fail "仓库克隆失败，请检查网络或仓库地址"
  else
    info "检测到已有项目目录：$APP_DIR"
  fi

  if [ "$NO_PULL" -eq 0 ] && [ -d "$APP_DIR/.git" ]; then
    info "拉取最新代码（分支 $BRANCH）…"
    if git -C "$APP_DIR" fetch --depth 1 origin "$BRANCH" >/dev/null 2>&1 && git -C "$APP_DIR" checkout -q -B "$BRANCH" "origin/$BRANCH" >/dev/null 2>&1; then
      ok "代码已更新到最新"
    else
      warn "代码拉取失败（可能是网络或本地改动冲突），继续使用当前目录代码"
    fi
  fi
else
  # patch-only 模式：没有本地仓库时仍需代码目录（用于读取路径）
  if [ ! -f "$APP_DIR/server/composer.json" ]; then
    if [ -n "$SCRIPT_DIR" ] && [ -f "$SCRIPT_DIR/../server/composer.json" ]; then
      APP_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
    else
      fail "找不到项目目录 $APP_DIR，请先完成一次完整部署"
    fi
  fi
fi

SERVER_DIR="$APP_DIR/server"
[ -f "$SERVER_DIR/composer.json" ] || fail "项目结构不完整：缺少 $SERVER_DIR/composer.json"

# ------------------------------ 选择 PHP（需 swoole 扩展） ------------------------------
php_check() {
  # 返回 0=完全可用；1=版本满足但缺扩展；2=版本太低或不可执行
  local bin="$1"
  [ -x "$bin" ] || return 2
  "$bin" -r 'exit(version_compare(PHP_VERSION, "8.0.0", ">=") ? 0 : 1);' >/dev/null 2>&1 || return 2
  local out
  out="$("$bin" -r '
    $miss = [];
    foreach (["swoole", "pdo_mysql", "mbstring", "openssl", "fileinfo", "curl"] as $ext) {
      if (!extension_loaded($ext)) $miss[] = $ext;
    }
    if (extension_loaded("swoole") && (!defined("SWOOLE_VERSION") || version_compare(SWOOLE_VERSION, "4.6.0", "<"))) $miss[] = "swoole>=4.6";
    echo implode(",", $miss);
  ' 2>/dev/null)" || return 1
  [ -z "$out" ]
}

PHP_CANDIDATES=()
if [ -n "$PHP_BIN" ]; then
  PHP_CANDIDATES=("$PHP_BIN")
else
  while IFS= read -r p; do
    if [ -n "$p" ]; then PHP_CANDIDATES+=("$p"); fi
  done < <(ls -1d /www/server/php/*/bin/php 2>/dev/null | sort -Vr || true)
  for name in php php8.4 php8.3 php8.2 php8.1 php8.0; do
    p="$(command -v "$name" 2>/dev/null || true)"
    if [ -n "$p" ]; then PHP_CANDIDATES+=("$p"); fi
  done
fi

if [ "$PATCH_ONLY" -eq 0 ]; then
  PICKED=""
  for p in "${PHP_CANDIDATES[@]}"; do
    if php_check "$p"; then PICKED="$p"; break; fi
  done
  if [ -z "$PICKED" ]; then
    echo "" >&2
    echo "未找到满足要求的 PHP（需要 PHP 8.0+，并安装 swoole、pdo_mysql、mbstring、openssl、fileinfo、curl 扩展）。" >&2
    for p in "${PHP_CANDIDATES[@]}"; do
      [ -x "$p" ] || continue
      echo "  检测到：$p → PHP $("$p" -r 'echo PHP_VERSION;' 2>/dev/null)" >&2
    done
    cat >&2 <<'EOF'

请在宝塔面板中按以下步骤操作后重新运行本脚本：
  1. 软件商店 → 找到 PHP 8.2（或 8.1 / 8.3）→ 设置 → 安装扩展 → 安装 swoole
  2. 同一页面「安装扩展」确认已安装 fileinfo；「禁用函数」中不要禁用 proc_open、putenv
  3. 也可以在命令行安装：/www/server/php/82/bin/pecl install swoole（或用宝塔面板安装）
EOF
    exit 1
  fi
  PHP_BIN="$PICKED"
  PHP_VER_STR="$("$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null)"
  SWOOLE_VER_STR="$("$PHP_BIN" -r 'echo defined("SWOOLE_VERSION") ? SWOOLE_VERSION : "unknown";' 2>/dev/null)"
  info "使用 PHP：$PHP_BIN（PHP $PHP_VER_STR，Swoole $SWOOLE_VER_STR）"
else
  # patch-only 模式只需要任意 PHP 8 处理配置文件
  for p in "${PHP_CANDIDATES[@]}"; do
    if [ -x "$p" ] && "$p" -r 'exit(version_compare(PHP_VERSION, "8.0.0", ">=") ? 0 : 1);' >/dev/null 2>&1; then PHP_BIN="$p"; break; fi
  done
  [ -n "$PHP_BIN" ] || PHP_BIN="$(command -v php || true)"
fi

# ------------------------------ 安装依赖 / 初始化（非 patch-only） ------------------------------
ADMIN_PASS_FINAL=""
ENV_FILE="$SERVER_DIR/.env"

env_quote() { local v="${1//\\/\\\\}"; v="${v//\"/\\\"}"; printf '"%s"' "$v"; }

env_get() {
  # env_get KEY FILE
  [ -f "$2" ] || return 0
  local line
  line="$(grep -E "^[[:space:]]*$1[[:space:]]*=" "$2" | tail -n 1 || true)"
  [ -n "$line" ] || return 0
  local v="${line#*=}"
  v="$(echo "$v" | sed -E 's/^[[:space:]]+//; s/[[:space:]]+$//')"
  v="${v#\"}"; v="${v%\"}"; v="${v#\'}"; v="${v%\'}"
  printf '%s' "$v"
}

run_install() {
  local args=(--admin-user="$ADMIN_USER")
  if [ -n "$ADMIN_PASS" ]; then args+=(--admin-pass="$ADMIN_PASS"); fi
  if [ "$RESET_ADMIN" -eq 1 ]; then args+=(--reset-admin); fi
  local out
  if ! out="$("$PHP_BIN" "$SERVER_DIR/scripts/install.php" "${args[@]}" 2>&1)"; then
    echo "$out" >&2
    return 1
  fi
  echo "$out"
  local generated
  generated="$(echo "$out" | grep -E '^后台密码：' | head -n 1 | sed 's/^后台密码：//' || true)"
  if [ -n "$ADMIN_PASS" ]; then
    ADMIN_PASS_FINAL="$ADMIN_PASS"
  elif [ -n "$generated" ]; then
    ADMIN_PASS_FINAL="$generated"
  fi
}

if [ "$PATCH_ONLY" -eq 0 ]; then
  # ---- Composer ----
  COMPOSER_PHAR=""
  if command -v composer >/dev/null 2>&1; then
    COMPOSER_PHAR="$(command -v composer)"
  elif [ -f /usr/local/bin/composer.phar ]; then
    COMPOSER_PHAR="/usr/local/bin/composer.phar"
  else
    info "未检测到 Composer，正在下载 composer.phar（阿里云镜像）…"
    COMPOSER_PHAR="/usr/local/bin/composer.phar"
    if ! curl -fsSL --connect-timeout 15 -m 120 -o "$COMPOSER_PHAR" https://mirrors.aliyun.com/composer/composer.phar; then
      rm -f "$COMPOSER_PHAR"
      COMPOSER_PHAR="/tmp/composer.phar"
      curl -fsSL --connect-timeout 15 -m 120 -o "$COMPOSER_PHAR" https://getcomposer.org/download/latest-stable/composer.phar \
        || fail "Composer 下载失败，请检查服务器网络后重试"
    fi
    chmod +x "$COMPOSER_PHAR"
  fi

  info "安装 PHP 依赖（ThinkPHP 8 + think-swoole）…"
  "$PHP_BIN" "$COMPOSER_PHAR" config -g repo.packagist composer https://mirrors.aliyun.com/composer/ >/dev/null 2>&1 || true
  COMPOSER_ALLOW_SUPERUSER=1 "$PHP_BIN" "$COMPOSER_PHAR" install \
    --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    --working-dir="$SERVER_DIR" || fail "Composer 依赖安装失败，请检查网络后重试"

  # ---- .env ----
  if [ ! -f "$ENV_FILE" ]; then
    [ -n "$DB_PASS" ] || DB_PASS="$(gen_pass 20)"
    local_app_key="$(gen_hex 24)"
    cat > "$ENV_FILE" <<EOF
APP_DEBUG = false
APP_KEY = "$local_app_key"
DB_CONNECTION = mysql
DB_HOST = $DB_HOST
DB_PORT = $DB_PORT
DB_NAME = $DB_NAME
DB_USER = $DB_USER
DB_PASS = $(env_quote "$DB_PASS")
DB_PREFIX = $DB_PREFIX
SWOOLE_HOST = 127.0.0.1
SWOOLE_PORT = $PORT
SWOOLE_WORKER_NUM = 2
EOF
    chmod 600 "$ENV_FILE"
    ok "已生成 $ENV_FILE"
  else
    info "检测到已有 .env，沿用其中的数据库与端口配置"
    DB_HOST="$(env_get DB_HOST "$ENV_FILE")"; DB_HOST="${DB_HOST:-127.0.0.1}"
    DB_PORT="$(env_get DB_PORT "$ENV_FILE")"; DB_PORT="${DB_PORT:-3306}"
    DB_NAME="$(env_get DB_NAME "$ENV_FILE")"; DB_NAME="${DB_NAME:-ios_resource}"
    DB_USER="$(env_get DB_USER "$ENV_FILE")"; DB_USER="${DB_USER:-ios_resource}"
    DB_PASS="$(env_get DB_PASS "$ENV_FILE")"
    DB_PREFIX="$(env_get DB_PREFIX "$ENV_FILE")"; DB_PREFIX="${DB_PREFIX:-ir_}"
    PORT="$(env_get SWOOLE_PORT "$ENV_FILE")"; PORT="${PORT:-9501}"
  fi

  # ---- 数据库：如尚未建库则尝试用 root 自动创建 ----
  db_connectable() {
    "$PHP_BIN" -r '
      $e = parse_ini_file($argv[1]);
      try {
        new PDO("mysql:host=" . $e["DB_HOST"] . ";port=" . $e["DB_PORT"] . ";dbname=" . $e["DB_NAME"] . ";charset=utf8mb4", $e["DB_USER"], $e["DB_PASS"], [PDO::ATTR_TIMEOUT => 4]);
        exit(0);
      } catch (Throwable $ex) { exit(1); }
    ' "$ENV_FILE" >/dev/null 2>&1
  }

  if ! db_connectable; then
    MYSQL_BIN="$(command -v mysql || true)"
    [ -n "$MYSQL_BIN" ] || MYSQL_BIN="/www/server/mysql/bin/mysql"
    SAFE_PASS=1
    [[ "$DB_PASS" =~ ^[A-Za-z0-9_@#%^+=.,:-]+$ ]] || SAFE_PASS=0
    if [ -x "$MYSQL_BIN" ] && [ "$SAFE_PASS" -eq 1 ]; then
      info "数据库暂不可连接，尝试自动创建数据库与用户…"
      mysql_root() {
        if [ -n "$DB_ROOT_PASS" ]; then
          "$MYSQL_BIN" -uroot -p"$DB_ROOT_PASS" -e "$1" >/dev/null 2>&1
        else
          "$MYSQL_BIN" -uroot -e "$1" >/dev/null 2>&1
        fi
      }
      if mysql_root "SELECT 1"; then
        mysql_root "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || true
        mysql_root "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS'" || true
        mysql_root "CREATE USER IF NOT EXISTS '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASS'" || true
        mysql_root "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'" || true
        mysql_root "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'127.0.0.1'" || true
        mysql_root "FLUSH PRIVILEGES" || true
        ok "数据库与用户已创建"
      else
        warn "无法使用 root 自动建库（未提供 --db-root-pass 或密码不正确）"
      fi
    fi
  fi

  info "初始化数据表、示例数据与管理员账号…"
  rm -rf "$SERVER_DIR/runtime/cache"/* 2>/dev/null || true
  run_install || fail "数据初始化失败：请先在宝塔面板『数据库』中添加数据库 ${C_BOLD}$DB_NAME${C_NC}（用户 $DB_USER），或使用 --db-root-pass 传入 MySQL root 密码后重试。"

  # ---- 目录权限 ----
  RUN_USER="www"
  RUN_GROUP="www"
  if ! id www >/dev/null 2>&1; then
    if id www-data >/dev/null 2>&1; then RUN_USER="www-data"; RUN_GROUP="www-data"; else RUN_USER="root"; RUN_GROUP="root"; fi
  else
    RUN_GROUP="$(id -gn www)"
  fi
  mkdir -p "$SERVER_DIR/runtime" "$SERVER_DIR/public/uploads"
  chown -R "$RUN_USER:$RUN_GROUP" "$SERVER_DIR/runtime" "$SERVER_DIR/public/uploads" "$ENV_FILE" 2>/dev/null || true
  chmod -R 775 "$SERVER_DIR/runtime" "$SERVER_DIR/public/uploads" 2>/dev/null || true
  ok "目录权限已设置（运行用户：$RUN_USER）"
fi

if [ "$PATCH_ONLY" -eq 1 ] && [ -f "$ENV_FILE" ]; then
  PORT="$(env_get SWOOLE_PORT "$ENV_FILE")"; PORT="${PORT:-9501}"
fi

# ------------------------------ systemd 服务 ------------------------------
SERVICE_NAME="${APP_NAME}-api"

if [ "$PATCH_ONLY" -eq 0 ] && [ "$SKIP_SYSTEMD" -eq 0 ]; then
  if command -v systemctl >/dev/null 2>&1 && [ -d /run/systemd/system ]; then
    # 重新读取 .env 中的端口（已有 .env 场景）
    PORT="$(env_get SWOOLE_PORT "$ENV_FILE")"; PORT="${PORT:-9501}"
    RUN_USER="www"
    if id www >/dev/null 2>&1; then RUN_USER="www"; elif id www-data >/dev/null 2>&1; then RUN_USER="www-data"; else RUN_USER="root"; fi
    RUN_GROUP="$(id -gn "$RUN_USER" 2>/dev/null || echo "$RUN_USER")"
    UNIT_FILE="/etc/systemd/system/${SERVICE_NAME}.service"
    cat > "$UNIT_FILE" <<EOF
[Unit]
Description=iOS Resource API (ThinkPHP 8 + Swoole)
After=network.target mysql.service mysqld.service

[Service]
Type=simple
User=$RUN_USER
Group=$RUN_GROUP
WorkingDirectory=$SERVER_DIR
ExecStart=$PHP_BIN think swoole
Restart=always
RestartSec=3
LimitNOFILE=65535

[Install]
WantedBy=multi-user.target
EOF
    systemctl daemon-reload
    systemctl enable "$SERVICE_NAME" >/dev/null 2>&1 || true
    if ! systemctl restart "$SERVICE_NAME"; then
      journalctl -u "$SERVICE_NAME" -n 30 --no-pager >&2 || true
      fail "Swoole 服务启动失败（systemctl restart 返回错误）"
    fi
    info "等待 Swoole 服务就绪…"
    READY=0
    for _ in 1 2 3 4 5 6 7 8; do
      sleep 1
      if curl -fsS -m 3 "http://127.0.0.1:$PORT/" 2>/dev/null | grep -q '"code":0'; then READY=1; break; fi
    done
    if [ "$READY" -ne 1 ]; then
      echo "---------- journalctl -u $SERVICE_NAME -n 30 ----------" >&2
      journalctl -u "$SERVICE_NAME" -n 30 --no-pager >&2 || true
      echo "-------------------------------------------------------" >&2
      echo "也可查看 Swoole 日志：tail -n 80 $SERVER_DIR/runtime/swoole.log" >&2
      fail "Swoole 服务未能正常启动（常见原因：端口 $PORT 被占用、PHP 扩展缺失、runtime 目录权限不足）"
    fi
    ok "Swoole 服务已启动：$SERVICE_NAME（监听 127.0.0.1:$PORT，用户 $RUN_USER）"
  else
    warn "系统未使用 systemd，尝试以 nohup 方式后台启动 Swoole…"
    PORT="$(env_get SWOOLE_PORT "$ENV_FILE")"; PORT="${PORT:-9501}"
    mkdir -p "$SERVER_DIR/runtime"
    if [ -f "$SERVER_DIR/runtime/swoole.pid" ] && kill -0 "$(cat "$SERVER_DIR/runtime/swoole.pid" 2>/dev/null || echo 0)" 2>/dev/null; then
      kill "$(cat "$SERVER_DIR/runtime/swoole.pid")" 2>/dev/null || true; sleep 1
    fi
    (cd "$SERVER_DIR" && nohup "$PHP_BIN" think swoole >> runtime/swoole-console.log 2>&1 &)
    sleep 3
    if curl -fsS -m 3 "http://127.0.0.1:$PORT/" 2>/dev/null | grep -q '"code":0'; then
      ok "Swoole 已后台启动（nohup），日志：$SERVER_DIR/runtime/swoole-console.log"
    else
      fail "Swoole 启动失败，请查看 $SERVER_DIR/runtime/log 与 swoole-console.log"
    fi
  fi
fi

# ------------------------------ Nginx 反向代理 ------------------------------
NGINX_MODE="skipped"   # skipped | standalone | patched
NGINX_TARGET=""
NGINX_BAK=""

setup_nginx() {
  [ "$SKIP_NGINX" -eq 0 ] || { warn "已跳过 Nginx 配置（--skip-nginx）"; return 0; }

  local nginx_bin=""
  local b
  for b in /www/server/nginx/sbin/nginx "$(command -v nginx 2>/dev/null || true)"; do
    if [ -n "$b" ] && [ -x "$b" ]; then nginx_bin="$b"; break; fi
  done
  [ -n "$nginx_bin" ] || { warn "未找到 Nginx，跳过站点配置。请自行将域名 $DOMAIN 反向代理到 http://127.0.0.1:$PORT"; return 0; }

  local vhost_dir="/www/server/panel/vhost/nginx"
  local is_baota=1
  [ -d "$vhost_dir" ] || { vhost_dir="/etc/nginx/conf.d"; is_baota=0; }
  mkdir -p "$vhost_dir"

  local public_dir="$SERVER_DIR/public"
  local block_file
  block_file="$(mktemp)"

  cat > "$block_file" <<EOF
    #IOS-RESOURCE-START（由 ios-resource 部署脚本自动维护，请勿手动修改本段）
    location ^~ /admin/ {
        alias $public_dir/admin/;
        index index.html;
        try_files \$uri \$uri/ /admin/index.html;
    }
    location ^~ /uploads/ {
        alias $public_dir/uploads/;
        expires 30d;
        access_log off;
    }
    location / {
        proxy_pass http://127.0.0.1:$PORT;
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_read_timeout 60s;
        proxy_send_timeout 60s;
        proxy_connect_timeout 10s;
    }
    #IOS-RESOURCE-END
EOF

  reload_nginx() {
    if [ -x /etc/init.d/nginx ]; then
      /etc/init.d/nginx reload >/dev/null 2>&1 && return 0
    fi
    "$nginx_bin" -s reload >/dev/null 2>&1 && return 0
    systemctl reload nginx >/dev/null 2>&1 && return 0
    return 1
  }

  local baota_site_conf="$vhost_dir/$DOMAIN.conf"
  if [ "$is_baota" -eq 1 ] && [ -f "$baota_site_conf" ]; then
    # ---------- 模式 A：站点已在宝塔面板创建，写入/更新反代配置段 ----------
    NGINX_MODE="patched"
    NGINX_TARGET="$baota_site_conf"
    NGINX_BAK="${baota_site_conf}.bak.$(date +%Y%m%d%H%M%S)"
    cp -a "$baota_site_conf" "$NGINX_BAK"
    "$PHP_BIN" -r '
      $target = $argv[1]; $block = rtrim(file_get_contents($argv[2]));
      $c = file_get_contents($target);
      if (strpos($c, "#IOS-RESOURCE-START") !== false) {
        $c = preg_replace("#[ \t]*#IOS-RESOURCE-START.*?#IOS-RESOURCE-END#s", $block, $c, 1);
      } else {
        $pos = false;
        foreach (["#禁止访问的文件或目录", "#ERROR-PAGE-START", "access_log", "error_log"] as $marker) {
          $p = strpos($c, $marker);
          if ($p !== false) { $pos = $p; break; }
        }
        if ($pos === false) {
          $pos = strrpos($c, "}");
        } else {
          $ls = strrpos(substr($c, 0, $pos), "\n");
          $pos = ($ls === false) ? 0 : $ls + 1;
        }
        $c = substr($c, 0, $pos) . $block . "\n" . substr($c, $pos);
      }
      file_put_contents($target, $c);
    ' "$baota_site_conf" "$block_file" || { cp -a "$NGINX_BAK" "$baota_site_conf"; rm -f "$block_file"; fail "写入站点配置失败"; }
    info "检测到宝塔站点配置，已写入反向代理：$baota_site_conf"
  else
    # ---------- 模式 B：独立 vhost ----------
    NGINX_MODE="standalone"
    NGINX_TARGET="$vhost_dir/${APP_NAME}-api.conf"
    if [ -f "$NGINX_TARGET" ]; then
      NGINX_BAK="${NGINX_TARGET}.bak.$(date +%Y%m%d%H%M%S)"
      cp -a "$NGINX_TARGET" "$NGINX_BAK"
    fi
    local block_inline
    block_inline="$(cat "$block_file")"
    mkdir -p /www/wwwlogs 2>/dev/null || true
    if [ -n "$SSL_CERT" ] && [ -n "$SSL_KEY" ]; then
      cat > "$NGINX_TARGET" <<EOF
server {
    listen 80;
    server_name $DOMAIN;

    location ^~ /.well-known/ {
        root $public_dir;
        allow all;
    }
    location / {
        return 301 https://\$host\$request_uri;
    }
}

server {
    listen 443 ssl;
    server_name $DOMAIN;
    root $public_dir;
    index index.html;
    client_max_body_size 10m;

    ssl_certificate $SSL_CERT;
    ssl_certificate_key $SSL_KEY;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-RSA-AES128-GCM-SHA256:ECDHE-ECDSA-AES256-GCM-SHA384:ECDHE-RSA-AES256-GCM-SHA384:ECDHE-ECDSA-CHACHA20-POLY1305:ECDHE-RSA-CHACHA20-POLY1305;
    ssl_prefer_server_ciphers off;
    ssl_session_timeout 1d;
    ssl_session_cache shared:SSL:10m;

$block_inline

    access_log /www/wwwlogs/${APP_NAME}.log;
    error_log /www/wwwlogs/${APP_NAME}.error.log;
}
EOF
    else
      cat > "$NGINX_TARGET" <<EOF
server {
    listen 80;
    server_name $DOMAIN;
    root $public_dir;
    index index.html;
    client_max_body_size 10m;

$block_inline

    location ~ ^/(\.user\.ini|\.htaccess|\.git|\.env|\.svn|\.project|LICENSE|README\.md) {
        return 404;
    }

    access_log /www/wwwlogs/${APP_NAME}.log;
    error_log /www/wwwlogs/${APP_NAME}.error.log;
}
EOF
    fi
    info "已写入独立站点配置：$NGINX_TARGET"
  fi

  if ! "$nginx_bin" -t >/tmp/${APP_NAME}-nginx-test.log 2>&1; then
    echo "---------- nginx -t 输出 ----------" >&2
    cat /tmp/${APP_NAME}-nginx-test.log >&2
    if [ -n "$NGINX_BAK" ] && [ -f "$NGINX_BAK" ]; then cp -a "$NGINX_BAK" "$NGINX_TARGET"; else rm -f "$NGINX_TARGET"; fi
    rm -f "$block_file"
    fail "Nginx 配置检测失败，已自动回滚。常见原因：域名 $DOMAIN 已在其他站点配置中存在冲突的 location / ，请到宝塔『网站』中检查该域名配置"
  fi

  if ! reload_nginx; then
    rm -f "$block_file"
    fail "Nginx 重载失败，请检查 Nginx 服务状态后手动执行：nginx -t && nginx -s reload"
  fi
  rm -f "$block_file"
  ok "Nginx 配置校验通过并已重载（$NGINX_TARGET）"

  # ---- 访问验证 ----
  local scheme="http" extra=()
  if [ -n "$SSL_CERT" ] && [ "$NGINX_MODE" = "standalone" ]; then
    scheme="https"; extra=(-k --resolve "$DOMAIN:443:127.0.0.1")
  elif grep -q "listen 443" "$NGINX_TARGET" 2>/dev/null; then
    scheme="https"; extra=(-k --resolve "$DOMAIN:443:127.0.0.1")
  else
    extra=(-H "Host: $DOMAIN")
  fi
  if curl -fsS -m 8 "${extra[@]}" "$scheme://127.0.0.1/api/site" 2>/dev/null | grep -q '"code":0'; then
    ok "通过 Nginx 访问接口验证成功"
  else
    if [ "$scheme" = "http" ] && curl -fsS -m 8 -H "Host: $DOMAIN" "http://127.0.0.1/api/site" 2>/dev/null | grep -q '"code":0'; then
      ok "通过 Nginx 访问接口验证成功"
    else
      warn "接口经由 Nginx 访问未通过验证，请确认域名 $DOMAIN 已解析到本机、防火墙已放行 80/443 端口，以及宝塔站点配置是否正确"
    fi
  fi
}

setup_nginx

# ------------------------------ 汇总信息 ------------------------------
SCHEME="http"
if [ "$NGINX_MODE" = "standalone" ] && [ -z "$SSL_CERT" ]; then
  SCHEME="http"
fi
if [ "$NGINX_MODE" = "patched" ] && grep -q "listen 443" "${NGINX_TARGET:-/dev/null}" 2>/dev/null; then
  SCHEME="https"
fi

echo ""
echo "${C_BOLD}============================================================${C_NC}"
echo "${C_GREEN}${C_BOLD}  iOS 资源网部署完成${C_NC}"
echo "${C_BOLD}============================================================${C_NC}"
echo "  项目目录    : $APP_DIR"
echo "  接口地址    : ${SCHEME}://${DOMAIN:-<你的域名>}/api"
echo "  后台管理    : ${SCHEME}://${DOMAIN:-<你的域名>}/admin/"
if [ -n "$ADMIN_PASS_FINAL" ]; then
  echo "  管理员账号  : $ADMIN_USER"
  echo "  管理员密码  : $ADMIN_PASS_FINAL"
else
  echo "  管理员账号  : $ADMIN_USER（密码保持不变）"
fi
if [ -f "$ENV_FILE" ]; then echo "  数据库配置  : $ENV_FILE"; fi
echo ""
echo "  ${C_BOLD}前台（GitHub Pages）上线步骤：${C_NC}"
echo "    1. 打开仓库中的 site/assets/js/config.js"
echo "    2. 把 apiBase 修改为：'https://${DOMAIN:-你的域名}'"
echo "    3. 提交并推送到 main 分支，GitHub Actions 会自动发布前台"
echo ""
if [ "$NGINX_MODE" = "standalone" ] && [ -z "$SSL_CERT" ]; then
  echo "  ${C_YELLOW}开启 HTTPS（GitHub Pages 为 HTTPS，必须让接口也支持 HTTPS）：${C_NC}"
  echo "    方式一（推荐）：宝塔面板 → 网站 → 添加站点（纯静态，域名 $DOMAIN，"
  echo "            根目录填 $SERVER_DIR/public），添加后重新执行本脚本，"
  echo "            脚本会自动识别站点并写入反代，接着在该站点『SSL』中申请 Let's Encrypt 即可。"
  echo "    方式二：把证书路径传给脚本：--ssl-cert /path/fullchain.pem --ssl-key /path/privkey.pem"
  echo ""
elif [ "$NGINX_MODE" = "patched" ]; then
  echo "  ${C_YELLOW}请确认已为该站点开启 HTTPS：宝塔面板 → 网站 → 站点『SSL』→ Let's Encrypt 一键申请${C_NC}"
  echo ""
fi
if [ "$SKIP_SYSTEMD" -eq 0 ]; then
  echo "  ${C_BOLD}常用运维命令：${C_NC}"
  echo "    systemctl status ${SERVICE_NAME}       # 查看运行状态"
  echo "    systemctl restart ${SERVICE_NAME}      # 重启（更新代码后执行）"
  echo "    journalctl -u ${SERVICE_NAME} -n 100   # 查看启动日志"
  echo "    tail -n 100 $SERVER_DIR/runtime/swoole.log"
  echo "    cd $APP_DIR && git pull && bash deploy/bt-deploy.sh --domain ${DOMAIN:-你的域名} --no-pull   # 更新并重启"
  echo ""
fi
echo "${C_BOLD}============================================================${C_NC}"
