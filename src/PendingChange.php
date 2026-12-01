<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * A change of a subscription planned for the end of the period.
 */
final class PendingChange implements JsonSerializable
{
    /**
     * @param string $term a Term constant
     */
    public function __construct(
        public readonly string $product,
        public readonly string $name,
        public readonly string $term,
        public readonly int $cents,
        public readonly DateTimeImmutable $at,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'PendingChange');

        return new self(
            product: $f->string('product'),
            name: $f->string('name'),
            term: $f->string('term'),
            cents: $f->int('cents'),
            at: $f->time('at'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'product' => $this->product,
            'name' => $this->name,
            'term' => $this->term,
            'cents' => $this->cents,
            'at' => Json::time($this->at),
        ];
    }
}
