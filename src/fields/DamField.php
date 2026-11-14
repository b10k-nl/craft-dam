<?php

namespace b10k\dam\fields;

use b10k\dam\Asset;
use b10k\dam\AssetCollection;
use b10k\dam\Dam;
use b10k\dam\ProviderInterface;
use b10k\dam\web\DamFieldAsset;
use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\web\View;
use yii\db\Schema;

/**
 * Base class for a "pick from the DAM" field.
 *
 * The connector supplies the provider and the picker's front-end; storage,
 * validation, the control-panel UI and the Twig value are shared.
 */
abstract class DamField extends Field
{
    /**
     * @var string[] Asset types editors may pick: image, video, document, audio.
     */
    public array $allowedTypes = [Asset::TYPE_IMAGE];

    /**
     * @var int|null Maximum number of assets; null means no limit.
     */
    public ?int $maxAssets = 1;

    /**
     * @var string|null Button label; the connector's default when empty.
     */
    public ?string $selectionLabel = null;

    /**
     * The connector's provider.
     */
    abstract public function getProvider(): ProviderInterface;

    /**
     * Registers the picker's front-end (the connector's JS) on the page.
     */
    abstract protected function registerPickerAssets(View $view): void;

    /**
     * Connector-specific options passed to its JS picker.
     *
     * @return array<string,mixed>
     */
    protected function pickerConfig(): array
    {
        return [];
    }

    /**
     * A message shown instead of the picker when the connector isn't set up
     * yet (e.g. no portal URL), or null when it's ready.
     */
    protected function setupWarning(): ?string
    {
        return null;
    }

    /**
     * Craft only saves public properties declared outside abstract classes,
     * and this class is abstract, so its settings are listed explicitly.
     *
     * @return string[]
     */
    public function settingsAttributes(): array
    {
        return array_values(array_unique([
            ...parent::settingsAttributes(),
            'allowedTypes',
            'maxAssets',
            'selectionLabel',
        ]));
    }

    public static function dbType(): array|string|null
    {
        return Schema::TYPE_JSON;
    }

    public static function icon(): string
    {
        return 'image';
    }

    public static function phpType(): string
    {
        return AssetCollection::class;
    }

    // Settings
    // -------------------------------------------------------------------------

    /**
     * Settings arrive as strings from the field settings form; coerce them
     * before they reach the typed properties.
     *
     * @param array<string,mixed> $config
     */
    public function __construct($config = [])
    {
        if (array_key_exists('maxAssets', $config)) {
            $max = $config['maxAssets'];
            $config['maxAssets'] = ($max === null || $max === '' || (int)$max < 1) ? null : (int)$max;
        }

        if (array_key_exists('allowedTypes', $config)) {
            $types = is_array($config['allowedTypes']) ? $config['allowedTypes'] : [];
            $config['allowedTypes'] = array_values(array_intersect(Asset::TYPES, $types));
        }

        if (array_key_exists('selectionLabel', $config) && $config['selectionLabel'] === '') {
            $config['selectionLabel'] = null;
        }

        parent::__construct($config);
    }

    /**
     * @return array<int,mixed>
     */
    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['allowedTypes'], 'required'];
        $rules[] = [['maxAssets'], 'integer', 'min' => 1];

        return $rules;
    }

    public function getSettingsHtml(): ?string
    {
        Dam::bootstrap();

        return Craft::$app->getView()->renderTemplate('b10k-dam/_field/settings', [
            'field' => $this,
            'typeOptions' => [
                ['value' => Asset::TYPE_IMAGE, 'label' => Craft::t('app', 'Image')],
                ['value' => Asset::TYPE_VIDEO, 'label' => Craft::t('app', 'Video')],
                ['value' => Asset::TYPE_DOCUMENT, 'label' => Craft::t('app', 'Document')],
                ['value' => Asset::TYPE_AUDIO, 'label' => Craft::t('app', 'Audio')],
            ],
            'providerName' => $this->getProvider()->getDisplayName(),
        ]);
    }

    // Value
    // -------------------------------------------------------------------------

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): AssetCollection
    {
        if ($value instanceof AssetCollection) {
            return $value;
        }

        if (is_string($value)) {
            $value = $value === '' ? [] : Json::decodeIfJson($value);
        }

        if (!is_array($value)) {
            return new AssetCollection();
        }

        // A single stored asset rather than a list.
        if (isset($value['provider']) || isset($value['id'])) {
            $value = [$value];
        }

        $provider = $this->getProvider();
        $assets = [];

        foreach ($value as $item) {
            $asset = match (true) {
                $item instanceof Asset => $item,
                is_array($item) && isset($item['provider']) => Asset::fromArray($item),
                is_array($item) => $provider->normalize($item),
                default => null,
            };

            if ($asset !== null && !isset($assets[$asset->provider . ':' . $asset->id])) {
                $assets[$asset->provider . ':' . $asset->id] = $asset;
            }
        }

        return new AssetCollection(array_values($assets));
    }

    public function serializeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        $value = $this->normalizeValue($value, $element);

        return $value->isEmpty() ? null : $value->jsonSerialize();
    }

    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return $this->normalizeValue($value, $element)->isEmpty();
    }

    /**
     * @return array<int,mixed>
     */
    public function getElementValidationRules(): array
    {
        return ['validateAssets'];
    }

    public function validateAssets(ElementInterface $element): void
    {
        $value = $this->normalizeValue($element->getFieldValue($this->handle), $element);

        if ($this->maxAssets !== null && $value->count() > $this->maxAssets) {
            $element->addError("field:$this->handle", Craft::t('app', '{attribute} should contain at most {max, number} {max, plural, one{item} other{items}}.', [
                'attribute' => Craft::t('site', $this->name),
                'max' => $this->maxAssets,
            ]));
        }

        foreach ($value as $asset) {
            if (!in_array($asset->type, $this->allowedTypes, true)) {
                $element->addError("field:$this->handle", Craft::t('app', '“{filename}” is not allowed in this field.', [
                    'filename' => $asset->name,
                ]));
            }
        }
    }

    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        $words = [];
        foreach ($this->normalizeValue($value, $element) as $asset) {
            $words[] = $asset->name;
            $words[] = (string)$asset->description;
            array_push($words, ...$asset->tags);
        }

        return implode(' ', array_filter($words));
    }

    // Control panel
    // -------------------------------------------------------------------------

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $warning = $this->setupWarning();
        if ($warning !== null) {
            return Html::tag('p', Html::encode($warning), ['class' => 'warning with-icon']);
        }

        $view = Craft::$app->getView();
        Dam::bootstrap();
        $view->registerAssetBundle(DamFieldAsset::class);
        $this->registerPickerAssets($view);

        $id = $this->getInputId();
        $namespacedId = $view->namespaceInputId($id);
        $value = $this->normalizeValue($value, $element);

        $view->registerJs(sprintf('B10kDam.initField(document.getElementById(%s));', Json::encode($namespacedId)), View::POS_END);

        return $view->renderTemplate('b10k-dam/_field/input', [
            'id' => $id,
            'name' => $this->handle,
            'value' => $value,
            'config' => $this->clientConfig(),
            'static' => false,
        ]);
    }

    public function getStaticHtml(mixed $value, ElementInterface $element): string
    {
        Dam::bootstrap();
        Craft::$app->getView()->registerAssetBundle(DamFieldAsset::class);

        return Craft::$app->getView()->renderTemplate('b10k-dam/_field/input', [
            'id' => $this->getInputId(),
            'name' => null,
            'value' => $this->normalizeValue($value, $element),
            'config' => $this->clientConfig(),
            'static' => true,
        ]);
    }

    public function getPreviewHtml(mixed $value, ElementInterface $element): string
    {
        $value = $this->normalizeValue($value, $element);
        if ($value->isEmpty()) {
            return '';
        }

        $html = '';
        foreach ($value->limit(3) as $asset) {
            $html .= Html::tag('img', '', [
                'src' => $asset->isImage() ? $asset->getThumbnailUrl() : null,
                'alt' => $asset->getAlt(),
                'title' => $asset->name,
                'width' => 34,
                'height' => 34,
                'style' => 'object-fit:cover;border-radius:3px;margin-right:4px;background:var(--gray-100);',
                'loading' => 'lazy',
            ]);
        }

        return $html;
    }

    /**
     * @return array<string,mixed>
     */
    protected function clientConfig(): array
    {
        $provider = $this->getProvider();

        return [
            'provider' => $provider->getHandle(),
            'providerName' => $provider->getDisplayName(),
            'maxAssets' => $this->maxAssets,
            'allowedTypes' => $this->allowedTypes,
            'picker' => $this->pickerConfig(),
            'labels' => [
                'select' => $this->selectionLabel ?: Craft::t('b10k-dam', 'Choose from {provider}', ['provider' => $provider->getDisplayName()]),
                'remove' => Craft::t('app', 'Remove'),
                'empty' => Craft::t('b10k-dam', 'Nothing selected.'),
                'limitedUse' => Craft::t('b10k-dam', 'Limited use'),
                'moveUp' => Craft::t('app', 'Move up'),
                'moveDown' => Craft::t('app', 'Move down'),
            ],
        ];
    }
}
