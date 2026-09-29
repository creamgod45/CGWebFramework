<?php

namespace App\Support\DomTransport;

use JsonException;
use RuntimeException;

class DomTransportDictionary
{
    /** @var array<string, int> */
    private array $tagIds;

    /** @var array<string, int> */
    private array $lowercaseTagIds;

    /** @var array<string, int> */
    private array $attributeIds;

    /** @var array<string, int> */
    private array $lowercaseAttributeIds;

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $attributes
     */
    public function __construct(
        public readonly int $version,
        public readonly array $tags,
        public readonly array $attributes,
        public readonly string $fingerprint,
    ) {
        $this->tagIds = array_flip($tags);
        $this->lowercaseTagIds = array_change_key_case($this->tagIds, CASE_LOWER);
        $this->attributeIds = array_flip($attributes);
        $this->lowercaseAttributeIds = array_change_key_case($this->attributeIds, CASE_LOWER);
    }

    /** @throws JsonException */
    public static function load(?string $path = null): self
    {
        $path ??= dirname(__DIR__, 3).'/resources/js/domTransport/dictionary.json';
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Unable to read DOM transport dictionary: {$path}");
        }

        /** @var array{version: int, fingerprint: string, tags: list<string>, attributes: list<string>} $dictionary */
        $dictionary = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        return new self(
            version: $dictionary['version'],
            tags: $dictionary['tags'],
            attributes: $dictionary['attributes'],
            fingerprint: $dictionary['fingerprint'],
        );
    }

    public function tagToken(string $tag): int|string
    {
        return $this->tagIds[$tag] ?? $this->lowercaseTagIds[strtolower($tag)] ?? $tag;
    }

    public function attributeToken(string $attribute): int|string
    {
        if (isset($this->attributeIds[$attribute])) {
            return $this->attributeIds[$attribute];
        }

        return $this->lowercaseAttributeIds[strtolower($attribute)] ?? $attribute;
    }
}
