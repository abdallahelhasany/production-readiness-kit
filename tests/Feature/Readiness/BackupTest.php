<?php

namespace Tests\Feature\Readiness;

use Elhasany\ReadinessKit\Services\ArchiveVerifier;
use Elhasany\ReadinessKit\Services\BackupService;
use Elhasany\ReadinessKit\Support\BackupException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/readiness-backup-'.uniqid();
        File::makeDirectory($this->tmp.'/local', 0755, true);
        File::makeDirectory($this->tmp.'/public', 0755, true);
        touch($this->tmp.'/app.sqlite');

        config([
            'filesystems.disks.local.root' => $this->tmp.'/local',
            'filesystems.disks.public.root' => $this->tmp.'/public',
            'database.connections.bk' => ['driver' => 'sqlite', 'database' => $this->tmp.'/app.sqlite', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'bk',
            'readiness.backup.path' => $this->tmp.'/local/backups',
            'readiness.backup.retention' => 7,
        ]);
        DB::purge('bk');
        Storage::forgetDisk(['local', 'public']);

        Schema::create('notes', function ($t) {
            $t->id();
            $t->text('body');
        });
        DB::table('notes')->insert(['body' => 'remember the milk']);
        Storage::disk('local')->put('documents/a.txt', 'first document');
        Storage::disk('public')->put('uploads/b.txt', 'public upload');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    /** @return list<string> */
    private function entries(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        return $names;
    }

    public function test_it_creates_a_timestamped_archive_with_the_database_and_both_disks(): void
    {
        Carbon::setTestNow('2026-12-03 10:15:30.250');

        $result = app(BackupService::class)->run();

        $this->assertSame('backup-20261203-101530-250.zip', $result->filename());
        $this->assertFileExists($result->path);
        $this->assertEqualsCanonicalizing(
            ['database/database.sqlite', 'storage/local/documents/a.txt', 'storage/public/uploads/b.txt', 'manifest.json'],
            $this->entries($result->path),
        );
        $this->assertSame(4, $result->entries);
    }

    public function test_the_archived_database_is_a_real_copy_with_the_data_in_it(): void
    {
        $result = app(BackupService::class)->run();

        $zip = new ZipArchive;
        $zip->open($result->path);
        File::put($this->tmp.'/restored.sqlite', $zip->getFromName('database/database.sqlite'));
        $this->assertSame('first document', $zip->getFromName('storage/local/documents/a.txt'));
        $zip->close();

        $restored = new \PDO('sqlite:'.$this->tmp.'/restored.sqlite');
        $this->assertSame('remember the milk', $restored->query('select body from notes')->fetchColumn());
    }

    public function test_the_backup_directory_is_not_zipped_into_the_next_backup(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');
        app(BackupService::class)->run();
        Carbon::setTestNow('2026-12-03 10:05:00');
        $second = app(BackupService::class)->run();

        $this->assertEmpty(array_filter($this->entries($second->path), fn ($n) => str_contains($n, 'backups/')));
    }

    public function test_it_can_skip_the_database_or_the_storage(): void
    {
        $storageOnly = app(BackupService::class)->run(database: false);
        $this->assertNotContains('database/database.sqlite', $this->entries($storageOnly->path));

        $dbOnly = app(BackupService::class)->run(storage: false);
        $this->assertSame(['database/database.sqlite', 'manifest.json'], $this->entries($dbOnly->path));
    }

    public function test_it_refuses_an_empty_backup(): void
    {
        $this->expectException(BackupException::class);

        app(BackupService::class)->run(database: false, storage: false);
    }

    public function test_retention_prunes_the_oldest_archives_and_leaves_other_files_alone(): void
    {
        $dir = $this->tmp.'/local/backups';
        File::makeDirectory($dir, 0755, true);
        foreach (['20200101-000000-000', '20200102-000000-000', '20200103-000000-000', '20200104-000000-000'] as $stamp) {
            File::put("{$dir}/backup-{$stamp}.zip", 'old');
        }
        File::put("{$dir}/notes.zip", 'not ours');

        $result = app(BackupService::class)->run(keep: 2);

        $this->assertSame(
            ['backup-20200103-000000-000.zip', 'backup-20200102-000000-000.zip', 'backup-20200101-000000-000.zip'],
            $result->pruned,
        );

        $remaining = array_map('basename', File::glob("{$dir}/*"));
        sort($remaining);

        $this->assertSame(['backup-20200104-000000-000.zip', $result->filename(), 'notes.zip'], $remaining);
    }

    public function test_two_backups_in_the_same_millisecond_do_not_overwrite_each_other(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00.000');

        $a = app(BackupService::class)->run();
        $b = app(BackupService::class)->run();

        $this->assertNotSame($a->path, $b->path);
        $this->assertFileExists($a->path);
        $this->assertFileExists($b->path);
    }

    public function test_a_corrupted_archive_fails_verification(): void
    {
        $result = app(BackupService::class)->run();
        File::put($result->path, substr(File::get($result->path), 0, 80));

        $this->expectException(BackupException::class);

        app(ArchiveVerifier::class)->verify($result->path);
    }

    public function test_a_checksum_that_does_not_match_the_manifest_fails_verification(): void
    {
        $path = $this->tmp.'/forged.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('a.txt', 'real content');
        $zip->addFromString('manifest.json', json_encode([
            'database' => null,
            'files' => [['name' => 'a.txt', 'size' => 12, 'sha256' => str_repeat('0', 64)]],
        ]));
        $zip->close();

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('Checksum mismatch for a.txt');

        app(ArchiveVerifier::class)->verify($path);
    }

    public function test_an_archive_without_a_manifest_fails_verification(): void
    {
        $path = $this->tmp.'/plain.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('a.txt', 'x');
        $zip->close();

        $this->expectException(BackupException::class);

        app(ArchiveVerifier::class)->verify($path);
    }

    public function test_a_failed_backup_leaves_no_partial_file_and_does_not_prune(): void
    {
        $dir = $this->tmp.'/local/backups';
        File::makeDirectory($dir, 0755, true);
        File::put("{$dir}/backup-20200101-000000-000.zip", 'keep me');
        config(['readiness.backup.disks' => ['remote'], 'filesystems.disks.remote' => ['driver' => 's3']]);

        try {
            app(BackupService::class)->run(keep: 1);
            $this->fail('Expected a BackupException.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('not a local disk', $e->getMessage());
        }

        $this->assertSame(['backup-20200101-000000-000.zip'], array_map('basename', File::glob("{$dir}/*")));
    }

    public function test_the_command_reports_success_and_the_archive_is_readable(): void
    {
        $exit = Artisan::call('prod:backup', ['--keep' => 3]);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Backup written', $output);
        $this->assertStringContainsString('every checksum matches the manifest', $output);
        $this->assertCount(1, app(BackupService::class)->archives());
    }

    public function test_the_command_rejects_a_bad_keep_value(): void
    {
        foreach (['0', 'abc', '-1'] as $keep) {
            $this->artisan('prod:backup', ['--keep' => $keep])->assertExitCode(1);
        }
    }

    public function test_the_command_fails_with_a_message_when_the_backup_cannot_be_made(): void
    {
        $this->artisan('prod:backup', ['--no-database' => true, '--no-storage' => true])
            ->expectsOutputToContain('Nothing to back up')
            ->assertExitCode(1);
    }
}
