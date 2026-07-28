#!/usr/bin/env bash
# Build Nuxt (static) and publish into Laravel public/
#
# Usage:
#   ./scripts/build-frontend.sh
#   ./scripts/build-frontend.sh https://example.com/api
#   NUXT_PUBLIC_API_BASE_URL=https://example.com/api ./scripts/build-frontend.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FRONTEND="$ROOT/frontend"
PUBLIC="$ROOT/public"
OUTPUT="$FRONTEND/.output/public"

read_env() {
  local file="$1" key="$2"
  [[ -f "$file" ]] || return 0
  local line
  line="$(grep -E "^${key}=" "$file" | tail -n1 || true)"
  [[ -n "$line" ]] || return 0
  printf '%s' "${line#*=}" | sed -e 's/^["'\'']//' -e 's/["'\'']$//'
}

# --- resolve API base URL ---------------------------------------------------
API_BASE="${1:-${NUXT_PUBLIC_API_BASE_URL:-}}"

if [[ -z "$API_BASE" ]]; then
  API_BASE="$(read_env "$FRONTEND/.env" NUXT_PUBLIC_API_BASE_URL || true)"
fi

if [[ -z "$API_BASE" ]]; then
  APP_URL="$(read_env "$ROOT/.env" APP_URL || true)"
  if [[ -n "${APP_URL:-}" ]]; then
    API_BASE="${APP_URL%/}/api"
  fi
fi

if [[ -z "$API_BASE" ]]; then
  echo "error: set NUXT_PUBLIC_API_BASE_URL or pass it as first argument" >&2
  echo "  e.g. ./scripts/build-frontend.sh https://example.com/api" >&2
  exit 1
fi

export NUXT_PUBLIC_API_BASE_URL="$API_BASE"

if [[ -z "${NUXT_PUBLIC_MEDIA_BASE_URL:-}" ]]; then
  MEDIA="$(read_env "$FRONTEND/.env" NUXT_PUBLIC_MEDIA_BASE_URL || true)"
  [[ -n "${MEDIA:-}" ]] && export NUXT_PUBLIC_MEDIA_BASE_URL="$MEDIA"
fi

if [[ -z "${NUXT_PUBLIC_VAPID_PUBLIC_KEY:-}" ]]; then
  VAPID="$(read_env "$FRONTEND/.env" NUXT_PUBLIC_VAPID_PUBLIC_KEY || true)"
  if [[ -z "${VAPID:-}" ]]; then
    VAPID="$(read_env "$ROOT/.env" VAPID_PUBLIC_KEY || true)"
  fi
  [[ -n "${VAPID:-}" ]] && export NUXT_PUBLIC_VAPID_PUBLIC_KEY="$VAPID"
fi

echo "==> API: $NUXT_PUBLIC_API_BASE_URL"

# --- build ------------------------------------------------------------------
cd "$FRONTEND"

if [[ ! -d node_modules ]]; then
  echo "==> npm install"
  npm install
fi

echo "==> nuxt generate"
npx nuxt generate

if [[ ! -d "$OUTPUT" ]]; then
  echo "error: missing build output at $OUTPUT" >&2
  exit 1
fi

# --- publish to public/ -----------------------------------------------------
echo "==> publish → public/"

# Sync static site; keep Laravel front controller & storage symlink.
# --delete removes stale hashed assets / prerendered pages from previous builds.
rsync -a --delete \
  --exclude '/index.php' \
  --exclude '/.htaccess' \
  --exclude '/storage' \
  --exclude '/storage/**' \
  "$OUTPUT/" "$PUBLIC/"

if [[ ! -f "$PUBLIC/index.php" ]]; then
  echo "error: public/index.php missing after publish" >&2
  exit 1
fi

if [[ ! -f "$PUBLIC/200.html" ]]; then
  echo "error: public/200.html missing (SPA deep-link fallback will fail)" >&2
  exit 1
fi

if [[ ! -f "$PUBLIC/index.html" ]]; then
  echo "error: public/index.html missing" >&2
  exit 1
fi

echo "==> done"
echo "    SPA shell: $PUBLIC/200.html"
echo "    home:      $PUBLIC/index.html"
echo "    assets:    $PUBLIC/_nuxt/"
echo "    Laravel:   $PUBLIC/index.php"
