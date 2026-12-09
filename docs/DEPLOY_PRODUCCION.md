# Despliegue Producción - SGA ON English MVP

## 1. Requisitos servidor
- Ubuntu 22.04+ (o similar)
- PHP 8.3+ con extensiones Laravel
- Nginx + PHP-FPM
- MySQL 8+
- Composer 2+
- Node.js 20+ (build frontend)
- Supervisor (workers)

## 2. Variables de entorno
1. Copiar:
```bash
cp .env.production.example .env
```
2. Completar valores reales (`APP_KEY`, DB, MAIL, APP_URL).
3. Generar key si no existe:
```bash
php artisan key:generate --force
```

## 3. Pre-deploy (automatizado)
```bash
bash scripts/ops/predeploy.sh
```

## 4. Queue workers
1. Copiar config de ejemplo:
- `docs/deploy/SUPERVISOR_WORKER.conf`
2. Ajustar rutas/usuario.
3. Activar:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start sgaon-worker:*
```

### Pausar el correo (#616)
Si el proveedor de correo no puede enviar (sin cupo, claves pendientes), conviene pausar el envío en vez de acumular errores:
```bash
sudo -u www-data php artisan mail:pause
sudo -u www-data php artisan mail:resume --dry-run    # pendientes por tipo, sin enviar
sudo -u www-data php artisan mail:resume              # quita la pausa y envía lo guardado, una sola vez
sudo -u www-data php artisan mail:resume --only=PaymentReceiptMail   # solo algunos tipos
sudo -u www-data php artisan mail:resume --only=MakeupSessionChangedMail --discard   # borrar pendientes viejos
```
- Mientras está en pausa, los avisos (recibos, cargos, recuperativas, invitaciones, renovación) se guardan en `held_mails`.
- Los resúmenes diarios y los recordatorios de pago se descartan: se generan de nuevo al día siguiente.
- `MAIL_OUTBOUND_PAUSED=true` en el .env también pausa; esa pausa solo se quita desde el .env.
- El correo de credenciales de administrador no pasa por la cola y sigue saliendo.

### Logs (#635)
- Instalar la rotación: `sudo install -o root -g root -m 644 docs/deploy/LOGROTATE_sgaon.conf /etc/logrotate.d/sgaon` y comprobar con `sudo logrotate -d /etc/logrotate.d/sgaon`.
- Rota `laravel.log` y `worker.log` a diario, conserva 14 días comprimidos (`laravel.log-AAAAMMDD.gz`).
- No usar `LOG_STACK=daily`: el scheduler corre como root y el archivo del día podría quedar sin permiso de escritura para www-data.
- La cola se limpia sola: `queue:prune-failed` (más de 30 días) y `model:prune` de HeldMail (enviados hace más de 30 días).

## 5. Scheduler
1. Instalar crontab:
```bash
crontab docs/deploy/CRONTAB.example
```
2. Verificar comandos programados:
```bash
php artisan schedule:list
```

## 6. Backups y restore
- Respaldo automático: `db:backup` corre a diario a las 03:30 (requiere el cron de `schedule:run`) y conserva 14 días (`DB_BACKUP_KEEP_DAYS`). Usa solo las credenciales de Laravel: mysqldump corre con `--no-defaults`, así que un `~/.my.cnf` del usuario del cron (en el VPS, el de root) no interfiere. Para confirmar que corrió: `ls storage/backups/db_*` o buscar `Respaldo fallido` en `laravel.log`.
- Los archivos quedan en `storage/backups/db_<conexión>_<fecha>.sql.gz`, con permisos 600. Si el respaldo falla, el comando sale con error y no deja archivo.
- Backup DB manual (antes de cada despliegue):
```bash
sudo -u www-data bash scripts/ops/backup_db.sh
```
- Restore DB:
```bash
bash scripts/ops/restore_db.sh storage/backups/<archivo> --yes
```

### Copia fuera del servidor (#636)
- Cada `db:backup` sube el archivo al disco `backups_offsite` cuando `DB_BACKUP_OFFSITE_DISK=backups_offsite`, verifica que el tamaño coincida y borra las copias externas de más de `DB_BACKUP_OFFSITE_KEEP_DAYS` días (30). Solo borra archivos `db_*.gz`.
- Variables en el .env: `BACKUP_S3_KEY`, `BACKUP_S3_SECRET`, `BACKUP_S3_REGION`, `BACKUP_S3_BUCKET` y, para proveedores que no son AWS (Backblaze B2, etc.), `BACKUP_S3_ENDPOINT` (y `BACKUP_S3_PATH_STYLE=true` si el proveedor lo pide). Prefijo dentro del bucket: `BACKUP_S3_PREFIX` (sgaon).
- La clave solo necesita listar, leer, escribir y borrar en ese bucket.
- Si la subida falla, el respaldo local queda igual y el error va a `laravel.log` ("Respaldo externo fallido").

## 7. Hardening mínimo
- `APP_DEBUG=false`
- HTTPS obligatorio
- Permisos correctos en `storage/` y `bootstrap/cache/`
- Firewall activo
- Credenciales fuertes DB/SMTP

## 8. Validación post deploy
```bash
php artisan about
php artisan migrate:status
php artisan test --filter=RoleAccessTest
php artisan test --filter=UatChecklistTest
php artisan data:reconcile
```

## 9. Rollback operativo
1. Poner en mantenimiento:
```bash
php artisan down
```
2. Restaurar backup:
```bash
bash scripts/ops/restore_db.sh storage/backups/<archivo> --yes
```
3. Levantar app:
```bash
php artisan up
```
