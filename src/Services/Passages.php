<?php

namespace Dgtlss\Semantica\Services;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final class Passages
{
    /** @return list<string> */
    public static function split(Model $record): array
    {
        $options = method_exists($record, 'embeddingOptions') ? $record->embeddingOptions() : config('semantica.chunking', []);
        $size = $options['chunk_size'] ?? 8000;
        $overlap = $options['overlap'] ?? 0;
        $strategy = $options['strategy'] ?? 'paragraph';
        if (! is_int($size) || ! is_int($overlap) || $size < 1 || $size > 8000 || $overlap < 0 || $overlap >= $size || ! in_array($strategy, ['paragraph', 'sentence', 'word', 'fixed'], true)) {
            throw new InvalidArgumentException('Expected chunk_size 1–8000, smaller non-negative overlap and a supported chunk strategy.');
        }
        $text = EmbeddingService::text($record);
        $chunks = [];
        $length = mb_strlen($text);
        for ($start = 0; $start < $length;) {
            $piece = mb_substr($text, $start, $size);
            $take = mb_strlen($piece);
            if ($start + $take < $length && $strategy !== 'fixed') {
                $patterns = match ($strategy) {
                    'paragraph' => ['/\n/u', '/[.!?。！？](?=\s)/u', '/\s/u'],
                    'sentence' => ['/[.!?。！？](?=\s)/u', '/\s/u'],
                    default => ['/\s/u'],
                };
                foreach ($patterns as $pattern) {
                    $n = preg_match_all($pattern, $piece, $found, PREG_OFFSET_CAPTURE);
                    if (! $n) {
                        continue;
                    }
                    [$delimiter,$position] = $found[0][$n - 1];
                    $cut = mb_strlen(substr($piece, 0, $position + strlen($delimiter)));
                    if ($cut > max($overlap, $size / 3)) {
                        $take = $cut;
                        break;
                    }
                }
            }
            $passage = EmbeddingService::normalize(mb_substr($piece, 0, $take));
            if ($passage !== '') {
                $chunks[] = $passage;
            }
            if ($start + $take >= $length) {
                break;
            }
            $start += $take - $overlap;
        }

        return $chunks;
    }
}
