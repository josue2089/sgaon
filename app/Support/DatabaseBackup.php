<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * #544: respaldo y restauración de la base con las credenciales que usa Laravel (config/database.php),
 * no leyendo el .env a mano: así funcionan las claves con comillas o caracteres especiales.
 * La clave va por MYSQL_PWD, nunca en la línea de comando ni en la salida.
 *
 * #564: --no-defaults (siempre el primer argumento) hace que mysqldump y mysql no lean ~/.my.cnf ni /etc/mysql.
 * El scheduler corre como root y /root/.my.cnf trae otra clave en [client], que pisa MYSQL_PWD.
 */
class DatabaseBackup
{
    public const PREFIX = 'db_';

    private const DUMP_FOOTER = '-- Dump completed';

    public function __construct(private readonly string $connection, private readonly string $directory) {}

    public static function forDefault(?string $connection = null, ?string $directory = null): self
    {
        return new self(
            $connection ?: (string) config('database.default'),
            $directory ?: (string) config('database.backup.path', storage_path('backups')),
        );
    }

    public function driver(): string
    {
        return (string) $this->config()['driver'];
    }

    /** Crea el respaldo y devuelve la ruta. Si algo falla, borra el archivo parcial y lanza la excepción. */
    public function create(): string
    {
        if (! is_dir($this->directory) && ! mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw new RuntimeException("No se pudo crear la carpeta de respaldos: {$this->directory}");
        }

        $config = $this->config();
        $name = self::PREFIX.$this->connection.'_'.Carbon::now()->format('Ymd_His');
        $partial = $this->directory.'/'.$name.'.partial';

        try {
            $extension = match ($config['driver']) {
                'sqlite' => $this->dumpSqlite($config, $partial),
                'mysql', 'mariadb' => $this->dumpMysql($config, $partial),
                default => throw new RuntimeException("Motor no soportado para respaldo: {$config['driver']}"),
            };
        } catch (\Throwable $e) {
            @unlink($partial);
            throw $e;
        }

        $final = $this->directory.'/'.$name.$extension;
        rename($partial, $final);
        chmod($final, 0600);

        return $final;
    }

    /** Borra respaldos propios (prefijo db_) con más de $days días. Devuelve las rutas borradas. */
    public function prune(int $days): array
    {
        if ($days < 1 || ! is_dir($this->directory)) {
            return [];
        }

        $limit = Carbon::now()->subDays($days)->getTimestamp();
        $deleted = [];
        foreach (glob($this->directory.'/'.self::PREFIX.'*.gz') ?: [] as $file) {
            if (filemtime($file) < $limit && @unlink($file)) {
                $deleted[] = $file;
            }
        }

        return $deleted;
    }

    /** Restaura un respaldo .sql.gz, .sql, .sqlite.gz o .sqlite sobre la conexión. */
    public function restore(string $file): void
    {
        if (! is_file($file)) {
            throw new RuntimeException("No existe el archivo: {$file}");
        }

        $config = $this->config();
        $gzip = str_ends_with($file, '.gz');

        if ($config['driver'] === 'sqlite') {
            $target = $this->sqlitePath($config);
            $this->copyStream($gzip ? 'compress.zlib://'.$file : $file, $target);

            return;
        }

        if (! in_array($config['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Motor no soportado para restaurar: {$config['driver']}");
        }

        $input = fopen($gzip ? 'compress.zlib://'.$file : $file, 'rb');
        if ($input === false) {
            throw new RuntimeException("No se pudo abrir el archivo: {$file}");
        }

        try {
            $process = new Process(
                [$this->binary('mysql'), '--no-defaults', ...$this->mysqlConnectionArgs($config), (string) $config['database']],
                null,
                ['MYSQL_PWD' => (string) ($config['password'] ?? '')],
                $input,
                null,
            );
            $process->run();
        } finally {
            fclose($input);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysql terminó con código '.$process->getExitCode().': '.trim($process->getErrorOutput()));
        }
    }

    private function config(): array
    {
        $config = config("database.connections.{$this->connection}");
        if (! is_array($config) || empty($config['driver'])) {
            throw new RuntimeException("La conexión {$this->connection} no está configurada.");
        }

        return $config;
    }

    private function sqlitePath(array $config): string
    {
        $path = (string) ($config['database'] ?? '');
        if ($path === '' || $path === ':memory:' || str_contains($path, 'mode=memory')) {
            throw new RuntimeException('La base SQLite está en memoria: no hay archivo que respaldar.');
        }

        return $path;
    }

    private function dumpSqlite(array $config, string $partial): string
    {
        $source = $this->sqlitePath($config);
        if (! is_file($source)) {
            throw new RuntimeException("No existe la base SQLite: {$source}");
        }

        $this->copyStream($source, 'compress.zlib://'.$partial);

        return '.sqlite.gz';
    }

    private function dumpMysql(array $config, string $partial): string
    {
        $process = new Process(
            [
                $this->binary('mysqldump'),
                '--no-defaults',
                ...$this->mysqlConnectionArgs($config),
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--no-tablespaces',
                ...$this->gtidArgs(),
                '--databases',
                (string) $config['database'],
            ],
            null,
            ['MYSQL_PWD' => (string) ($config['password'] ?? '')],
            null,
            null,
        );

        $out = gzopen($partial, 'wb6');
        if ($out === false) {
            throw new RuntimeException("No se pudo escribir {$partial}");
        }

        $tail = '';
        $errors = '';
        try {
            $process->run(function (string $type, string $buffer) use ($out, &$tail, &$errors) {
                if ($type === Process::ERR) {
                    $errors .= $buffer;

                    return;
                }
                gzwrite($out, $buffer);
                $tail = substr($tail.$buffer, -512);
            });
        } finally {
            gzclose($out);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysqldump terminó con código '.$process->getExitCode().': '.trim($errors));
        }

        // Un dump cortado puede salir con código 0 si el proceso muere a medias: la última línea lo confirma.
        if (! str_contains($tail, self::DUMP_FOOTER)) {
            throw new RuntimeException('El respaldo quedó incompleto: falta la línea "'.self::DUMP_FOOTER.'".');
        }

        return '.sql.gz';
    }

    /**
     * El mysqldump de MySQL 8 pide el permiso RELOAD (FLUSH TABLES) para leer los GTID si no se desactiva.
     * El de MariaDB no conoce la opción, así que solo se pasa si aparece en la ayuda.
     */
    private function gtidArgs(): array
    {
        $help = new Process([$this->binary('mysqldump'), '--no-defaults', '--help']);
        $help->run();

        return str_contains($help->getOutput(), 'set-gtid-purged') ? ['--set-gtid-purged=OFF'] : [];
    }

    private function mysqlConnectionArgs(array $config): array
    {
        $args = [];
        if (! empty($config['unix_socket'])) {
            $args[] = '--socket='.$config['unix_socket'];
        } else {
            $args[] = '--host='.($config['host'] ?? '127.0.0.1');
            $args[] = '--port='.($config['port'] ?? 3306);
        }
        $args[] = '--user='.($config['username'] ?? '');

        return $args;
    }

    private function binary(string $name): string
    {
        return (string) (config("database.backup.{$name}") ?: $name);
    }

    private function copyStream(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = $in ? fopen($to, 'wb') : false;
        if (! $in || ! $out) {
            $in && fclose($in);
            throw new RuntimeException('No se pudo copiar el archivo de la base.');
        }

        try {
            if (stream_copy_to_stream($in, $out) === false) {
                throw new RuntimeException('No se pudo copiar el archivo de la base.');
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }
}
