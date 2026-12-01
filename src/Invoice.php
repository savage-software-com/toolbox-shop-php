<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * An invoice or credit note of the customer.
 */
final class Invoice implements JsonSerializable
{
    /**
     * @param bool $credit a credit note
     */
    public function __construct(
        public readonly string $id,
        public readonly string $number,
        public readonly DateTimeImmutable $date,
        public readonly int $cents,
        public readonly string $what,
        public readonly bool $credit,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Invoice');

        return new self(
            id: $f->string('id'),
            number: $f->string('number'),
            date: $f->time('date'),
            cents: $f->int('cents'),
            what: $f->string('what'),
            credit: $f->bool('credit'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'date' => Json::time($this->date),
            'cents' => $this->cents,
            'what' => $this->what,
            'credit' => $this->credit,
        ];
    }
}
