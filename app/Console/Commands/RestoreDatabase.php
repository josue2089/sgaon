<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackup;
use Illuminate\Console\Command;

/** #544: restaura un respaldo creado con db:backup (o un .sql/.sql.gz) con las credenciales de Laravel. */
class RestoreDatabase extends Command
{
    protected $signature = 'db:restore
        {file : Archivo .sql.gz, .sql, .sqlite.gz o .sqlite}
        {--connection= : Conexión de config/database.php (por defecto, la de la app)}
        {--force : No pedir confirmación}';

    protected $description = 'Restaura la base desde un respaldo. Sobrescribe los datos actuales.';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $backup = DatabaseBackup::forDefault($this->option('connection'));

        if (! $this->option('force') && ! $this->confirm("Se sobrescribirán los datos actuales con {$file}. ¿Continuar?")) {
            $this->line('Cancelado.');

            return self::FAILURE;
        }

        try {
            $backup->restore($file);
        } catch (\Throwable $e) {
            $this->error('Restauración fallida: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Base restaurada desde '.$file);

        return self::SUCCESS;
    }
}
