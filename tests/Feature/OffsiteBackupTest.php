<?php

namespace Tests\Feature;

use App\Support\OffsiteBackup;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PDO;
use RuntimeException;
use Tests\TestCase;

/** #636: copia de cada respaldo fuera del servidor. */
class OffsiteBackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/sgaon-offsite-test-'.uniqid();
        File::ensureDirectoryExists($this->dir.'/out');
        $pdo = new PDO('sqlite:'.$this->dir.'/app.sqlite');
        $pdo->exec('CREATE TABLE notes (body TEXT)');
        config(['database.connections.backup_sqlite' => ['driver' => 'sqlite', 'database' => $this->dir.'/app.sqlite', 'prefix' => '']]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function backup(): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('db:backup', ['--connection' => 'backup_sqlite', '--path' => $this->dir.'/out']);
    }

    public function test_without_offsite_disk_the_local_backup_works_as_before(): void
    {
        config(['database.backup.offsite_disk' => null]);
        Log::spy();

        $this->backup()->expectsOutputToContain('Copia externa desactivada')->assertSuccessful();

        $this->assertCount(1, glob($this->dir.'/out/db_*.gz'));
        Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'Respaldo externo desactivado'));
    }

    public function test_backup_is_uploaded_with_the_same_size(): void
    {
        config(['database.backup.offsite_disk' => 'backups_offsite']);
        $disk = Storage::fake('backups_offsite');

        $this->backup()->expectsOutputToContain('Copia externa subida')->assertSuccessful();

        $local = glob($this->dir.'/out/db_*.gz')[0];
        $disk->assertExists(basename($local));
        $this->assertSame(filesize($local), $disk->size(basename($local)));
    }

    public function test_old_offsite_copies_are_pruned_and_other_files_are_kept(): void
    {
        config(['database.backup.offsite_disk' => 'backups_offsite', 'database.backup.offsite_keep_days' => 30]);
        $disk = Storage::fake('backups_offsite');
        $disk->put('db_mysql_20261001_033000.sql.gz', 'viejo');
        $disk->put('db_mysql_20261201_033000.sql.gz', 'reciente');
        $disk->put('otro-archivo.txt', 'no es un respaldo');
        touch($disk->path('db_mysql_20261001_033000.sql.gz'), now()->subDays(40)->getTimestamp());
        touch($disk->path('otro-archivo.txt'), now()->subDays(40)->getTimestamp());

        $this->backup()->expectsOutputToContain('Copias externas viejas borradas: 1')->assertSuccessful();

        $disk->assertMissing('db_mysql_20261001_033000.sql.gz');
        $disk->assertExists('db_mysql_20261201_033000.sql.gz');
        $disk->assertExists('otro-archivo.txt');
    }

    public function test_upload_failure_keeps_the_local_backup_and_is_logged(): void
    {
        config(['database.backup.offsite_disk' => 'backups_offsite']);
        $broken = Mockery::mock(Filesystem::class);
        $broken->shouldReceive('writeStream')->andThrow(new RuntimeException('bucket inaccesible'));
        Storage::set('backups_offsite', $broken);
        Log::spy();

        $this->backup()->expectsOutputToContain('Copia externa fallida: bucket inaccesible')->assertSuccessful();

        $this->assertCount(1, glob($this->dir.'/out/db_*.gz'));
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Respaldo externo fallido' && $context['error'] === 'bucket inaccesible');
    }

    public function test_size_mismatch_counts_as_failure(): void
    {
        config(['database.backup.offsite_disk' => 'backups_offsite']);
        $file = $this->dir.'/db_x.sql.gz';
        file_put_contents($file, str_repeat('a', 100));
        $partial = Mockery::mock(Filesystem::class);
        $partial->shouldReceive('writeStream')->andReturnTrue();
        $partial->shouldReceive('size')->andReturn(50);
        Storage::set('backups_offsite', $partial);

        $result = OffsiteBackup::upload($file);

        $this->assertSame(OffsiteBackup::FAILED, $result['status']);
        $this->assertStringContainsString('no coincide', $result['message']);
    }
}
