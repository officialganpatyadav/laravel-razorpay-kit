#!/usr/bin/env bash
set -euo pipefail
# Quick HTTPS tunnel to local HTTP (Cloudflare Edge), similar to Pinggy.
# Usage:
#   ./scripts/cloudflare-tunnel.sh                    # default http://127.0.0.1:80
#   ./scripts/cloudflare-tunnel.sh http://127.0.0.1:8000
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BIN="$ROOT/.tools/cloudflared.exe"
TARGET="${1:-http://127.0.0.1:80}"

if [[ ! -f "$BIN" ]]; then
  mkdir -p "$ROOT/.tools"
  echo "Downloading cloudflared for Windows..."
  curl -fsSL https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe -o "$BIN"
fi

exec "$BIN" tunnel --url "$TARGET"
 