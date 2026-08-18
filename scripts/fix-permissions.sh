#!/usr/bin/env bash
#
# 修復容器內 storage / bootstrap/cache 的寫入權限。
#
# 背景：專案原始碼是從 Windows 經 WSL 9p 掛進容器的（src 是 symlink → /mnt/c/...）。
# 這種掛載點上：
#   - chmod 有效
#   - chown 到任意 uid 無效（改完仍顯示原本的 owner）
# 而 compose 以 `user: "33:33"` 執行，alpine 的 www-data 卻是 uid 82，
# 兩者對不上時 0755 的目錄就寫不進去 → 上傳失敗、日誌寫不了。
#
# 策略：先試 chown 到容器實際執行的 uid；驗不過再退回放寬 mode。
# 最後一律以「容器身分實際寫一個檔案」來驗證，不靠 ls 的顯示值判斷。
#
# 用法：
#   ./scripts/fix-permissions.sh                 # 預設容器 filament-test-case
#   CONTAINER=other ./scripts/fix-permissions.sh
#   ./scripts/fix-permissions.sh --link          # 順便重建 storage symlink 與清 config
#
set -euo pipefail

CONTAINER="${CONTAINER:-filament-test-case}"
APP_DIR="${APP_DIR:-/var/www/filament-test-case}"
RUN_EXTRA=0

for arg in "$@"; do
    case "$arg" in
        --link) RUN_EXTRA=1 ;;
        -h|--help) sed -n '2,30p' "$0"; exit 0 ;;
        *) echo "unknown option: $arg" >&2; exit 2 ;;
    esac
done

# 需要寫入的路徑；storage 的子目錄若不存在就補建，
# 因為 .gitignore 只保留 .gitkeep，clone 後可能缺目錄
WRITABLE_DIRS=(
    "storage"
    "storage/app"
    "storage/app/public"
    "storage/framework"
    "storage/framework/cache"
    "storage/framework/sessions"
    "storage/framework/testing"
    "storage/framework/views"
    "storage/logs"
    "bootstrap/cache"
)

log()  { printf '\033[0;36m==>\033[0m %s\n' "$*"; }
ok()   { printf '\033[0;32m  ok\033[0m %s\n' "$*"; }
warn() { printf '\033[0;33m  !!\033[0m %s\n' "$*"; }
die()  { printf '\033[0;31m  xx\033[0m %s\n' "$*" >&2; exit 1; }

docker inspect "$CONTAINER" >/dev/null 2>&1 || die "找不到容器 $CONTAINER（是否沒啟動？）"

# 容器實際執行身分。compose 的 user: 可能沒設，所以退回問容器自己
RUN_UID="$(docker exec "$CONTAINER" id -u | tr -d '\r')"
RUN_GID="$(docker exec "$CONTAINER" id -g | tr -d '\r')"
log "容器 $CONTAINER 以 uid=$RUN_UID gid=$RUN_GID 執行"

# 目錄補建（以 root 執行，避免權限還沒修好時建不出來）
log "確認目錄存在"
for dir in "${WRITABLE_DIRS[@]}"; do
    docker exec -u 0 "$CONTAINER" mkdir -p "$APP_DIR/$dir"
done
ok "共 ${#WRITABLE_DIRS[@]} 個路徑"

# 第一步：正規做法，把擁有權交給執行身分
log "嘗試 chown -> $RUN_UID:$RUN_GID"
for dir in "${WRITABLE_DIRS[@]}"; do
    docker exec -u 0 "$CONTAINER" chown -R "$RUN_UID:$RUN_GID" "$APP_DIR/$dir" 2>/dev/null || true
done

OWNER="$(docker exec "$CONTAINER" stat -c '%u' "$APP_DIR/storage" | tr -d '\r')"
if [ "$OWNER" = "$RUN_UID" ]; then
    ok "chown 生效，收斂權限為 0775"
    for dir in "${WRITABLE_DIRS[@]}"; do
        docker exec -u 0 "$CONTAINER" chmod -R ug+rwX,o-w "$APP_DIR/$dir"
    done
else
    # 9p / drvfs 常見：chown 靜默失敗，owner 仍是原值
    warn "chown 未生效（owner 仍為 $OWNER），改以放寬 mode 處理"
    warn "這是 bind mount 檔案系統的限制，正式環境不該走這條"
    for dir in "${WRITABLE_DIRS[@]}"; do
        docker exec -u 0 "$CONTAINER" chmod -R a+rwX "$APP_DIR/$dir"
    done
fi

# 唯一可信的驗證：以容器身分真的寫一次
log "以 uid=$RUN_UID 實際寫入驗證"
FAILED=0
for dir in "${WRITABLE_DIRS[@]}"; do
    if docker exec "$CONTAINER" sh -c "probe=\"$APP_DIR/$dir/.perm-probe\"; touch \"\$probe\" && rm -f \"\$probe\"" 2>/dev/null; then
        ok "$dir"
    else
        warn "$dir 仍不可寫"
        FAILED=1
    fi
done

[ "$FAILED" -eq 0 ] || die "仍有路徑不可寫，請改用 named volume 掛載 storage/"

if [ "$RUN_EXTRA" -eq 1 ]; then
    log "重建 storage symlink 與清除 config 快取"
    docker exec "$CONTAINER" php artisan storage:link --force >/dev/null
    docker exec "$CONTAINER" php artisan config:clear >/dev/null
    ok "storage:link / config:clear"
fi

log "完成"
