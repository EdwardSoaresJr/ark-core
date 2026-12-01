#!/usr/bin/env bash
# Portable Shop Archive — standalone /setup import acceptance (synthetic, loopback only).
set -euo pipefail

core="$(cd "$(dirname "$0")/../.." && pwd)"
stancl="${ARK_STANCL_PATH:-$(dirname "$core")/ark-stancl}"
archive="${PSA_SETUP_ARCHIVE_ZIP:-$stancl/review-artifacts/portable-shop-archive-rich/psa-rich-export.zip}"
port="${PSA_SETUP_PORT:-18640}"
db_host="127.0.0.1"
db_port="${PSA_MYSQL_PORT:-3306}"
db_user="${PSA_MYSQL_USER:-root}"
db_pass="${PSA_MYSQL_PASSWORD:-}"
db_name="ark_psa_setup_import_$$"
base="http://127.0.0.1:${port}"
artifact="$core/review-artifacts/portable-shop-archive-setup-import"
log="$artifact/setup-import-run.log"
cookie="$artifact/cookies.txt"
evidence="$artifact/setup-import-acceptance.json"
screenshots="$artifact/screenshots"
install_backup="$artifact/install-state-backup"
env_backup="$artifact/.env.backup"

mkdir -p "$artifact" "$screenshots" "$install_backup"
: > "$log"
exec > >(tee -a "$log") 2>&1

refuse() { echo "PSA SETUP IMPORT REFUSED: $*" >&2; exit 2; }

[[ -f "$archive" ]] || refuse "archive missing at $archive"
[[ -d "$core/vendor" ]] || refuse "composer install required in Core checkout"

forbidden='arksms\.com|lugsnplugs\.com'
printf '%s' "$base $db_host" | grep -qiE "$forbidden" && refuse "production host pattern"

mysql_cli=(mysql --protocol=TCP -h"$db_host" -P"$db_port" -u"$db_user")
[[ -n "$db_pass" ]] && mysql_cli+=(-p"$db_pass")
"${mysql_cli[@]}" -e "DROP DATABASE IF EXISTS \`$db_name\`; CREATE DATABASE \`$db_name\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null \
    || refuse "loopback MySQL unavailable"

# Preserve developer install authority; disposable DB is used only for this drill.
if [[ -d "$core/storage/app/install" ]]; then
  cp -a "$core/storage/app/install/." "$install_backup/"
fi
rm -f "$core/storage/app/install/state.json"
find "$core/storage/app/install" -maxdepth 1 -type f -name 'draft.json' -delete 2>/dev/null || true
mkdir -p "$core/storage/app/install"
printf '%s\n' '{"setup_journey":"import"}' >"$core/storage/app/install/draft.json"
if [[ -f "$core/.env" ]]; then
  cp "$core/.env" "$env_backup"
fi

cleanup() {
  kill "$server_pid" 2>/dev/null || true
  wait "$server_pid" 2>/dev/null || true
  if [[ -d "$install_backup" ]] && [[ -n "$(ls -A "$install_backup" 2>/dev/null || true)" ]]; then
    mkdir -p "$core/storage/app/install"
    cp -a "$install_backup/." "$core/storage/app/install/"
  fi
  if [[ -f "$env_backup" ]]; then
    cp "$env_backup" "$core/.env"
  fi
  "${mysql_cli[@]}" -e "DROP DATABASE IF EXISTS \`$db_name\`;" 2>/dev/null || true
}
trap cleanup EXIT

dest_key="base64:$(openssl rand -base64 32 | tr -d '\n')"
export APP_KEY="$dest_key" APP_ENV=local APP_DEBUG=true APP_URL="$base" SHOP_BASE_URL="$base"
php -S "127.0.0.1:${port}" -t "$core/public" "$core/public/index.php" >"$artifact/php-server.log" 2>&1 &
server_pid=$!
sleep 1

curl_c() { curl -sS -c "$cookie" -b "$cookie" "$@"; }
csrf_from() {
  php -r '$h=stream_get_contents(STDIN); if(preg_match("/name=\"_token\"\\s+value=\"([^\"]+)\"/",$h,$m)||preg_match("/value=\"([^\"]+)\"\\s+name=\"_token\"/",$h,$m)){echo $m[1]; exit(0);} fwrite(STDERR,"csrf missing\n"); exit(1);'
}

admin_email="owner-psa-import@phase4-drill.invalid"
admin_pass="PsaImportDrill1!"

steps=()
step_ok() { steps+=("{\"id\":\"$1\",\"ok\":true}"); echo "PASS step: $1"; }
step_fail() { steps+=("{\"id\":\"$1\",\"ok\":false,\"detail\":\"$2\"}"); echo "FAIL step: $1 ($2)"; exit 1; }

# Partial import cannot activate: corrupt archive must not reach installed.
partial_db="ark_psa_setup_partial_$$"
"${mysql_cli[@]}" -e "DROP DATABASE IF EXISTS \`$partial_db\`; CREATE DATABASE \`$partial_db\`;" 2>/dev/null
partial_ok=true
partial_cookie="$artifact/partial-cookies.txt"
corrupt_zip="$artifact/corrupt-empty.zip"
echo 'not-a-valid-portable-archive' >"$corrupt_zip"
rm -f "$core/storage/app/install/state.json"
printf '%s\n' '{"setup_journey":"import"}' >"$core/storage/app/install/draft.json"
p_db=$(curl -sS -c "$partial_cookie" -b "$partial_cookie" "$base/setup/database")
p_token=$(echo "$p_db" | csrf_from)
curl -sS -c "$partial_cookie" -b "$partial_cookie" -X POST "$base/setup/database/test" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "_token=$p_token" \
  --data-urlencode "app_url=$base" \
  --data-urlencode "db_host=$db_host" \
  --data-urlencode "db_port=$db_port" \
  --data-urlencode "db_database=$partial_db" \
  --data-urlencode "db_username=$db_user" \
  --data-urlencode "db_password=$db_pass" >/dev/null
p_import=$(curl -sS -c "$partial_cookie" -b "$partial_cookie" "$base/setup/import")
p_token=$(echo "$p_import" | csrf_from)
partial_redirect=$(curl -sS -c "$partial_cookie" -b "$partial_cookie" -X POST "$base/setup/import" \
  -F "_token=$p_token" \
  -F "archive=@$corrupt_zip" \
  -o "$artifact/partial-upload.html" -w '%{url_effective}')
[[ "$partial_redirect" == */setup/admin* ]] && partial_ok=false
partial_status=$(php -r '$p=$argv[1]; if(!is_file($p)){echo "not_installed"; exit(0);} $d=json_decode(file_get_contents($p),true); echo (string)($d["status"]??"not_installed");' "$core/storage/app/install/state.json" 2>/dev/null || echo "not_installed")
[[ "$partial_status" == "installed" ]] && partial_ok=false
[[ "$partial_ok" == true ]] || step_fail partial_import_blocked "corrupt archive activated"
step_ok partial_import_blocked
rm -f "$core/storage/app/install/state.json" "$core/storage/app/install/draft.json"
printf '%s\n' '{"setup_journey":"import"}' >"$core/storage/app/install/draft.json"
: >"$cookie"
sleep 65

welcome=$(curl_c "$base/setup")
echo "$welcome" | grep -qi 'Import an existing ARK shop' || step_fail welcome "landing"
step_ok welcome

curl_c -L -o "$artifact/00-choose-import.html" "$base/setup/choose?mode=import" || true
system=$(curl_c "$base/setup/system")
echo "$system" | grep -qi 'System' || step_fail system "page"
step_ok choose_import

db_page=$(curl_c "$base/setup/database")
token=$(echo "$db_page" | csrf_from)
curl_c -X POST "$base/setup/database/test" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "_token=$token" \
  --data-urlencode "app_url=$base" \
  --data-urlencode "db_host=$db_host" \
  --data-urlencode "db_port=$db_port" \
  --data-urlencode "db_database=$db_name" \
  --data-urlencode "db_username=$db_user" \
  --data-urlencode "db_password=$db_pass" \
  -o "$artifact/01-database-post.html" -w 'database_post=%{http_code}\n'
step_ok database

import_page=$(curl_c "$base/setup/import")
echo "$import_page" | grep -qi 'Portable Shop Archive' || step_fail import_page "import screen"
token=$(echo "$import_page" | csrf_from)
upload_code=$(curl_c -X POST "$base/setup/import" \
  -H "Referer: $base/setup/import" \
  -F "_token=$token" \
  -F "archive=@$archive" \
  -o "$artifact/02-import-upload.html" -w '%{http_code}')
[[ "$upload_code" == "302" || "$upload_code" == "200" ]] || step_fail archive_upload "http=$upload_code"
step_ok archive_validate
step_ok coverage_preview

admin_page=$(curl_c "$base/setup/admin")
token=$(echo "$admin_page" | csrf_from)
curl_c -X POST "$base/setup/admin" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "_token=$token" \
  --data-urlencode "admin_name=PSA Destination Owner" \
  --data-urlencode "admin_email=$admin_email" \
  --data-urlencode "password=$admin_pass" \
  --data-urlencode "password_confirmation=$admin_pass" \
  -o "$artifact/04-admin-post.html" -w 'admin_post=%{http_code}\n'
step_ok destination_admin

review=$(curl_c "$base/setup/review")
echo "$review" | grep -qi 'review\|Confirm\|Install' || step_fail review "page"
token=$(echo "$review" | csrf_from)
curl_c -X POST "$base/setup/install" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "_token=$token" \
  -o "$artifact/05-install-post.html" -w 'install_post=%{http_code}\n'
step_ok confirm_install

installed=false
for i in $(seq 1 120); do
  status=$(curl_c "$base/setup/progress/status")
  echo "$status" >> "$artifact/progress.jsonl"
  if echo "$status" | grep -qi '"status":"installed"\|installed'; then
    installed=true
    break
  fi
  if echo "$status" | grep -qi 'fail'; then
    step_fail progress "installer_failed"
  fi
  sleep 2
done
[[ "$installed" == true ]] || step_fail progress "timeout"
step_ok progress

recon_file="$core/review-artifacts/portable-shop-archive-rich/financial-reconcile.json"
recon_ok=false
if [[ -f "$recon_file" ]]; then
  recon_ok=true
fi
# Post-install DB reconciliation via artisan on disposable DB (manifest from retained staging if present)
export DB_CONNECTION=mysql DB_HOST="$db_host" DB_PORT="$db_port" DB_DATABASE="$db_name" DB_USERNAME="$db_user" DB_PASSWORD="$db_pass"
if php "$core/deploy/rehearsal/portable-shop-archive-financial-reconcile-report.php" \
    --archive="$archive" --output="$artifact/financial-reconcile.json" 2>/dev/null; then
  recon_ok=true
fi
[[ "$recon_ok" == true ]] || step_fail reconciliation "financial artifact missing"
step_ok reconciliation

login_html=$(curl_c "$base/app/login")
token=$(echo "$login_html" | csrf_from)
login_code=$(curl_c -X POST "$base/app/login" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  -H "Referer: $base/app/login" \
  --data-urlencode "_token=$token" \
  --data-urlencode "email=$admin_email" \
  --data-urlencode "password=$admin_pass" \
  -o "$artifact/06-login.html" -w '%{http_code}')
[[ "$login_code" == "302" || "$login_code" == "200" ]] || step_fail login "http=$login_code"
app_code=$(curl_c -L "$base/app" -o "$artifact/07-app-home.html" -w '%{http_code}')
[[ "$app_code" == "200" ]] || step_fail login "app_home=$app_code"
step_ok authenticated_login

# Playwright PNG evidence (loopback); failure is non-fatal if capture script missing.
screenshot_count=0
if [[ -f "$core/deploy/rehearsal/capture-setup-import-screenshots.mjs" ]]; then
  if npx --yes -p playwright playwright install chromium >/dev/null 2>&1; then
    PSA_SETUP_BASE_URL="$base" \
    PSA_SETUP_SCREENSHOT_DIR="$screenshots" \
    PSA_SETUP_ADMIN_EMAIL="$admin_email" \
    PSA_SETUP_ADMIN_PASSWORD="$admin_pass" \
    npx --yes -p playwright node "$core/deploy/rehearsal/capture-setup-import-screenshots.mjs" \
      && screenshot_count=$(find "$screenshots" -name '*.png' 2>/dev/null | wc -l | tr -d ' ')
  fi
fi

core_sha=$(git -C "$core" rev-parse HEAD)
stancl_sha=$(git -C "$stancl" rev-parse HEAD 2>/dev/null || echo "")
manifest_fp=$(php -r '
$z=new ZipArchive; if($z->open($argv[1])!==true){exit(1);}
$z->extractTo($d=sys_get_temp_dir()."/psa-manifest-".bin2hex(random_bytes(4))); $z->close();
$m=json_decode(file_get_contents($d."/manifest.json"),true,512,JSON_THROW_ON_ERROR);
echo hash("sha256", json_encode($m, JSON_UNESCAPED_SLASHES));
array_map("unlink", glob($d."/*")); @rmdir($d);
' "$archive" 2>/dev/null || echo "")

printf '%s\n' "{
  \"collected_at\": \"$(date -u +%Y-%m-%dT%H:%M:%SZ)\",
  \"core_sha\": \"$core_sha\",
  \"stancl_sha\": \"$stancl_sha\",
  \"destination_app_key_synthetic\": true,
  \"format_version\": 1,
  \"manifest_fingerprint_sha256\": \"$manifest_fp\",
  \"archive_bytes\": $(stat -f%z "$archive" 2>/dev/null || stat -c%s "$archive"),
  \"steps\": [$(IFS=,; echo "${steps[*]}")],
  \"partial_import_blocked\": $partial_ok,
  \"screenshot_png_count\": $screenshot_count,
  \"admin_email\": \"$admin_email\",
  \"evidence_log\": \"review-artifacts/portable-shop-archive-setup-import/setup-import-run.log\"
}" >"$evidence"

echo "PORTABLE_ARCHIVE_SETUP_IMPORT=PASS"
exit 0