<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Illuminate\Http\Client\HttpClientException;
use Laravel\Ai\AiManager;
use Laravel\Ai\Exceptions\AiException;
use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\EmbeddingIndex;
use Maduser\Aldente\Laravel\Ai\Model;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\UI;

final readonly class Embeddings implements G\NodeInterface
{
    public function __construct(private AiManager $manager) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'embeddings', name: 'Embeddings', category: 'AI',
            inputs: [new G\Input('model', Model::class), new G\Input('texts', G\JsonDocument::class)],
            controls: [
                new UI\LineInput('query', '', connectable: true, maxLength: 4096),
                new UI\NumberInput('dimensions', 1, 3072, 1, 1536),
            ],
            outputs: [new G\Output('index', EmbeddingIndex::class), new G\Output('tokens', 'int')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $model = $context->getObject('model', Model::class);
        $query = $context->getString('query');
        $texts = $context->getObject('texts', G\JsonDocument::class)->jsonSerialize();
        if (! $model->embedding || trim($query) === '' || ! is_array($texts) || ! array_is_list($texts) || ! $texts || count($texts) > 128) {
            throw new AiRequestFailed('Configure embedding_model, supply a query and one to 128 passages.');
        }
        foreach ($texts as $text) {
            if (! is_string($text) || trim($text) === '' || strlen($text) > 8192) {
                throw new AiRequestFailed('Use nonempty passages of up to 8192 bytes.');
            }
        }
        try {
            $result = $model->provider($this->manager)->embeddings([$query, ...$texts], dimensions: $context->getInt('dimensions'), model: $model->embedding);
        } catch (AiException|HttpClientException) {
            throw new AiRequestFailed('Check the embedding service and input sizes.');
        }

        return ['index' => new EmbeddingIndex($texts, $result->embeddings), 'tokens' => $result->usage->totalTokens()];
    }
}
