<?php

declare(strict_types=1);

namespace Tipi\Translations\Config;

use Tipi\Translations\Concerns\ValidatesConfiguration;
use Tipi\Translations\Exceptions\InvalidTranslationsConfigurationException;

/**
 * The package configuration (tipi.translations), validated as a whole
 * when it is first resolved. Each group is also bound in the container,
 * so services depend on the group they use.
 */
final readonly class TranslationsConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['states', 'polymorphic'];

    private function __construct(
        public StatesConfig $states,
        public PolymorphicConfig $polymorphic,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidTranslationsConfigurationException
     */
    public static function fromArray(array $config): self
    {
        // Shared storage is content-dimensions' since 0.5.
        if (array_key_exists('shared', $config)) {
            throw InvalidTranslationsConfigurationException::moved('shared', 'tipi.content-dimensions.shared');
        }

        self::assertKnownKeys($config, '', self::KEYS);

        return new self(
            states: StatesConfig::fromArray(self::arrayValue($config['states'] ?? null, 'states')),
            polymorphic: PolymorphicConfig::fromArray(self::arrayValue($config['polymorphic'] ?? null, 'polymorphic')),
        );
    }
}
