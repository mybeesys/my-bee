<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class Deploy extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:deploy';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clear caches, rebuild Filament component cache, and optimize for production';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->ensureDeployPathsAreWritable()) {
            return self::FAILURE;
        }

        self::artisan('filament:clear-cached-components');
        self::artisan('icons:clear');
//        self::artisan('opcache:clear');
        self::artisan('optimize:clear');

//        self::artisan('migrate:fresh --seed');

        try {
            self::artisan('filament:assets');
        } catch (\Throwable $exception) {
            $this->error('filament:assets skipped: '.$exception->getMessage());
        }

        if ($this->runArtisan('filament:cache-components') !== self::SUCCESS) {
            $this->error('Filament panel cache was not rebuilt. Web requests may use stale tenant.php (404 on new pages, missing sidebar items).');
            $this->line('Fix permissions then re-run: sudo chown -R www-data:www-data bootstrap/cache storage public/js');

            return self::FAILURE;
        }

        self::artisan('icons:cache');
        self::artisan('optimize');
//        self::artisan('opcache:compile --force');

        $this->info('Deployment Finished');

        return self::SUCCESS;
    }

    protected function ensureDeployPathsAreWritable(): bool
    {
        $paths = [
            base_path('bootstrap/cache'),
            base_path('bootstrap/cache/filament/panels'),
            storage_path(),
            public_path('js'),
        ];

        foreach ($paths as $path) {
            if (! is_dir($path)) {
                if (! @mkdir($path, 0775, true) && ! is_dir($path)) {
                    $this->error("Cannot create directory: {$path}");

                    return false;
                }
            }

            if (! is_writable($path)) {
                $this->error("Not writable by the PHP user: {$path}");
                $this->line('Example fix: sudo chown -R www-data:www-data bootstrap/cache storage public/js');

                return false;
            }
        }

        return true;
    }

    protected function runArtisan(string $command, array $parameters = []): int
    {
        $this->alert("Executing {$command} command");

        $exit = Artisan::call($command, $parameters);
        $output = Artisan::output();

        if ($output !== '') {
            $this->info($output);
        }

        return $exit === 0 ? self::SUCCESS : self::FAILURE;
    }

    protected function artisan($command, $parameters = []): void
    {
        $this->runArtisan($command, $parameters);
    }
}
