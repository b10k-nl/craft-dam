<?php

namespace b10k\dam\tests\Unit;

use b10k\dam\Asset;
use b10k\dam\ProviderInterface;
use b10k\dam\Transform;

/**
 * A provider whose transform URLs spell the transform out, so tests can
 * read what the core asked for.
 */
final class FakeProvider implements ProviderInterface
{
    public function getHandle(): string
    {
        return 'fake';
    }

    public function getDisplayName(): string
    {
        return 'Fake DAM';
    }

    public function normalize(array $payload): ?Asset
    {
        if (empty($payload['key'])) {
            return null;
        }

        return new Asset('fake', (string)$payload['key'], $payload['title'] ?? 'file.jpg', 'image', 'https://cdn.test/' . $payload['key'] . '.jpg', width: $payload['w'] ?? null, height: $payload['h'] ?? null, data: ['transformable' => true]);
    }

    public function supportsTransforms(Asset $asset): bool
    {
        return (bool)$asset->data('transformable');
    }

    public function transformUrl(Asset $asset, Transform $transform): string
    {
        $parts = array_filter([
            'w' => $transform->width,
            'h' => $transform->height,
            'm' => $transform->mode,
            'f' => $transform->format,
            'q' => $transform->quality,
        ], fn($v) => $v !== null);

        return $asset->url . '?' . http_build_query($parts);
    }
}
