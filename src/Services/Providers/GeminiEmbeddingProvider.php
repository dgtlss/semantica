<?php

namespace Dgtlss\Semantica\Services\Providers;

class GeminiEmbeddingProvider extends HttpProvider
{
    public function generateEmbedding(string $text): array
    {
        return $this->request($text,
            'gemini',
            'https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($this->getModel()).':embedContent',
            ['x-goog-api-key' => $this->apiKey()],
            ['content' => ['parts' => [['text' => $text]]], 'outputDimensionality' => $this->getDimensions()],
            'embedding.values',
            'usageMetadata.promptTokenCount',
        );
    }
}
