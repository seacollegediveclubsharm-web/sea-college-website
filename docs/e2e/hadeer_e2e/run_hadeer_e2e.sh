#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export PLAYWRIGHT_BROWSERS_PATH="${PLAYWRIGHT_BROWSERS_PATH:-/opt/ms-playwright}"
export PYTHONDONTWRITEBYTECODE=1

exec python3 -B "${SCRIPT_DIR}/run_hadeer_e2e.py" "$@"
