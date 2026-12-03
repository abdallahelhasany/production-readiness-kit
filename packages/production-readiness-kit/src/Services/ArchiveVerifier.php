<?php

namespace Elhasany\ReadinessKit\Services;

use Elhasany\ReadinessKit\Support\BackupException;
use ZipArchive;

final class ArchiveVerifier
{
    /**
     * Re-open the archive, check its structure, and re-hash every entry against the manifest.
     *
     * @return int number of entries in the archive, manifest included
     */
    public function verify(string $path): int
    {
        $zip = new ZipArchive;
        $opened = $zip->open($path, ZipArchive::CHECKCONS);

        if ($opened !== true) {
            throw new BackupException("Archive is not readable (zip error {$opened}).");
        }

        try {
            $raw = $zip->getFromName('manifest.json');
            $manifest = is_string($raw) ? json_decode($raw, true) : null;

            if (! is_array($manifest) || ! isset($manifest['files']) || ! is_array($manifest['files'])) {
                throw new BackupException('Archive has no valid manifest.json.');
            }

            if ($zip->numFiles !== count($manifest['files']) + 1) {
                throw new BackupException('Archive entry count does not match the manifest.');
            }

            foreach ($manifest['files'] as $file) {
                $this->verifyEntry($zip, (string) $file['name'], (int) $file['size'], (string) $file['sha256']);
            }

            $database = $manifest['database'] ?? null;

            if (is_array($database) && ($database['driver'] ?? '') === 'sqlite') {
                $head = (string) $zip->getFromName((string) $database['entry'], 15);

                if ($head !== 'SQLite format 3') {
                    throw new BackupException('The database entry is not a SQLite file.');
                }
            }

            return $zip->numFiles;
        } finally {
            $zip->close();
        }
    }

    private function verifyEntry(ZipArchive $zip, string $name, int $size, string $sha256): void
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            throw new BackupException("Archive is missing {$name}.");
        }

        if ($stat['size'] !== $size) {
            throw new BackupException("Size mismatch for {$name}.");
        }

        $stream = $zip->getStream($name);

        if ($stream === false) {
            throw new BackupException("Cannot read {$name} from the archive.");
        }

        $hash = hash_init('sha256');
        hash_update_stream($hash, $stream);
        fclose($stream);

        if (! hash_equals($sha256, hash_final($hash))) {
            throw new BackupException("Checksum mismatch for {$name}.");
        }
    }
}
