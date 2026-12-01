<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;

/**
 * What a term costs, in euro cents: without VAT, the Dutch VAT a business in
 * the Netherlands or a private person in the EU pays on top, and with it.
 */
final class Price implements JsonSerializable
{
    /**
     * @param string $term a Term constant
     */
    public function __construct(
        public readonly string $term,
        public readonly int $cents,
        public readonly int $vatPercent,
        public readonly int $centsWithVat,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Price');

        return new self(
            term: $f->string('term'),
            cents: $f->int('cents'),
            vatPercent: $f->int('vat_percent'),
            centsWithVat: $f->int('cents_with_vat'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'term' => $this->term,
            'cents' => $this->cents,
            'vat_percent' => $this->vatPercent,
            'cents_with_vat' => $this->centsWithVat,
        ];
    }
}
