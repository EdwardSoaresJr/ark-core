#!/usr/bin/env bash
# Install the Node + Chromium PDF runtime used by label and document print routes.
# GitHub focused and regression jobs previously ran Pest without this runtime, so
# print routes that return 200 locally failed with a Chromium 500 in CI.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if ! command -v node >/dev/null 2>&1 || ! command -v npm >/dev/null 2>&1; then
  echo "Node and npm are required for the PDF runtime." >&2
  exit 1
fi

export PDF_NODE_BINARY="${PDF_NODE_BINARY:-$(command -v node)}"
export PDF_NPM_BINARY="${PDF_NPM_BINARY:-$(command -v npm)}"
export PUPPETEER_CACHE_DIR="${PUPPETEER_CACHE_DIR:-${HOME}/.cache/puppeteer}"
mkdir -p "$PUPPETEER_CACHE_DIR"

if [[ "$(uname -s)" == "Linux" ]]; then
  export PDF_NO_SANDBOX="${PDF_NO_SANDBOX:-true}"
  if command -v sudo >/dev/null 2>&1 && command -v apt-get >/dev/null 2>&1; then
    sudo apt-get update -qq
    sudo DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
      ca-certificates fonts-liberation \
      libasound2t64 libatk-bridge2.0-0t64 libatk1.0-0t64 \
      libcups2t64 libdbus-1-3 libdrm2 libgbm1 libglib2.0-0t64 \
      libnspr4 libnss3 libpango-1.0-0 libx11-6 libxcb1 libxcomposite1 \
      libxdamage1 libxext6 libxfixes3 libxkbcommon0 libxrandr2 \
      || sudo DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
        ca-certificates fonts-liberation \
        libasound2 libatk-bridge2.0-0 libatk1.0-0 \
        libcups2 libdbus-1-3 libdrm2 libgbm1 libglib2.0-0 \
        libnspr4 libnss3 libpango-1.0-0 libx11-6 libxcb1 libxcomposite1 \
        libxdamage1 libxext6 libxfixes3 libxkbcommon0 libxrandr2
  fi
fi

if [[ ! -d node_modules/puppeteer ]]; then
  npm ci --include=dev
fi

discover() {
  php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo "node=", (string) config("services.pdf.node_binary"), "\n";
    echo "chrome=", (string) config("services.pdf.chrome_path"), "\n";
  '
}

read_discovered() {
  local line
  node_path=""
  chrome_path=""
  while IFS= read -r line; do
    case "$line" in
      node=*) node_path="${line#node=}" ;;
      chrome=*) chrome_path="${line#chrome=}" ;;
    esac
  done < <(discover)
}

read_discovered

if [[ -z "$chrome_path" || ! -x "$chrome_path" ]]; then
  if [[ "$(uname -s)" == "Linux" ]]; then
    npx puppeteer browsers install chrome-headless-shell
  else
    npx puppeteer browsers install chrome
  fi
  read_discovered
fi

if [[ -z "$node_path" || ! -x "$node_path" ]]; then
  echo "PDF Node runtime is missing after install." >&2
  exit 1
fi

if [[ -z "$chrome_path" || ! -x "$chrome_path" ]]; then
  echo "PDF Chromium runtime is missing after install." >&2
  exit 1
fi

echo "pdf_node=${node_path}"
echo "pdf_chrome=${chrome_path}"
echo "pdf_cache=${PUPPETEER_CACHE_DIR}"
