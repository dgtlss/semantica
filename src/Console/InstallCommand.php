<?php

namespace Dgtlss\Semantica\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'semantica:install';

    protected $description = 'Publish missing configuration and migrations without overwriting edits';

    public function handle(): int
    {
        foreach (['semantica-config', 'semantica-migrations'] as $tag) {
            if ($this->call('vendor:publish', ['--tag' => $tag])) {
                return 1;
            }
        }
        $this->info('Review config/semantica.php, configure your provider, then run php artisan migrate.');

        return 0;
    }
}
