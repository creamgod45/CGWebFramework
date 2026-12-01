#!/usr/bin/env bash
#
# 產生「空白專案」發行包：全新 Laravel + cg/component-framework（已裝在 vendor/）。
#
#   scripts/build-starter.sh [版本]        預設 0.1.0
#
# 環境變數：
#   LARAVEL_CONSTRAINT   laravel/laravel 版本，預設 ^13.0
#   MIN_PHP              支援的最低 PHP，預設 8.3.0。相依照這個版本解析（不看建置機的 PHP），
#                        寫進空白專案 composer.json 的 config.platform.php，也填進 README 的「需求」
#
# 產出：
#   build/cg-starter/                      可直接執行的專案目錄
#   build/release/cg-starter-<版本>.zip    發行壓縮檔（含 vendor/ 與 public/build/，不含 node_modules/、.env）
#
# 套件以 Composer path repository 安裝且關閉 symlink，所以 vendor/cg/component-framework
# 是一份真實檔案；packages/cg-component-framework 保留同一份來源，讓 composer install 在別台機器也能重建。
set -euo pipefail

VERSION="${1:-0.1.0}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BUILD="$ROOT/build"
STARTER="$BUILD/cg-starter"
RELEASE="$BUILD/release"
PACKAGE_DIR="packages/cg-component-framework"
LARAVEL_CONSTRAINT="${LARAVEL_CONSTRAINT:-^13.0}"
MIN_PHP="${MIN_PHP:-8.3.0}"

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }

step "打包 cg/component-framework $VERSION"
php "$ROOT/artisan" component:package build/component-framework --package-version="$VERSION" --force

step "建立全新 Laravel 專案（laravel/laravel $LARAVEL_CONSTRAINT，相依以 PHP $MIN_PHP 解析）"
rm -rf "$STARTER"
# 先不安裝相依：create-project 會照建置機的 PHP 挑版本，在 PHP 8.4 以上建置會裝到 Symfony 8
# （要求 PHP >= 8.4.1），vendor/ 在 PHP 8.3 一啟動就被 Composer 的 platform check 擋下。
# 先設好 platform.php，下一步的 composer require 再一次解析全部相依。
composer create-project laravel/laravel "$STARTER" "$LARAVEL_CONSTRAINT" \
    --prefer-dist --no-interaction --no-progress --quiet --no-install --no-scripts

cd "$STARTER"
composer config platform.php "$MIN_PHP"
composer run-script post-root-package-install    # .env.example → .env

step "放入套件來源並裝進 vendor/"
mkdir -p "$(dirname "$PACKAGE_DIR")"
cp -R "$BUILD/component-framework" "$PACKAGE_DIR"
composer config repositories.cg-component-framework \
    "{\"type\":\"path\",\"url\":\"$PACKAGE_DIR\",\"options\":{\"symlink\":false,\"versions\":{\"cg/component-framework\":\"$VERSION\"}}}"
# 還沒有 composer.lock，這一步會解析並安裝全部相依
composer require "cg/component-framework:^$VERSION" --no-interaction --no-progress
composer run-script post-create-project-cmd      # APP_KEY、SQLite、migrate

if [ -L vendor/cg/component-framework ]; then
    echo "vendor/cg/component-framework 不應是 symlink" >&2
    exit 1
fi

# Composer 執行期在 vendor/composer/platform_check.php 檢查 PHP 版本，要求高於 MIN_PHP 就等於
# README 寫的最低版本開不起來
php -r '
    [$major, $minor, $patch] = array_map("intval", explode(".", $argv[1]) + [0, 0, 0]);
    preg_match("/PHP_VERSION_ID >= ([0-9]+)/", (string) @file_get_contents("vendor/composer/platform_check.php"), $m);
    if ((int) ($m[1] ?? 0) > $major * 10000 + $minor * 100 + $patch) {
        fwrite(STDERR, "vendor/ 要求 PHP_VERSION_ID >= {$m[1]}，高於支援的最低版本 {$argv[1]}" . PHP_EOL);
        exit(1);
    }
' "$MIN_PHP"

step "套用空白專案範本"
# 範本的 welcome.blade.php 會蓋掉 Laravel 預設的歡迎頁
cp -R "$ROOT/stubs/starter/." "$STARTER/"

# 範本 README 取代 Laravel 預設 README，版本號與最低 PHP（只取主.次版本，8.3.0 → 8.3）就地填入
sed -e "s/{{ VERSION }}/$VERSION/g" -e "s/{{ PHP }}/$(echo "$MIN_PHP" | cut -d. -f1,2)/g" \
    "$ROOT/stubs/starter-README.md" > README.md

step "安裝前端相依並建置"
# 套件 JS 引用的 npm 套件（peerDependencies）裝在專案根目錄
PEERS=$(php -r '$p = json_decode(file_get_contents("'"$PACKAGE_DIR"'/package.json"), true)["peerDependencies"] ?? []; foreach ($p as $n => $v) echo escapeshellarg("$n@$v"), " ";')
npm install --no-audit --no-fund --silent
eval "npm install --no-audit --no-fund --silent $PEERS"
npm run build --silent

step "驗證"
# post-create-project-cmd 已產生 .env（含 APP_KEY）與 SQLite；壓縮前會刪掉
php artisan test
php artisan component:list | tail -3

step "清掉本機產物並壓縮"
# .env 含本機 APP_KEY，不能發出去；已 migrate 的 SQLite 保留，解壓後免再建資料庫
rm -f .env
rm -f storage/logs/*.log storage/framework/views/*.php bootstrap/cache/{packages,services,config}.php
cat > .gitignore <<'EOF'
/.phpunit.cache
/node_modules
/public/hot
/public/storage
/storage/*.key
/storage/pail
/.env
/.env.backup
/.env.production
/.fleet
/.idea
/.nova
/.vscode
/.zed
Homestead.json
Homestead.yaml
npm-debug.log
yarn-error.log
# vendor/ 與 public/build/ 刻意納入版本控制：拿到專案即可執行
EOF

mkdir -p "$RELEASE"
ZIP="$RELEASE/cg-starter-$VERSION.zip"
rm -f "$ZIP"
cd "$BUILD"
zip -qr "$ZIP" cg-starter -x 'cg-starter/node_modules/*' 'cg-starter/.env' 'cg-starter/.phpunit.cache/*'

step "完成"
echo "專案目錄：$STARTER"
echo "發行包：  $ZIP ($(du -h "$ZIP" | cut -f1))"
shasum -a 256 "$ZIP"
