#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export PLAYWRIGHT_BROWSERS_PATH="${PLAYWRIGHT_BROWSERS_PATH:-/opt/ms-playwright}"
export PYTHONDONTWRITEBYTECODE=1

if [[ -z "${TMPDIR:-}" || "${TMPDIR}" == "/tmp" || "${TMPDIR}" == /tmp/* ]]; then
  if [[ -d "/home/antigravity/.gemini/jetski/scratch" ]]; then
    TMPDIR="/home/antigravity/.gemini/jetski/scratch/teamwork_tmp/sc_run_e2e_$$"
  else
    TMPDIR="${XDG_CACHE_HOME:-$HOME/.cache}/sc_run_e2e_$$"
  fi
  mkdir -p "$TMPDIR"
  export TMPDIR
  trap 'rm -rf "$TMPDIR"' EXIT
fi

python3 -B "${SCRIPT_DIR}/run_e2e.py" "$@"
