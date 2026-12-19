<?php

namespace Dgtlss\Semantica\Facades;

use Laravel\Ai\AnonymousAgent;
use RuntimeException;

final class AIFactory
{
    /** @param array{provider?:string,model?:string} $options */
    public static function generate(string $prompt, array $options = []): string
    {
        if (! class_exists(AnonymousAgent::class)) {
            throw new RuntimeException('Install laravel/ai for text generation.');
        }

        return (new AnonymousAgent('Return only the requested text.', [], []))->prompt($prompt, provider: $options['provider'] ?? null, model: $options['model'] ?? null)->text;
    }
}
