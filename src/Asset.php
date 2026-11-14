<?php

namespace b10k\dam;

use craft\helpers\Html;
use JsonSerializable;
use Twig\Markup;

/**
 * One file picked from a DAM, as stored in a field.
 *
 * The file itself stays in the DAM; the field keeps this reference and
 * builds URLs from it. Everything a template needs at render time is here,
 * so rendering never calls the DAM's API.
 */
final class Asset implements JsonSerializable
{
    public const TYPE_IMAGE = 'image';
    public const TYPE_VIDEO = 'video';
    public const TYPE_DOCUMENT = 'document';
    public const TYPE_AUDIO = 'audio';

    public const TYPES = [self::TYPE_IMAGE, self::TYPE_VIDEO, self::TYPE_DOCUMENT, self::TYPE_AUDIO];

    /** Widths used by `srcset()` and `img()` when none are given. */
    public const DEFAULT_WIDTHS = [480, 800, 1200, 1600, 2400];

    /**
     * @param string[] $tags
     * @param array<string,mixed> $data Provider-specific values (e.g. the transform base URL).
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $id,
        public readonly string $name,
        public readonly string $type,
        public readonly string $url,
        public readonly ?string $thumbnailUrl = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?string $extension = null,
        public readonly ?string $description = null,
        public readonly ?string $copyright = null,
        public readonly array $tags = [],
        public readonly bool $limitedUse = false,
        public readonly array $data = [],
    ) {
    }

    // Reading
    // -------------------------------------------------------------------------

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function isImage(): bool
    {
        return $this->type === self::TYPE_IMAGE;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCopyright(): ?string
    {
        return $this->copyright;
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return $this->tags;
    }

    /**
     * Alt text: the DAM's description, falling back to the file name without
     * its extension.
     */
    public function getAlt(): string
    {
        if ($this->description !== null && trim($this->description) !== '') {
            return trim($this->description);
        }

        return (string)preg_replace('/\.[a-z0-9]{2,5}$/i', '', $this->name);
    }

    public function getThumbnailUrl(): string
    {
        return $this->thumbnailUrl ?? $this->url;
    }

    /**
     * Whether the DAM marks the file as limited use (licence or rights
     * restrictions). Templates can use it to hide or flag such files.
     */
    public function isLimitedUse(): bool
    {
        return $this->limitedUse;
    }

    /**
     * A provider-specific value, e.g. `asset.data('datUrl')`.
     */
    public function data(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    // URLs
    // -------------------------------------------------------------------------

    /**
     * The file's URL, transformed when a transform is given — the same call
     * shape as a native Craft asset: `asset.getUrl({ width: 800 })`.
     *
     * @param array<string,mixed>|Transform|null $transform
     */
    public function getUrl(array|Transform|null $transform = null): string
    {
        if ($transform === null || $transform === []) {
            return $this->url;
        }

        return $this->transform($transform);
    }

    /**
     * `asset.transform({ width: 800, height: 600, format: 'webp' })`
     *
     * @param array<string,mixed>|Transform $transform
     */
    public function transform(array|Transform $transform): string
    {
        $transform = $transform instanceof Transform ? $transform : Transform::fromArray($transform);
        $provider = $this->getProvider();

        if ($provider === null || $transform->isEmpty() || !$provider->supportsTransforms($this)) {
            return $this->url;
        }

        return $provider->transformUrl($this, $transform);
    }

    /**
     * Whether this asset can be resized on the fly.
     */
    public function canTransform(): bool
    {
        $provider = $this->getProvider();

        return $provider !== null && $provider->supportsTransforms($this);
    }

    /**
     * A `srcset` value: `asset.srcset([400, 800, 1200], { format: 'webp' })`.
     *
     * Widths larger than the original are left out, so the browser is never
     * offered an upscaled file. Returns an empty string when the asset can't
     * be transformed.
     *
     * @param int[]|null $widths
     * @param array<string,mixed>|Transform $transform
     */
    public function srcset(?array $widths = null, array|Transform $transform = []): string
    {
        if (!$this->canTransform()) {
            return '';
        }

        $base = $transform instanceof Transform ? $transform : Transform::fromArray($transform);
        $candidates = [];

        foreach ($this->usableWidths($widths ?? self::DEFAULT_WIDTHS) as $width) {
            $candidates[] = $this->transform($base->withWidth($width)) . ' ' . $width . 'w';
        }

        return implode(', ', $candidates);
    }

    /**
     * A ready `<img>` tag with `srcset`, `sizes`, `width`, `height`, `alt`
     * and lazy loading:
     *
     * ```twig
     * {{ entry.heroImage.img({ width: 1200, height: 675, sizes: '100vw', class: 'hero' }) }}
     * ```
     *
     * Transform keys (`width`, `height`, `mode`, `format`, `quality`,
     * `position`) shape the image; `widths` sets the srcset steps; every
     * other key becomes an HTML attribute.
     *
     * @param array<string,mixed> $options
     */
    public function img(array $options = []): Markup
    {
        $transformKeys = ['width', 'height', 'mode', 'format', 'quality', 'position', 'exact'];
        $transformOptions = array_intersect_key($options, array_flip($transformKeys));
        $widths = $options['widths'] ?? null;
        $attributes = array_diff_key($options, array_flip([...$transformKeys, 'widths']));

        $transform = Transform::fromArray($transformOptions);
        [$width, $height] = $this->renderedSize($transform);

        if (!is_array($widths) && $transform->width !== null) {
            // Default steps up to twice the rendered width (high-density screens), plus the width itself.
            $widths = array_filter(self::DEFAULT_WIDTHS, fn(int $w) => $w <= $transform->width * 2);
            $widths[] = $transform->width;
        }

        $srcset = $this->srcset(is_array($widths) ? $widths : null, $transform);

        $attributes = array_merge([
            'src' => $this->transform($transform),
            'srcset' => $srcset !== '' ? $srcset : null,
            'sizes' => $srcset !== '' ? ($attributes['sizes'] ?? '100vw') : null,
            'width' => $width,
            'height' => $height,
            'alt' => $this->getAlt(),
            'loading' => 'lazy',
            'decoding' => 'async',
        ], $attributes);

        return new Markup(Html::tag('img', '', $attributes), 'UTF-8');
    }

    // Serialization
    // -------------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'url' => $this->url,
            'thumbnailUrl' => $this->thumbnailUrl,
            'width' => $this->width,
            'height' => $this->height,
            'extension' => $this->extension,
            'description' => $this->description,
            'copyright' => $this->copyright,
            'tags' => $this->tags,
            'limitedUse' => $this->limitedUse,
            'data' => $this->data,
        ];
    }

    /**
     * Restores an asset saved by {@see toArray()}. Returns null for anything
     * that isn't a stored asset.
     *
     * @param array<string,mixed> $values
     */
    public static function fromArray(array $values): ?self
    {
        foreach (['provider', 'id', 'url'] as $required) {
            if (!isset($values[$required]) || !is_scalar($values[$required]) || (string)$values[$required] === '') {
                return null;
            }
        }

        $type = isset($values['type']) ? strtolower((string)$values['type']) : self::TYPE_IMAGE;

        return new self(
            provider: (string)$values['provider'],
            id: (string)$values['id'],
            name: isset($values['name']) ? (string)$values['name'] : (string)$values['id'],
            type: in_array($type, self::TYPES, true) ? $type : self::TYPE_DOCUMENT,
            url: (string)$values['url'],
            thumbnailUrl: self::stringOrNull($values['thumbnailUrl'] ?? null),
            width: self::intOrNull($values['width'] ?? null),
            height: self::intOrNull($values['height'] ?? null),
            extension: self::stringOrNull($values['extension'] ?? null),
            description: self::stringOrNull($values['description'] ?? null),
            copyright: self::stringOrNull($values['copyright'] ?? null),
            tags: array_values(array_map('strval', array_filter((array)($values['tags'] ?? []), 'is_scalar'))),
            limitedUse: (bool)($values['limitedUse'] ?? false),
            data: is_array($values['data'] ?? null) ? $values['data'] : [],
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return $this->url;
    }

    // Internals
    // -------------------------------------------------------------------------

    private function getProvider(): ?ProviderInterface
    {
        return ProviderRegistry::get($this->provider);
    }

    /**
     * @param int[] $widths
     * @return int[]
     */
    private function usableWidths(array $widths): array
    {
        $widths = array_values(array_unique(array_filter(array_map('intval', $widths), fn(int $w) => $w > 0)));
        sort($widths);

        if ($this->width === null) {
            return $widths;
        }

        $usable = array_values(array_filter($widths, fn(int $w) => $w <= $this->width));

        // Every requested step is larger than the original: offer the original size once.
        if ($usable === [] || ($widths !== [] && max($widths) > $this->width && !in_array($this->width, $usable, true))) {
            $usable[] = $this->width;
        }

        return $usable;
    }

    /**
     * The width and height the browser should reserve, so the page doesn't
     * jump when the image loads.
     *
     * @return array{0:?int,1:?int}
     */
    private function renderedSize(Transform $transform): array
    {
        $w = $transform->width;
        $h = $transform->height;

        if ($w !== null && $h !== null && $transform->mode !== Transform::MODE_FIT) {
            return [$w, $h];
        }

        if ($this->width === null || $this->height === null || $this->width === 0) {
            return [$w, $h];
        }

        $ratio = $this->height / $this->width;

        if ($w !== null && $h !== null) {
            // Fit inside the box.
            $scale = min($w / $this->width, $h / $this->height);

            return [(int)round($this->width * $scale), (int)round($this->height * $scale)];
        }
        if ($w !== null) {
            return [$w, (int)round($w * $ratio)];
        }
        if ($h !== null) {
            return [(int)round($h / $ratio), $h];
        }

        return [$this->width, $this->height];
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || !is_scalar($value) || (string)$value === '') {
            return null;
        }

        return (string)$value;
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return (int)$value;
    }
}
