<?php

namespace Dgtlss\Semantica\Services\Providers;

class OpenAIEmbeddingProvider extends HttpProvider
{
    public function generateEmbedding(string $text): array
    {
        return $this->request(
            'openai',
            'https://api.openai.com/v1/embeddings',
            ['Authorization' => 'Bearer '.$this->apiKey()],
            ['model' => $this->getModel(), 'input' => $text, 'dimensions' => $this->getDimensions()],
            'data.0.embedding',
            'usage.prompt_tokens',
        );
    }
}
