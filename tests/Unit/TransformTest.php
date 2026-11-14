<?php

namespace b10k\dam\tests\Unit;

use b10k\dam\Transform;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TransformTest extends TestCase
{
    public function testDefaults(): void
    {
        $t = Transform::fromArray(['width' => '800']);

        $this->assertSame(800, $t->width);
        $this->assertNull($t->height);
        $this->assertSame(Transform::MODE_FILL, $t->mode);
        $this->assertSame('center-center', $t->position);
        $this->assertFalse($t->isEmpty());
    }

    public function testCraftModeAliases(): void
    {
        $this->assertSame(Transform::MODE_FILL, Transform::fromArray(['mode' => 'crop'])->mode);
        $this->assertSame(Transform::MODE_SCALE, Transform::fromArray(['mode' => 'stretch'])->mode);
        $this->assertSame(Transform::MODE_FIT, Transform::fromArray(['mode' => 'letterbox'])->mode);
        $this->assertSame(Transform::MODE_CROP, Transform::fromArray(['mode' => 'crop', 'exact' => true])->mode);
    }

    public function testJpegIsJpg(): void
    {
        $this->assertSame('jpg', Transform::fromArray(['format' => 'JPEG'])->format);
    }

    public function testEmpty(): void
    {
        $this->assertTrue(Transform::fromArray([])->isEmpty());
        $this->assertTrue(Transform::fromArray(['width' => ''])->isEmpty());
    }

    public function testWithWidthKeepsTheBoxShape(): void
    {
        $t = Transform::fromArray(['width' => 1200, 'height' => 600])->withWidth(400);

        $this->assertSame(400, $t->width);
        $this->assertSame(200, $t->height);
    }

    public function testWithWidthWithoutHeight(): void
    {
        $t = Transform::fromArray(['width' => 1200, 'format' => 'webp'])->withWidth(400);

        $this->assertSame(400, $t->width);
        $this->assertNull($t->height);
        $this->assertSame('webp', $t->format);
    }

    /**
     * @return array<string,array{0:array<string,mixed>}>
     */
    public static function invalidOptions(): array
    {
        return [
            'zero width' => [['width' => 0]],
            'unknown mode' => [['mode' => 'squash']],
            'unknown format' => [['format' => 'gif']],
            'quality too high' => [['quality' => 101]],
            'unknown position' => [['position' => 'middle']],
        ];
    }

    /**
     * @dataProvider invalidOptions
     * @param array<string,mixed> $options
     */
    public function testRejectsInvalidOptions(array $options): void
    {
        $this->expectException(InvalidArgumentException::class);
        Transform::fromArray($options);
    }
}
