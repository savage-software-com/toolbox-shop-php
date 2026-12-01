<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * What an order would cost this buyer now, in euro cents.
 */
final class Quote implements JsonSerializable
{
    /**
     * @param string                $term     a Term constant
     * @param string                $vatMode  a VatMode constant
     * @param array<string, string> $problems per field what does not hold yet: the order would be refused
     */
    public function __construct(
        public readonly string $product,
        public readonly string $term,
        public readonly int $cents,
        public readonly int $discountCents,
        public readonly int $vatPercent,
        public readonly bool $vatValid,
        public readonly int $vatCents,
        public readonly int $totalCents,
        public readonly string $discountCode = '',
        public readonly string $discount = '',
        public readonly string $vatMode = '',
        public readonly array $problems = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Quote');

        return new self(
            product: $f->string('product'),
            term: $f->string('term'),
            cents: $f->int('cents'),
            discountCents: $f->int('discount_cents'),
            vatPercent: $f->int('vat_percent'),
            vatValid: $f->bool('vat_valid'),
            vatCents: $f->int('vat_cents'),
            totalCents: $f->int('total_cents'),
            discountCode: $f->string('discount_code', false),
            discount: $f->string('discount', false),
            vatMode: $f->string('vat_mode', false),
            problems: $f->stringMap('problems', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object([
            'product' => $this->product,
            'term' => $this->term,
            'cents' => $this->cents,
            'discount_cents' => $this->discountCents,
            'vat_percent' => $this->vatPercent,
            'vat_valid' => $this->vatValid,
            'vat_cents' => $this->vatCents,
            'total_cents' => $this->totalCents,
        ], [
            'discount_code' => $this->discountCode,
            'discount' => $this->discount,
            'vat_mode' => $this->vatMode,
            'problems' => $this->problems,
        ]);
    }
}
