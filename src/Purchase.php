<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * A purchase paid once.
 */
final class Purchase implements JsonSerializable
{
    /**
     * @param string $status       a PurchaseStatus constant
     * @param string $deliveryNote what the team wrote when it delivered, such as a licence code
     */
    public function __construct(
        public readonly string $id,
        public readonly string $product,
        public readonly string $name,
        public readonly int $totalCents,
        public readonly string $status,
        public readonly DateTimeImmutable $paidAt,
        public readonly ?DateTimeImmutable $deliveredAt = null,
        public readonly string $deliveryNote = '',
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Purchase');

        return new self(
            id: $f->string('id'),
            product: $f->string('product'),
            name: $f->string('name'),
            totalCents: $f->int('total_cents'),
            status: $f->string('status'),
            paidAt: $f->time('paid_at'),
            deliveredAt: $f->optionalTime('delivered_at'),
            deliveryNote: $f->string('delivery_note', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object([
            'id' => $this->id,
            'product' => $this->product,
            'name' => $this->name,
            'total_cents' => $this->totalCents,
            'status' => $this->status,
            'paid_at' => Json::time($this->paidAt),
        ], [
            'delivered_at' => Json::time($this->deliveredAt),
            'delivery_note' => $this->deliveryNote,
        ]);
    }
}
