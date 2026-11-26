#!/usr/bin/env bash
# Restaura un respaldo. #544: usa las credenciales de Laravel (php artisan db:restore).
# Uso: sudo -u www-data bash scripts/ops/restore_db.sh <archivo(.sql.gz|.sql|.sqlite.gz|.sqlite)> [--yes]
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${ROOT_DIR}"

if [[ $# -lt 1 ]]; then
  echo "Uso: $0 <archivo> [--yes]" >&2
  exit 1
fi

FILE="$1"
if [[ "${FILE}" != /* ]]; then
  FILE="${ROOT_DIR}/${FILE}"
fi

if [[ "${2:-}" == "--yes" ]]; then
  exec php artisan db:restore "${FILE}" --force
fi

exec php artisan db:restore "${FILE}"
