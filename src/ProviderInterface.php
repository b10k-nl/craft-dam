<?php

namespace b10k\dam;

/**
 * What a DAM connector has to provide to the shared core.
 *
 * A provider knows two things the core doesn't: how its picker's payload
 * maps onto an {@see Asset}, and how its CDN spells a transform.
 */
interface ProviderInterface
{
    /**
     * Short, stable identifier, stored with every asset (e.g. `bynder`).
     */
    public function getHandle(): string;

    /**
     * Human-readable name for the control panel (e.g. `Bynder`).
     */
    public function getDisplayName(): string;

    /**
     * Turns one item of the picker's payload into an asset.
     *
     * Returns null when the payload can't be used (no id, no URL), so a bad
     * item is dropped rather than saved half-empty.
     *
     * @param array<string,mixed> $payload
     */
    public function normalize(array $payload): ?Asset;

    /**
     * Whether {@see transformUrl()} can actually resize this asset.
     */
    public function supportsTransforms(Asset $asset): bool;

    /**
     * The URL of the asset with the transform applied, or its plain URL when
     * the asset can't be transformed.
     */
    public function transformUrl(Asset $asset, Transform $transform): string;
}
