#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/html/ludo-shree"
BRANCH="${DEPLOY_BRANCH:-main}"

cd "$APP_DIR"

# Allow git operations when repo owner differs from the deploy user
export GIT_CONFIG_COUNT=1
export GIT_CONFIG_KEY_0=safe.directory
export GIT_CONFIG_VALUE_0="$APP_DIR"

echo "==> Deploying LudoShree backend ($(date -u +%Y-%m-%dT%H:%M:%SZ))"
echo "==> Branch: $BRANCH"

# The server SSH deploy key is no longer accepted by GitHub.
# This repository is public, so fetch over HTTPS.
git remote set-url origin "https://github.com/DevTechnovaedge/LudoShree-backend.git"
git fetch --prune origin "$BRANCH"
git checkout "$BRANCH"
git reset --hard "origin/$BRANCH"

# git reset replaces this script while bash is still reading the old copy.
# Start the updated script so a deploy step added in this commit actually runs.
if [ "${DEPLOY_SCRIPT_READY:-}" != "1" ]; then
  export DEPLOY_SCRIPT_READY=1
  exec bash "$APP_DIR/scripts/deploy.sh"
fi

echo "==> Installing PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# Older builds let these runs pile up while holding wallet row locks; stop any
# still running so they release their locks before migrations and new code.
# Each deposit credit is one DB transaction, so a stopped run rolls back cleanly
# and the next run re-checks the order.
echo "==> Stopping running UPI sync runs"
pkill -TERM -f "artisan upi:sync-pending-deposits" 2>/dev/null \
  || sudo -n pkill -TERM -f "artisan upi:sync-pending-deposits" 2>/dev/null \
  || true

echo "==> Running migrations"
php artisan migrate --force

echo "==> Publishing app version and force update"
if [ -f public/assets/apk/APP_VERSION ]; then
  APP_VERSION="$(tr -d '[:space:]' < public/assets/apk/APP_VERSION)"
  if [ -n "$APP_VERSION" ]; then
    APP_VERSION="$APP_VERSION" php -r '
      require "vendor/autoload.php";
      $app = require "bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      $setting = App\Models\SiteSetting::firstOrFail();
      $details = json_decode($setting->getRawOriginal("app_details") ?: "{}", true);
      if (is_string($details)) {
        $details = json_decode($details, true);
      }
      if (! is_array($details)) {
        $details = [];
      }
      $uploaded = $details["uploaded_apk"] ?? null;
      if (is_array($uploaded) && ! empty($uploaded["file"]) && ! empty($uploaded["version"])
          && basename($uploaded["file"]) === $uploaded["file"]
          && is_file(storage_path("app/apk-releases/published/".$uploaded["file"]))
          && version_compare(explode("+", getenv("APP_VERSION"))[0], $uploaded["version"], "<=")) {
        Illuminate\Support\Facades\Cache::forget("site_setting");
        echo "Keeping admin-uploaded app version ", ($details["app_version"] ?? $uploaded["version"]), PHP_EOL;
        exit(0);
      }
      unset($details["uploaded_apk"]);
      $details["app_version"] = getenv("APP_VERSION");
      $details["is_force_update"] = 1;
      $setting->app_details = $details;
      $setting->save();
      Illuminate\Support\Facades\Cache::forget("site_setting");
      $setting->refresh();
      $saved = $setting->app_details;
      if (! is_object($saved) || ($saved->app_version ?? null) !== getenv("APP_VERSION") || (int) ($saved->is_force_update ?? 0) !== 1) {
        fwrite(STDERR, "App version or force update was not saved.\n");
        exit(1);
      }
      echo "App version ", $saved->app_version, ", force update on", PHP_EOL;
    '
  fi
fi

echo "==> Clearing and rebuilding caches"
php artisan optimize:clear
php artisan config:cache
# Livewire can conflict with route:cache; keep deploy moving if it fails
php artisan route:cache || php artisan route:clear
php artisan view:cache || true

echo "==> Log size limit"
php artisan logs:prune --clear-oversized || true

echo "==> Fixing storage permissions"
chmod -R ug+rwx storage bootstrap/cache || true
# Artisan runs above as the deploy user. Any cache, session, view or log file
# it creates is owned by that user, and the web server (www-data) then gets
# "Permission denied" writing the cache, which returns 500 on every page.
WEB_USER="${WEB_USER:-www-data}"
if id "$WEB_USER" >/dev/null 2>&1 && [ "$(id -un)" != "$WEB_USER" ]; then
  if chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache 2>/dev/null \
    || sudo -n chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache 2>/dev/null; then
    echo "    storage and bootstrap/cache owned by $WEB_USER"
  else
    echo "    WARNING: could not give storage to $WEB_USER; run:"
    echo "      sudo chown -R $WEB_USER:$WEB_USER storage bootstrap/cache"
  fi
fi

echo "==> King WebSocket daemon (king:listen)"
if command -v supervisorctl >/dev/null 2>&1; then
  if supervisorctl status king-listen >/dev/null 2>&1; then
    supervisorctl restart king-listen || true
    echo "    restarted king-listen via supervisor"
  else
    echo "    king-listen not registered — attempting first-time supervisor setup..."
    if sudo -n bash "${APP_DIR}/scripts/setup-king-supervisor.sh" 2>/dev/null; then
      echo "    registered and started king-listen"
    else
      echo "    WARNING: auto-setup failed (needs passwordless sudo or manual run):"
      echo "      sudo bash ${APP_DIR}/scripts/setup-king-supervisor.sh"
    fi
  fi
else
  echo "    WARNING: supervisorctl not found; install supervisor then run:"
  echo "      sudo bash ${APP_DIR}/scripts/setup-king-supervisor.sh"
fi

echo "==> Deploy complete at $(git rev-parse --short HEAD)"
