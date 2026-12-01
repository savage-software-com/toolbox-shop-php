<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;

/**
 * The channel and what it sells.
 */
final class Offers implements JsonSerializable
{
    /**
     * @param list<Offer> $offers
     */
    public function __construct(
        public readonly Channel $channel,
        public readonly array $offers,
    ) {
    }

    /**
     * The offer of $product, or null.
     */
    public function find(string $product): ?Offer
    {
        foreach ($this->offers as $offer) {
            if ($offer->product === $product) {
                return $offer;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Offers');

        return new self(
            channel: Channel::fromArray($f->object('channel')),
            offers: array_map(static fn (array $o): Offer => Offer::fromArray($o), $f->objects('offers')),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['channel' => $this->channel, 'offers' => $this->offers];
    }
}
