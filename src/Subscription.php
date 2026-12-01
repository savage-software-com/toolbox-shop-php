<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * A subscription as its customer sees it.
 */
final class Subscription implements JsonSerializable
{
    /**
     * @param string                 $term      a Term constant
     * @param string                 $status    a Status constant
     * @param bool                   $free      a year of Gratis, without a payment
     * @param DateTimeImmutable|null $periodEnd the end of the period paid for, exclusive
     */
    public function __construct(
        public readonly string $id,
        public readonly string $product,
        public readonly string $name,
        public readonly string $term,
        public readonly int $cents,
        public readonly int $vatPercent,
        public readonly string $status,
        public readonly bool $free,
        public readonly bool $cancelAtPeriodEnd,
        public readonly DateTimeImmutable $startedAt,
        public readonly ?DateTimeImmutable $periodStart = null,
        public readonly ?DateTimeImmutable $periodEnd = null,
        public readonly string $discountCode = '',
        public readonly ?DateTimeImmutable $endedAt = null,
        public readonly ?PendingChange $pending = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Subscription');
        $pending = $f->optionalObject('pending');

        return new self(
            id: $f->string('id'),
            product: $f->string('product'),
            name: $f->string('name'),
            term: $f->string('term'),
            cents: $f->int('cents'),
            vatPercent: $f->int('vat_percent'),
            status: $f->string('status'),
            free: $f->bool('free'),
            cancelAtPeriodEnd: $f->bool('cancel_at_period_end'),
            startedAt: $f->time('started_at'),
            periodStart: $f->optionalTime('period_start'),
            periodEnd: $f->optionalTime('period_end'),
            discountCode: $f->string('discount_code', false),
            endedAt: $f->optionalTime('ended_at'),
            pending: $pending === null ? null : PendingChange::fromArray($pending),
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
            'term' => $this->term,
            'cents' => $this->cents,
            'vat_percent' => $this->vatPercent,
            'status' => $this->status,
            'free' => $this->free,
            'cancel_at_period_end' => $this->cancelAtPeriodEnd,
            'started_at' => Json::time($this->startedAt),
        ], [
            'period_start' => Json::time($this->periodStart),
            'period_end' => Json::time($this->periodEnd),
            'discount_code' => $this->discountCode,
            'ended_at' => Json::time($this->endedAt),
            'pending' => $this->pending,
        ]);
    }
}
