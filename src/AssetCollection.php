<?php

namespace b10k\dam;

use ArrayAccess;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use LogicException;
use Traversable;
use Twig\Markup;

/**
 * A field's value: the assets picked, in order.
 *
 * Loop over it for several assets, or use it like a single asset — the
 * shortcuts below read the first one, so a one-asset field reads naturally:
 *
 * ```twig
 * {{ entry.heroImage.img({ width: 1200 }) }}
 * {% for image in entry.gallery %}{{ image.img({ width: 400 }) }}{% endfor %}
 * ```
 *
 * @implements IteratorAggregate<int,Asset>
 * @implements ArrayAccess<int,Asset>
 */
final class AssetCollection implements IteratorAggregate, Countable, ArrayAccess, JsonSerializable
{
    /** @var Asset[] */
    private array $assets;

    /**
     * @param Asset[] $assets
     */
    public function __construct(array $assets = [])
    {
        $this->assets = array_values($assets);
    }

    public function one(): ?Asset
    {
        return $this->assets[0] ?? null;
    }

    /**
     * @return Asset[]
     */
    public function all(): array
    {
        return $this->assets;
    }

    public function exists(): bool
    {
        return $this->assets !== [];
    }

    public function isEmpty(): bool
    {
        return $this->assets === [];
    }

    /**
     * @return string[]
     */
    public function ids(): array
    {
        return array_map(fn(Asset $asset) => $asset->id, $this->assets);
    }

    /**
     * Only the assets of one type: `entry.media.ofType('image')`.
     */
    public function ofType(string $type): self
    {
        return new self(array_filter($this->assets, fn(Asset $asset) => $asset->type === strtolower($type)));
    }

    public function limit(int $count): self
    {
        return new self(array_slice($this->assets, 0, max(0, $count)));
    }

    // Single-asset shortcuts (first asset)
    // -------------------------------------------------------------------------

    /**
     * @param array<string,mixed>|Transform|null $transform
     */
    public function getUrl(array|Transform|null $transform = null): ?string
    {
        return $this->one()?->getUrl($transform);
    }

    /**
     * @param array<string,mixed>|Transform $transform
     */
    public function transform(array|Transform $transform): ?string
    {
        return $this->one()?->transform($transform);
    }

    /**
     * @param int[]|null $widths
     * @param array<string,mixed>|Transform $transform
     */
    public function srcset(?array $widths = null, array|Transform $transform = []): string
    {
        return $this->one()?->srcset($widths, $transform) ?? '';
    }

    /**
     * @param array<string,mixed> $options
     */
    public function img(array $options = []): Markup
    {
        return $this->one()?->img($options) ?? new Markup('', 'UTF-8');
    }

    public function getName(): ?string
    {
        return $this->one()?->name;
    }

    public function getAlt(): ?string
    {
        return $this->one()?->getAlt();
    }

    public function getWidth(): ?int
    {
        return $this->one()?->width;
    }

    public function getHeight(): ?int
    {
        return $this->one()?->height;
    }

    // Interfaces
    // -------------------------------------------------------------------------

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->assets);
    }

    public function count(): int
    {
        return count($this->assets);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->assets[$offset]);
    }

    public function offsetGet(mixed $offset): ?Asset
    {
        return $this->assets[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('A DAM field value is read-only. Set the field with an array of assets instead.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('A DAM field value is read-only. Set the field with an array of assets instead.');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function jsonSerialize(): array
    {
        return array_map(fn(Asset $asset) => $asset->toArray(), $this->assets);
    }

    public function __toString(): string
    {
        return $this->one()->url ?? '';
    }
}
