<?php

namespace b10k\dam;

use Craft;
use craft\events\RegisterTemplateRootsEvent;
use craft\i18n\PhpMessageSource;
use craft\web\View;
use yii\base\Event;

/**
 * Wires the shared core into Craft. Connectors call {@see bootstrap()} from
 * their plugin's `init()`; calling it more than once is harmless, so two
 * connectors on one site share the same core.
 */
final class Dam
{
    public const TEMPLATE_ROOT = 'b10k-dam';
    public const TRANSLATION_CATEGORY = 'b10k-dam';

    private static bool $booted = false;

    public static function bootstrap(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        Craft::$app->getI18n()->translations[self::TRANSLATION_CATEGORY] ??= [
            'class' => PhpMessageSource::class,
            'sourceLanguage' => 'en-US',
            'basePath' => __DIR__ . '/translations',
            'allowOverrides' => true,
        ];

        Event::on(View::class, View::EVENT_REGISTER_CP_TEMPLATE_ROOTS, static function (RegisterTemplateRootsEvent $event): void {
            $event->roots[self::TEMPLATE_ROOT] = __DIR__ . '/templates';
        });
    }
}
