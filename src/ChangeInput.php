<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;

/**
 * A change of a subscription to another product or term.
 */
final class ChangeInput implements JsonSerializable
{
    /**
     * @param string $term Term::MONTH or Term::YEAR
     */
    public function __construct(
        public readonly string $product,
        public readonly string $term,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'ChangeInput');

        return new self(product: $f->string('product'), term: $f->string('term'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['product' => $this->product, 'term' => $this->term];
    }
}
