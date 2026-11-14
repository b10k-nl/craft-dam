<?php

namespace b10k\dam;

use InvalidArgumentException;

/**
 * A provider-neutral image transform request.
 *
 * Templates pass a plain hash (`{ width: 800, format: 'webp' }`); each
 * provider translates it into its own URL syntax.
 */
final class Transform
{
    /** Cover the box, cropping the overflow (Craft's "crop"). */
    public const MODE_FILL = 'fill';
    /** Fit inside the box, keeping the aspect ratio (Craft's "fit"). */
    public const MODE_FIT = 'fit';
    /** Resize to the exact box, ignoring the aspect ratio (Craft's "stretch"). */
    public const MODE_SCALE = 'scale';
    /** Cut a box out of the original without resizing it. */
    public const MODE_CROP = 'crop';

    public const MODES = [self::MODE_FILL, self::MODE_FIT, self::MODE_SCALE, self::MODE_CROP];

    public const FORMATS = ['jpg', 'png', 'webp', 'avif'];

    public const POSITIONS = [
        'top-left', 'top-center', 'top-right',
        'center-left', 'center-center', 'center-right',
        'bottom-left', 'bottom-center', 'bottom-right',
    ];

    /** Craft's own transform mode names, accepted as aliases. */
    private const MODE_ALIASES = [
        'crop' => self::MODE_FILL,
        'stretch' => self::MODE_SCALE,
        'letterbox' => self::MODE_FIT,
    ];

    public function __construct(
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly string $mode = self::MODE_FILL,
        public readonly ?string $format = null,
        public readonly ?int $quality = null,
        public readonly string $position = 'center-center',
    ) {
        if ($width !== null && $width < 1) {
            throw new InvalidArgumentException('Transform width must be a positive integer.');
        }
        if ($height !== null && $height < 1) {
            throw new InvalidArgumentException('Transform height must be a positive integer.');
        }
        if (!in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown transform mode "%s". Use one of: %s.', $mode, implode(', ', self::MODES)));
        }
        if ($format !== null && !in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown transform format "%s". Use one of: %s.', $format, implode(', ', self::FORMATS)));
        }
        if ($quality !== null && ($quality < 1 || $quality > 100)) {
            throw new InvalidArgumentException('Transform quality must be between 1 and 100.');
        }
        if (!in_array($position, self::POSITIONS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown transform position "%s".', $position));
        }
    }

    /**
     * Builds a transform from a Twig hash.
     *
     * Craft's transform vocabulary works too, so `{ mode: 'crop' }` means the
     * same here as in `asset.getUrl({ mode: 'crop' })`. Pass
     * `{ mode: 'crop', exact: true }` for a cut without resizing.
     *
     * @param array<string,mixed> $options
     */
    public static function fromArray(array $options): self
    {
        $mode = isset($options['mode']) ? strtolower((string)$options['mode']) : self::MODE_FILL;
        if (empty($options['exact'])) {
            $mode = self::MODE_ALIASES[$mode] ?? $mode;
        }

        $format = isset($options['format']) ? strtolower((string)$options['format']) : null;
        if ($format === 'jpeg') {
            $format = 'jpg';
        }

        return new self(
            width: self::intOrNull($options['width'] ?? null),
            height: self::intOrNull($options['height'] ?? null),
            mode: $mode,
            format: $format,
            quality: self::intOrNull($options['quality'] ?? null),
            position: isset($options['position']) ? strtolower((string)$options['position']) : 'center-center',
        );
    }

    /**
     * A copy with a different width; the height follows the original aspect
     * ratio of the box, so a srcset keeps one shape at every size.
     */
    public function withWidth(int $width): self
    {
        $height = null;
        if ($this->height !== null && $this->width !== null) {
            $height = max(1, (int)round($this->height * $width / $this->width));
        }

        return new self($width, $height, $this->mode, $this->format, $this->quality, $this->position);
    }

    public function isEmpty(): bool
    {
        return $this->width === null && $this->height === null && $this->format === null && $this->quality === null;
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int)$value;
    }
}
