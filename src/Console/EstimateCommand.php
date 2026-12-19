<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Services\Budget;
use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Services\Passages;
use Illuminate\Console\Command;
use Throwable;

class EstimateCommand extends Command
{
    protected $signature = 'semantica:estimate {model}';

    protected $description = 'Estimate full rebuild requests, tokens and cost offline';

    public function handle(EmbeddingService $service): int
    {
        try {
            $name = $this->argument('model');
            if (! is_string($name)) {
                return 1;
            }
            $tokens = $calls = $records = 0;
            foreach (IndexCommand::model($name)->newQuery()->lazyById() as $model) {
                $records++;
                foreach (Passages::split($model) as $part) {
                    $calls++;
                    $tokens += Budget::tokens($part);
                }
            }
            $profile = $service->profile();
            $id = $profile['provider'].':'.$profile['model'];
            $price = Budget::price($id, $tokens);
            $this->line("$id · $records records · $calls requests · approximately $tokens tokens");
            $this->line($price ? sprintf('Estimated cost %.8f %s', ...$price) : 'Cost unknown. Configure semantica.pricing.');
            $this->comment('Estimate uses four UTF-8 bytes per token, before caching, retries or failover.');

            return 0;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }
}
