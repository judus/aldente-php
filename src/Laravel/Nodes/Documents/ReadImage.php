<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Laravel\Ai\Files\Image;
use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Attachments;
use Maduser\Aldente\Laravel\Documents\Sources;
use Maduser\Aldente\Laravel\Exceptions\InvalidDocumentSource;
use Maduser\Aldente\UI;

final readonly class ReadImage implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'read_image', name: 'Read Image', category: 'Documents',
            controls: [new UI\LineInput('path', '', connectable: true, maxLength: 2048)],
            outputs: [new G\Output('attachments', Attachments::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $bytes = Sources::file($context->getString('path'));
        $info = getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 20000000) {
            throw new InvalidDocumentSource('Use a PNG, JPEG or WebP image up to 20 megapixels.');
        }

        return ['attachments' => new Attachments([Image::fromBase64(base64_encode($bytes), $info['mime'])])];
    }
}
