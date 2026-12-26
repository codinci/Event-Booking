<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand as BaseServeCommand;
use Illuminate\Support\Facades\File;

/**
 * Starts the built-in server with OPcache, which PHP leaves off on the command
 * line. Compiled files are also kept on disk: a page needs hundreds of PHP
 * files, and opening them all after a restart takes seconds on Windows, where
 * antivirus software scans each one.
 *
 * Edits still show up, because OPcache keeps checking file modification times.
 */
class ServeCommand extends BaseServeCommand
{
    /**
     * @return array<array-key, mixed>
     */
    protected function serverCommand(): array
    {
        $command = parent::serverCommand();

        // Right before "-S": on Linux another PHP process comes first and starts this one.
        array_splice($command, (int) array_search('-S', $command, true), 0, $this->opcacheOptions());

        return $command;
    }

    /**
     * @return list<string>
     */
    private function opcacheOptions(): array
    {
        $options = ['-d', 'opcache.enable_cli=1'];

        // Respect a location chosen in php.ini.
        if (ini_get('opcache.file_cache')) {
            return $options;
        }

        // Inside this directory PHP separates entries by build and path, so a
        // container that shares the folder never reads the host's entries.
        $directory = storage_path('framework/cache/opcache');
        File::ensureDirectoryExists($directory);

        // PHP refuses to start with a cache directory that it cannot use.
        if (! is_writable($directory)) {
            return $options;
        }

        return [...$options, '-d', 'opcache.file_cache="'.$directory.'"'];
    }
}
