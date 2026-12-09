<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackup;
use App\Support\OffsiteBackup;
use Illuminate\Console\Command;

/** #544: respaldo de la base con las credenciales de Laravel. Corre a diario y antes de cada despliegue. */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup
        {--connection= : Conexión de config/database.php (por defecto, la de la app)}
        {--path= : Carpeta destino (por defecto storage/backups)}
        {--keep= : Días que se conservan los respaldos automáticos; 0 para no borrar}';

    protected $description = 'Respalda la base de datos en storage/backups (gzip, permisos 600) y borra los respaldos viejos. Si hay disco externo (#636), sube una copia.';

    public function handle(): int
    {
        $backup = DatabaseBackup::forDefault($this->option('connection'), $this->option('path'));

        try {
            $file = $backup->create();
        } catch (\Throwable $e) {
            $this->error('Respaldo fallido: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info('Respaldo creado: '.$file.' ('.number_format(filesize($file) / 1024, 1).' KB)');

        $offsite = OffsiteBackup::upload($file);
        $offsite['status'] === OffsiteBackup::FAILED ? $this->warn($offsite['message']) : $this->line($offsite['message']);
        if ($offsite['pruned'] > 0) {
            $this->line('Copias externas viejas borradas: '.$offsite['pruned']);
        }

        $keep = (int) ($this->option('keep') ?? config('database.backup.keep_days', 14));
        $deleted = $backup->prune($keep);
        if ($deleted !== []) {
            $this->line('Respaldos viejos borrados: '.count($deleted));
        }

        return self::SUCCESS;
    }
}
