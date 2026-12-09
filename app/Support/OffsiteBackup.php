<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * #636: copia de cada respaldo a un almacenamiento externo (disco DB_BACKUP_OFFSITE_DISK).
 * Sin disco configurado no hace nada. Un fallo al subir no afecta el respaldo local: queda en el log.
 */
final class OffsiteBackup
{
    public const SKIPPED = 'skipped';

    public const UPLOADED = 'uploaded';

    public const FAILED = 'failed';

    /** @return array{status: string, message: string, pruned: int} */
    public static function upload(string $file): array
    {
        $diskName = config('database.backup.offsite_disk');
        if (blank($diskName)) {
            Log::info('Respaldo externo desactivado: el respaldo quedó solo en el servidor.', ['file' => basename($file)]);

            return ['status' => self::SKIPPED, 'message' => 'Copia externa desactivada (DB_BACKUP_OFFSITE_DISK vacío).', 'pruned' => 0];
        }

        try {
            $disk = Storage::disk($diskName);
            $name = basename($file);
            $stream = fopen($file, 'rb');
            try {
                $disk->writeStream($name, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $local = filesize($file);
            $remote = $disk->size($name);
            if ($remote !== $local) {
                throw new RuntimeException("El tamaño no coincide: local {$local} bytes, externo {$remote} bytes.");
            }

            $pruned = self::prune($disk, (int) config('database.backup.offsite_keep_days', 30));

            return ['status' => self::UPLOADED, 'message' => "Copia externa subida ({$name}, {$remote} bytes).", 'pruned' => $pruned];
        } catch (Throwable $exception) {
            Log::error('Respaldo externo fallido', ['file' => basename($file), 'error' => $exception->getMessage()]);

            return ['status' => self::FAILED, 'message' => 'Copia externa fallida: '.$exception->getMessage(), 'pruned' => 0];
        }
    }

    /** Borra los respaldos externos de más de $days días. Solo toca archivos db_*.gz. */
    private static function prune(Filesystem $disk, int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        $limit = now()->subDays($days)->getTimestamp();
        $deleted = 0;
        foreach ($disk->files() as $path) {
            if (preg_match('/^db_.*\.gz$/', basename($path)) && $disk->lastModified($path) < $limit) {
                $disk->delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }
}
