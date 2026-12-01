<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * What a change does: at once ($now, with $diffCents paid now) or at the end
 * of the period ($at).
 */
final class ChangePlan implements JsonSerializable
{
    /**
     * @param string       $term    a Term constant
     * @param bool         $fits    false when the team uses more than the package allows; $misfits say what
     * @param list<string> $misfits
     */
    public function __construct(
        public readonly string $product,
        public readonly string $name,
        public readonly string $term,
        public readonly bool $now,
        public readonly int $cents,
        public readonly int $diffCents,
        public readonly bool $keepsDiscount,
        public readonly bool $fits,
        public readonly ?DateTimeImmutable $at = null,
        public readonly string $discountCode = '',
        public readonly array $misfits = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'ChangePlan');

        return new self(
            product: $f->string('product'),
            name: $f->string('name'),
            term: $f->string('term'),
            now: $f->bool('now'),
            cents: $f->int('cents'),
            diffCents: $f->int('diff_cents'),
            keepsDiscount: $f->bool('keeps_discount'),
            fits: $f->bool('fits'),
            at: $f->optionalTime('at'),
            discountCode: $f->string('discount_code', false),
            misfits: $f->strings('misfits', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object([
            'product' => $this->product,
            'name' => $this->name,
            'term' => $this->term,
            'now' => $this->now,
            'cents' => $this->cents,
            'diff_cents' => $this->diffCents,
            'keeps_discount' => $this->keepsDiscount,
            'fits' => $this->fits,
        ], [
            'at' => Json::time($this->at),
            'discount_code' => $this->discountCode,
            'misfits' => $this->misfits,
        ]);
    }
}
