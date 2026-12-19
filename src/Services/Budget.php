<?php

namespace Dgtlss\Semantica\Services;

use Dgtlss\Semantica\Events\BudgetExceeded;
use Dgtlss\Semantica\Events\BudgetWarning;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class Budget
{
    public static function tokens(string $text): int
    {
        return max(1, (int) ceil(strlen($text) / 4));
    }

    /** @return array{float,string}|null */
    public static function price(string $name, int $tokens): ?array
    {
        $rate = config('semantica.pricing', [])[$name] ?? null;
        if (! isset($rate['per_million'],$rate['currency']) || ! is_numeric($rate['per_million']) || $rate['per_million'] < 0 || ! preg_match('/^[A-Z]{3}$/', $rate['currency'])) {
            return null;
        }

        return [$tokens * $rate['per_million'] / 1000000, $rate['currency']];
    }

    public static function reserve(string $provider, string $model, string $text): ?int
    {
        $budget = config('semantica.budget', []);
        if (! isset($budget['daily']) && ! isset($budget['monthly'])) {
            return null;
        }
        $price = self::price("$provider:$model", self::tokens($text));
        if (! $price || $price[1] !== ($budget['currency'] ?? null)) {
            throw new RuntimeException('Set a matching price and currency before using a budget.');
        }
        [$cost,$currency] = $price;
        $action = $budget['action'] ?? 'pause';
        if (! in_array($action, ['pause', 'warn'], true)) {
            throw new RuntimeException('Budget action must be pause or warn.');
        }

        return Cache::lock('semantica:budget:'.$currency, 30)->block(10, function () use ($budget, $cost, $provider, $model, $currency, $action) {
            foreach (['daily' => now()->startOfDay(), 'monthly' => now()->startOfMonth()] as $period => $start) {
                if (! isset($budget[$period])) {
                    continue;
                }
                $limit = $budget[$period];
                if (! is_numeric($limit) || $limit < 0) {
                    throw new RuntimeException('Invalid budget limit.');
                }
                $limit = (float) $limit;
                $spent = (float) DB::table('semantica_usage')->where('currency', $currency)->where('created_at', '>=', $start)->sum('cost');
                $projected = round($spent + $cost, 12);
                if ($projected > $limit) {
                    event(new BudgetExceeded($period, $limit, $projected, $currency));
                    if ($action === 'pause') {
                        throw new RuntimeException("Embedding paused by $period budget.");
                    }
                }
                foreach ($budget['warnings'] ?? [80] as $level) {
                    if (! is_int($level) || $level < 1 || $level > 100) {
                        throw new RuntimeException('Budget warnings must be whole percentages from 1 to 100.');
                    }
                    $line = $limit * $level / 100;
                    if ($spent < $line && $projected >= $line) {
                        event(new BudgetWarning($period, $limit, $projected, $currency, $level));
                    }
                }
            }

            return DB::table('semantica_usage')->insertGetId(compact('provider', 'model', 'cost', 'currency') + ['estimated' => true, 'created_at' => now()]);
        });
    }

    public static function finish(?int $id, string $provider, string $model, ?int $tokens): void
    {
        if ($id === null && ! config('semantica.usage')) {
            return;
        }
        if ($id !== null && $tokens === null) {
            return;
        }
        [$cost,$currency] = $tokens === null ? [null, null] : (self::price("$provider:$model", $tokens) ?? [null, null]);
        $data = compact('tokens', 'cost', 'currency') + ['estimated' => false];
        if ($id !== null) {
            DB::table('semantica_usage')->where('id', $id)->update($data);
        } else {
            DB::table('semantica_usage')->insert($data + compact('provider', 'model') + ['created_at' => now()]);
        }
    }
}
