<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * What a channel sells: a product with its prices, or every product of a
 * category ($category set; prices are then per product).
 */
final class Offer implements JsonSerializable
{
    /**
     * @param string                $kind     a Kind constant
     * @param string                $buyers   business, or everyone (private persons too)
     * @param string                $delivery toolbox (access in Account) or manual (the team delivers)
     * @param string                $product  the product's code; '' for a category
     * @param array<string, string> $names    the name in each language, by language
     * @param list<Grant>           $grants
     * @param list<Price>           $prices
     */
    public function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly string $buyers,
        public readonly string $delivery,
        public readonly string $product = '',
        public readonly ?Category $category = null,
        public readonly array $names = [],
        public readonly int $trialDays = 0,
        public readonly bool $trialCard = false,
        public readonly int $people = 0,
        public readonly array $grants = [],
        public readonly array $prices = [],
    ) {
    }

    /**
     * The price of $term (a Term constant), or null when the offer has none.
     */
    public function priceFor(string $term): ?Price
    {
        foreach ($this->prices as $price) {
            if ($price->term === $term) {
                return $price;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Offer');
        $category = $f->optionalObject('category');

        return new self(
            name: $f->string('name'),
            kind: $f->string('kind'),
            buyers: $f->string('buyers'),
            delivery: $f->string('delivery'),
            product: $f->string('product', false),
            category: $category === null ? null : Category::fromArray($category),
            names: $f->stringMap('names', false),
            trialDays: $f->int('trial_days', false),
            trialCard: $f->bool('trial_card', false),
            people: $f->int('people', false),
            grants: array_map(static fn (array $g): Grant => Grant::fromArray($g), $f->objects('grants', false)),
            prices: array_map(static fn (array $p): Price => Price::fromArray($p), $f->objects('prices', false)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object(
            ['name' => $this->name, 'kind' => $this->kind, 'buyers' => $this->buyers, 'delivery' => $this->delivery],
            [
                'product' => $this->product,
                'category' => $this->category,
                'names' => $this->names,
                'trial_days' => $this->trialDays,
                'trial_card' => $this->trialCard,
                'people' => $this->people,
                'grants' => $this->grants,
                'prices' => $this->prices,
            ],
        );
    }
}
