<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

/** #544: respaldo y restauración de la base con las credenciales de Laravel. */
class DatabaseBackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/sgaon-backup-test-'.uniqid();
        File::ensureDirectoryExists($this->dir.'/out');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_sqlite_backup_is_gzipped_private_and_identical(): void
    {
        $db = $this->makeSqlite('original');

        $this->artisan('db:backup', ['--connection' => 'backup_sqlite', '--path' => $this->dir.'/out'])
            ->assertSuccessful();

        $files = glob($this->dir.'/out/db_backup_sqlite_*.sqlite.gz');
        $this->assertCount(1, $files);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($files[0])), -4));
        $this->assertSame(file_get_contents($db), gzdecode(file_get_contents($files[0])));
    }

    /** #564: --no-defaults va primero para que ~/.my.cnf (p. ej. el de root en el cron) no pise MYSQL_PWD. */
    public function test_mysql_backup_passes_password_by_env_and_verifies_footer(): void
    {
        $this->fakeBinary('mysqldump', <<<'SH'
            [ "$1" = "--no-defaults" ] || { echo "missing --no-defaults as first argument" >&2; exit 6; }
            [ "$2" = "--help" ] && { echo "  --set-gtid-purged=name"; exit 0; }
            for arg in "$@"; do case "$arg" in *secret*) echo "password in args" >&2; exit 9;; esac; done
            case " $* " in *" --set-gtid-purged=OFF "*) ;; *) echo "missing gtid flag" >&2; exit 7;; esac
            [ "$MYSQL_PWD" = 'secret "q" $x' ] || { echo "bad MYSQL_PWD" >&2; exit 8; }
            echo "-- MySQL dump"
            echo "CREATE TABLE t (id int);"
            echo "-- Dump completed on 2026-11-26"
            SH);
        $this->mysqlConnection('secret "q" $x');

        $this->artisan('db:backup', ['--connection' => 'backup_mysql', '--path' => $this->dir.'/out'])
            ->assertSuccessful();

        $files = glob($this->dir.'/out/db_backup_mysql_*.sql.gz');
        $this->assertCount(1, $files);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($files[0])), -4));
        $this->assertStringContainsString('-- Dump completed', gzdecode(file_get_contents($files[0])));
        $this->assertSame([], glob($this->dir.'/out/*.partial'));
    }

    public function test_mysql_backup_fails_and_leaves_no_file_when_mysqldump_fails(): void
    {
        $this->fakeBinary('mysqldump', <<<'SH'
            echo "-- MySQL dump"
            echo "mysqldump: Got error: 1045: Access denied" >&2
            exit 2
            SH);
        $this->mysqlConnection('wrong');

        $this->artisan('db:backup', ['--connection' => 'backup_mysql', '--path' => $this->dir.'/out'])
            ->expectsOutputToContain('Access denied')
            ->assertFailed();

        $this->assertSame([], glob($this->dir.'/out/*'));
    }

    public function test_mysql_backup_fails_when_dump_is_truncated(): void
    {
        $this->fakeBinary('mysqldump', <<<'SH'
            echo "-- MySQL dump"
            echo "INSERT INTO t VALUES (1"
            SH);
        $this->mysqlConnection('secret');

        $this->artisan('db:backup', ['--connection' => 'backup_mysql', '--path' => $this->dir.'/out'])
            ->expectsOutputToContain('incompleto')
            ->assertFailed();

        $this->assertSame([], glob($this->dir.'/out/*'));
    }

    public function test_prune_only_removes_old_own_backups(): void
    {
        $this->makeSqlite('x');
        $out = $this->dir.'/out';
        file_put_contents($old = $out.'/db_backup_sqlite_20250101_000000.sqlite.gz', 'old');
        touch($old, now()->subDays(20)->getTimestamp());
        file_put_contents($manual = $out.'/predeploy_manual.sql.gz', 'manual');
        touch($manual, now()->subDays(20)->getTimestamp());
        file_put_contents($recent = $out.'/db_backup_sqlite_20261120_000000.sqlite.gz', 'recent');
        touch($recent, now()->subDays(3)->getTimestamp());

        $this->artisan('db:backup', ['--connection' => 'backup_sqlite', '--path' => $out, '--keep' => 14])
            ->assertSuccessful();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($manual);
        $this->assertFileExists($recent);
        $this->assertCount(2, glob($out.'/db_*.gz'));
    }

    public function test_sqlite_restore_round_trip(): void
    {
        $db = $this->makeSqlite('before');
        $this->artisan('db:backup', ['--connection' => 'backup_sqlite', '--path' => $this->dir.'/out', '--keep' => 0])
            ->assertSuccessful();
        $backup = glob($this->dir.'/out/*.gz')[0];

        (new PDO('sqlite:'.$db))->exec("UPDATE notes SET body = 'after'");

        $this->artisan('db:restore', ['file' => $backup, '--connection' => 'backup_sqlite', '--force' => true])
            ->assertSuccessful();

        $this->assertSame('before', (new PDO('sqlite:'.$db))->query('SELECT body FROM notes')->fetchColumn());
    }

    public function test_mysql_restore_streams_decompressed_dump_with_env_password(): void
    {
        $received = $this->dir.'/received.sql';
        $this->fakeBinary('mysql', <<<SH
            [ "\$1" = "--no-defaults" ] || exit 6
            [ "\$MYSQL_PWD" = 'secret' ] || exit 8
            cat > '{$received}'
            SH);
        $this->mysqlConnection('secret');
        file_put_contents($dump = $this->dir.'/dump.sql.gz', gzencode("CREATE TABLE t (id int);\n-- Dump completed\n"));

        $this->artisan('db:restore', ['file' => $dump, '--connection' => 'backup_mysql', '--force' => true])
            ->assertSuccessful();

        $this->assertStringContainsString('CREATE TABLE t', file_get_contents($received));
    }

    public function test_restore_asks_for_confirmation(): void
    {
        $this->makeSqlite('x');
        file_put_contents($file = $this->dir.'/x.sqlite', 'x');

        $this->artisan('db:restore', ['file' => $file, '--connection' => 'backup_sqlite'])
            ->expectsConfirmation('Se sobrescribirán los datos actuales con '.$file.'. ¿Continuar?', 'no')
            ->assertFailed();
    }

    public function test_backup_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'db:backup'));

        $this->assertCount(1, $events);
        $this->assertSame('30 3 * * *', $events->first()->expression);
    }

    private function makeSqlite(string $body): string
    {
        $path = $this->dir.'/app.sqlite';
        @unlink($path);
        $pdo = new PDO('sqlite:'.$path);
        $pdo->exec('CREATE TABLE notes (body TEXT)');
        $pdo->exec("INSERT INTO notes (body) VALUES ('{$body}')");
        config(['database.connections.backup_sqlite' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '']]);

        return $path;
    }

    private function mysqlConnection(string $password): void
    {
        config(['database.connections.backup_mysql' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'sgaon',
            'username' => 'sgaon', 'password' => $password, 'unix_socket' => '',
        ]]);
    }

    private function fakeBinary(string $name, string $body): void
    {
        $path = $this->dir.'/bin-'.$name;
        file_put_contents($path, "#!/usr/bin/env bash\n".$body."\n");
        chmod($path, 0755);
        config(["database.backup.{$name}" => $path]);
    }
}
