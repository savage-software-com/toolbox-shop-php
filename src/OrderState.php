<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * How an order stands, for a thank-you page.
 */
final class OrderState implements JsonSerializable
{
    /**
     * @param string $kind    a Kind constant
     * @param string $term    a Term constant
     * @param string $status  the status of the subscription (Status) or purchase (PurchaseStatus)
     *                        it led to; '' while the payment is on its way
     * @param bool   $paid    it went through: paid, or begun (Gratis, a trial)
     * @param bool   $toolbox it gives access in Account
     */
    public function __construct(
        public readonly string $order,
        public readonly string $product,
        public readonly string $name,
        public readonly string $kind,
        public readonly string $term,
        public readonly string $status,
        public readonly bool $paid,
        public readonly bool $toolbox,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'OrderState');

        return new self(
            order: $f->string('order'),
            product: $f->string('product'),
            name: $f->string('name'),
            kind: $f->string('kind'),
            term: $f->string('term'),
            status: $f->string('status'),
            paid: $f->bool('paid'),
            toolbox: $f->bool('toolbox'),
            createdAt: $f->time('created_at'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'order' => $this->order,
            'product' => $this->product,
            'name' => $this->name,
            'kind' => $this->kind,
            'term' => $this->term,
            'status' => $this->status,
            'paid' => $this->paid,
            'toolbox' => $this->toolbox,
            'created_at' => Json::time($this->createdAt),
        ];
    }
}
