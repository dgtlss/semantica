<?php

namespace Dgtlss\Semantica\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UsageCommand extends Command
{
    protected $signature = 'semantica:usage {--since=}';

    protected $description = 'Report recorded embedding calls, tokens and priced usage';

    public function handle(): int
    {
        $query = DB::table('semantica_usage');
        if ($since = $this->option('since')) {
            $query->where('created_at', '>=', $since);
        }
        $rows = $query->selectRaw('provider,model,currency,count(*) as calls,sum(tokens) as tokens,count(*)-count(tokens) as unknown,sum(cost) as estimated, sum(case when estimated then 1 else 0 end) as reservations')->groupBy('provider', 'model', 'currency')->get();
        $this->table(['Provider', 'Model', 'Currency', 'Calls', 'Tokens', 'Unknown calls', 'Estimate', 'Token estimates'], $rows->map(fn ($r) => (array) $r)->all());

        return 0;
    }
}
