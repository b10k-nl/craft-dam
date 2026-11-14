<?php

namespace b10k\dam\tests\Unit;

use b10k\dam\Asset;
use b10k\dam\AssetCollection;
use b10k\dam\fields\DamField;
use b10k\dam\ProviderInterface;
use b10k\dam\ProviderRegistry;
use craft\web\View;
use PHPUnit\Framework\TestCase;

final class DamFieldTest extends TestCase
{
    private DamField $field;

    protected function setUp(): void
    {
        ProviderRegistry::reset();
        ProviderRegistry::register(new FakeProvider());

        $this->field = new class(['maxAssets' => '3', 'allowedTypes' => ['image', 'bogus']]) extends DamField {
            public function getProvider(): ProviderInterface
            {
                return ProviderRegistry::get('fake') ?? new FakeProvider();
            }

            protected function registerPickerAssets(View $view): void
            {
            }
        };
    }

    public function testSettingsAreCoerced(): void
    {
        $this->assertSame(3, $this->field->maxAssets);
        $this->assertSame(['image'], $this->field->allowedTypes);

        $unlimited = new ($this->field::class)(['maxAssets' => '', 'allowedTypes' => '', 'selectionLabel' => '']);
        $this->assertNull($unlimited->maxAssets);
        $this->assertSame([], $unlimited->allowedTypes);
        $this->assertNull($unlimited->selectionLabel);
    }

    public function testSettingsAreSaved(): void
    {
        $this->assertSame(
            ['allowedTypes' => ['image'], 'maxAssets' => 3, 'selectionLabel' => null],
            array_intersect_key($this->field->getSettings(), array_flip(['allowedTypes', 'maxAssets', 'selectionLabel'])),
        );
    }

    public function testNormalizesPickerPayloadsAndStoredAssets(): void
    {
        $stored = (new FakeProvider())->normalize(['key' => 'old'])?->toArray();

        $value = $this->field->normalizeValue(json_encode([
            $stored,
            ['key' => 'new', 'title' => 'New.jpg'],
            ['key' => 'new'],        // duplicate
            ['nothing' => 'useful'], // dropped
            'junk',
        ]));

        $this->assertInstanceOf(AssetCollection::class, $value);
        $this->assertSame(['old', 'new'], $value->ids());
        $this->assertSame('New.jpg', $value[1]?->name);
    }

    public function testSerializeRoundTrip(): void
    {
        $value = $this->field->normalizeValue([['key' => 'a'], ['key' => 'b']]);
        $serialized = $this->field->serializeValue($value);

        $this->assertIsArray($serialized);
        $this->assertSame('fake', $serialized[0]['provider']);
        $this->assertEquals($value, $this->field->normalizeValue(json_encode($serialized)));
    }

    public function testEmptyValues(): void
    {
        $this->assertTrue($this->field->normalizeValue(null)->isEmpty());
        $this->assertTrue($this->field->normalizeValue('')->isEmpty());
        $this->assertTrue($this->field->normalizeValue('[]')->isEmpty());
        $this->assertNull($this->field->serializeValue('[]'));
    }

    public function testSingleStoredAssetIsAccepted(): void
    {
        $asset = new Asset('fake', '9', 'x.jpg', 'image', 'https://cdn.test/x.jpg');

        $this->assertSame(['9'], $this->field->normalizeValue($asset->toArray())->ids());
    }
}
