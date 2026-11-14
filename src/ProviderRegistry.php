<?php

namespace b10k\dam;

/**
 * Connectors register their provider here, so an asset restored from the
 * database can find the provider that builds its transform URLs.
 */
final class ProviderRegistry
{
    /** @var array<string,ProviderInterface> */
    private static array $providers = [];

    public static function register(ProviderInterface $provider): void
    {
        self::$providers[$provider->getHandle()] = $provider;
    }

    public static function get(string $handle): ?ProviderInterface
    {
        return self::$providers[$handle] ?? null;
    }

    /**
     * @return array<string,ProviderInterface>
     */
    public static function all(): array
    {
        return self::$providers;
    }

    /**
     * For tests.
     */
    public static function reset(): void
    {
        self::$providers = [];
    }
}
