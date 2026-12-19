<?php

namespace Dgtlss\Semantica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use InvalidArgumentException;

/** @property array<float> $embedding
 * @property string $embeddable_id
 * @property string $embeddable_type
 * @property int $part
 * @property int $parts
 * @property float $score
 * @property string $fingerprint */
class Embedding extends Model
{
    protected $table = 'semantica_embeddings';

    protected $guarded = [];

    protected $casts = ['embedding' => 'array'];

    protected $hidden = ['embedding', 'fingerprint'];

    /** @return MorphTo<Model,$this> */
    public function embeddable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @param array<mixed> $vector */
    public static function norm(array $vector, int $size): float
    {
        if (count($vector) !== $size || ! array_is_list($vector)) {
            throw new InvalidArgumentException('Unexpected embedding dimensions.');
        }
        $sum = 0.0;
        foreach ($vector as $v) {
            if (! is_int($v) && ! is_float($v)) {
                throw new InvalidArgumentException('Non-numeric embedding.');
            }
            $sum += $v * $v;
        }
        if (! is_finite($sum) || $sum <= 0) {
            throw new InvalidArgumentException('Invalid embedding norm.');
        }

        return sqrt($sum);
    }

    /** @param array<float> $a
     * @param array<float> $b */
    public static function cosineSimilarity(array $a, array $b): float
    {
        $size = count($a);
        $den = self::norm($a, $size) * self::norm($b, $size);
        $dot = 0.0;
        foreach ($a as $i => $v) {
            $dot += $v * $b[$i];
        }

        return max(-1, min(1, $dot / $den));
    }
}
