<?php

namespace b10k\dam\web;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;

/**
 * The shared field UI: the asset list, removing, reordering and the hand-off
 * to a connector's picker.
 */
class DamFieldAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/resources';
        $this->depends = [CpAsset::class];
        $this->css = ['dam-field.css'];
        $this->js = ['dam-field.js'];

        parent::init();
    }
}
