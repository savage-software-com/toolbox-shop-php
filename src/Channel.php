<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * The channel a key is of.
 */
final class Channel implements JsonSerializable
{
    /**
     * @param bool $selling false while the channel takes no payments yet
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly bool $selling,
        public readonly string $website = '',
        public readonly string $termsUrl = '',
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Channel');

        return new self(
            slug: $f->string('slug'),
            name: $f->string('name'),
            selling: $f->bool('selling'),
            website: $f->string('website', false),
            termsUrl: $f->string('terms_url', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object(
            ['slug' => $this->slug, 'name' => $this->name, 'selling' => $this->selling],
            ['website' => $this->website, 'terms_url' => $this->termsUrl],
        );
    }
}
