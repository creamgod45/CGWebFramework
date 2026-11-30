#!/usr/bin/env bash
#
# 產生「空白專案」發行包：全新 Laravel + cg/component-framework（已裝在 vendor/）。
#
#   scripts/build-starter.sh [版本]        預設 0.1.0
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

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }

step "打包 cg/component-framework $VERSION"
php "$ROOT/artisan" component:package build/component-framework --package-version="$VERSION" --force

step "建立全新 Laravel 專案（laravel/laravel $LARAVEL_CONSTRAINT）"
rm -rf "$STARTER"
composer create-project laravel/laravel "$STARTER" "$LARAVEL_CONSTRAINT" \
    --prefer-dist --no-interaction --no-progress --quiet

cd "$STARTER"

step "放入套件來源並裝進 vendor/"
mkdir -p "$(dirname "$PACKAGE_DIR")"
cp -R "$BUILD/component-framework" "$PACKAGE_DIR"
composer config repositories.cg-component-framework \
    "{\"type\":\"path\",\"url\":\"$PACKAGE_DIR\",\"options\":{\"symlink\":false,\"versions\":{\"cg/component-framework\":\"$VERSION\"}}}"
composer require "cg/component-framework:^$VERSION" --no-interaction --no-progress

if [ -L vendor/cg/component-framework ]; then
    echo "vendor/cg/component-framework 不應是 symlink" >&2
    exit 1
fi

step "套用空白專案範本"
# 範本的 welcome.blade.php 會蓋掉 Laravel 預設的歡迎頁
cp -R "$ROOT/stubs/starter/." "$STARTER/"

# 範本 README 取代 Laravel 預設 README，版本號就地填入
sed "s/{{ VERSION }}/$VERSION/g" "$ROOT/stubs/starter-README.md" > README.md

step "安裝前端相依並建置"
# 套件 JS 引用的 npm 套件（peerDependencies）裝在專案根目錄
PEERS=$(php -r '$p = json_decode(file_get_contents("'"$PACKAGE_DIR"'/package.json"), true)["peerDependencies"] ?? []; foreach ($p as $n => $v) echo escapeshellarg("$n@$v"), " ";')
npm install --no-audit --no-fund --silent
eval "npm install --no-audit --no-fund --silent $PEERS"
npm run build --silent

step "驗證"
# create-project 已產生 .env（含 APP_KEY）與 SQLite；壓縮前會刪掉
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
