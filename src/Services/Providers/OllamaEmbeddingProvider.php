<?php

namespace Dgtlss\Semantica\Services\Providers;

class OllamaEmbeddingProvider extends HttpProvider
{
    public function generateEmbedding(string $text): array
    {
        return $this->request($text,
            'ollama',
            rtrim($this->config['base_url'], '/').'/api/embed',
            [],
            ['model' => $this->getModel(), 'input' => $text, 'truncate' => false],
            'embeddings.0',
            'prompt_eval_count',
        );
    }
}
