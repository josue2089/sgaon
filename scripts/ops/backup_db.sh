#!/usr/bin/env bash
# Respaldo de la base. #544: usa las credenciales de Laravel (php artisan db:backup), no lee el .env a mano.
# En el servidor: sudo -u www-data bash scripts/ops/backup_db.sh
# Opciones: --keep=<días> (0 = no borrar viejos), --path=<carpeta>, --connection=<nombre>
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${ROOT_DIR}"

exec php artisan db:backup "$@"
