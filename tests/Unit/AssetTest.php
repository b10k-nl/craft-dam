<?php

namespace b10k\dam\tests\Unit;

use b10k\dam\Asset;
use b10k\dam\AssetCollection;
use b10k\dam\ProviderRegistry;
use PHPUnit\Framework\TestCase;

final class AssetTest extends TestCase
{
    private FakeProvider $provider;

    protected function setUp(): void
    {
        ProviderRegistry::reset();
        $this->provider = new FakeProvider();
        ProviderRegistry::register($this->provider);
    }

    private function asset(?int $width = 2000, ?int $height = 1000): Asset
    {
        $asset = $this->provider->normalize(['key' => 'abc', 'title' => 'Hero shot.jpg', 'w' => $width, 'h' => $height]);
        $this->assertNotNull($asset);

        return $asset;
    }

    public function testRoundTrip(): void
    {
        $asset = new Asset('fake', '42', 'a.jpg', 'image', 'https://cdn.test/a.jpg', 'https://cdn.test/a-thumb.jpg', 10, 20, 'jpg', 'Alt', '© Me', ['red', 'blue'], true, ['x' => 1]);
        $copy = Asset::fromArray(json_decode(json_encode($asset), true));

        $this->assertEquals($asset, $copy);
    }

    public function testFromArrayRejectsIncompleteData(): void
    {
        $this->assertNull(Asset::fromArray(['provider' => 'fake', 'id' => '1']));
        $this->assertNull(Asset::fromArray(['id' => '1', 'url' => 'https://x']));
        $this->assertNull(Asset::fromArray(['provider' => 'fake', 'id' => '', 'url' => 'https://x']));
    }

    public function testFromArrayCleansValues(): void
    {
        $asset = Asset::fromArray(['provider' => 'fake', 'id' => 7, 'url' => 'https://x', 'type' => 'PDF', 'width' => '300', 'tags' => ['a', ['nested'], 3]]);

        $this->assertSame('7', $asset?->id);
        $this->assertSame('document', $asset?->type);
        $this->assertSame(300, $asset?->width);
        $this->assertSame(['a', '3'], $asset?->tags);
    }

    public function testAltFallsBackToNameWithoutExtension(): void
    {
        $this->assertSame('Hero shot', $this->asset()->getAlt());

        $described = new Asset('fake', '1', 'x.png', 'image', 'https://x', description: '  A cyclist  ');
        $this->assertSame('A cyclist', $described->getAlt());
    }

    public function testUrlAndTransform(): void
    {
        $asset = $this->asset();

        $this->assertSame('https://cdn.test/abc.jpg', $asset->getUrl());
        $this->assertSame('https://cdn.test/abc.jpg', (string)$asset);
        $this->assertSame('https://cdn.test/abc.jpg?w=800&m=fill&f=webp', $asset->getUrl(['width' => 800, 'format' => 'webp']));
        $this->assertSame($asset->getUrl(['width' => 800]), $asset->transform(['width' => 800]));
    }

    public function testNoTransformWithoutProviderSupport(): void
    {
        $plain = new Asset('fake', '1', 'x.jpg', 'image', 'https://cdn.test/x.jpg');
        $unknown = new Asset('gone', '1', 'x.jpg', 'image', 'https://cdn.test/x.jpg', data: ['transformable' => true]);

        $this->assertSame('https://cdn.test/x.jpg', $plain->transform(['width' => 100]));
        $this->assertSame('https://cdn.test/x.jpg', $unknown->transform(['width' => 100]));
        $this->assertSame('', $plain->srcset());
    }

    public function testSrcsetSkipsUpscaledWidths(): void
    {
        $srcset = $this->asset(1000, 500)->srcset([400, 800, 1600]);

        $this->assertSame(
            'https://cdn.test/abc.jpg?w=400&m=fill 400w, https://cdn.test/abc.jpg?w=800&m=fill 800w, https://cdn.test/abc.jpg?w=1000&m=fill 1000w',
            $srcset,
        );
    }

    public function testSrcsetKeepsTheBox(): void
    {
        $srcset = $this->asset()->srcset([400, 800], ['width' => 1600, 'height' => 900]);

        $this->assertStringContainsString('w=400&h=225', $srcset);
        $this->assertStringContainsString('w=800&h=450', $srcset);
    }

    public function testImgTag(): void
    {
        $html = (string)$this->asset()->img(['width' => 1200, 'height' => 600, 'format' => 'webp', 'widths' => [600, 1200], 'sizes' => '50vw', 'class' => 'hero']);

        $this->assertStringStartsWith('<img ', $html);
        $this->assertStringContainsString('src="https://cdn.test/abc.jpg?w=1200&amp;h=600&amp;m=fill&amp;f=webp"', $html);
        $this->assertStringContainsString('600w', $html);
        $this->assertStringContainsString('sizes="50vw"', $html);
        $this->assertStringContainsString('width="1200"', $html);
        $this->assertStringContainsString('height="600"', $html);
        $this->assertStringContainsString('alt="Hero shot"', $html);
        $this->assertStringContainsString('class="hero"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
    }

    public function testImgDefaultWidthsStopAtTwiceTheRenderedWidth(): void
    {
        $html = (string)$this->asset(4000, 2000)->img(['width' => 600]);

        $this->assertStringContainsString('480w', $html);
        $this->assertStringContainsString('600w', $html);
        $this->assertStringContainsString('1200w', $html);
        $this->assertStringNotContainsString('1600w', $html);
    }

    public function testImgSizeFollowsTheAspectRatio(): void
    {
        $html = (string)$this->asset(2000, 1000)->img(['width' => 800]);
        $this->assertStringContainsString('width="800"', $html);
        $this->assertStringContainsString('height="400"', $html);

        $fit = (string)$this->asset(2000, 1000)->img(['width' => 800, 'height' => 800, 'mode' => 'fit']);
        $this->assertStringContainsString('width="800"', $fit);
        $this->assertStringContainsString('height="400"', $fit);
    }

    public function testImgWithoutTransformsHasNoSrcset(): void
    {
        $html = (string)(new Asset('fake', '1', 'x.jpg', 'image', 'https://cdn.test/x.jpg', width: 640, height: 480))->img();

        $this->assertStringNotContainsString('srcset', $html);
        $this->assertStringNotContainsString('sizes', $html);
        $this->assertStringContainsString('width="640"', $html);
    }

    public function testCollectionShortcutsReadTheFirstAsset(): void
    {
        $collection = new AssetCollection([$this->asset(), new Asset('fake', '2', 'b.pdf', 'document', 'https://cdn.test/b.pdf')]);

        $this->assertCount(2, $collection);
        $this->assertSame('https://cdn.test/abc.jpg', $collection->getUrl());
        $this->assertSame('Hero shot.jpg', $collection->getName());
        $this->assertSame(['abc', '2'], $collection->ids());
        $this->assertCount(1, $collection->ofType('document'));
        $this->assertSame('2', $collection[1]?->id);
        $this->assertStringStartsWith('<img', (string)$collection->img());
    }

    public function testEmptyCollection(): void
    {
        $empty = new AssetCollection();

        $this->assertTrue($empty->isEmpty());
        $this->assertNull($empty->getUrl());
        $this->assertSame('', (string)$empty->img());
        $this->assertSame('', $empty->srcset());
        $this->assertSame('', (string)$empty);
    }
}
