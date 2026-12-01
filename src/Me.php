<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;

/**
 * What the signed-in customer has at the channel's team.
 */
final class Me implements JsonSerializable
{
    /**
     * @param list<Subscription> $subscriptions
     * @param list<Purchase>     $purchases
     * @param list<Invoice>      $invoices
     * @param bool               $changePaymentMethod the customer can change how they pay (Client::paymentMethodUrl)
     */
    public function __construct(
        public readonly Customer $customer,
        public readonly array $subscriptions,
        public readonly array $purchases,
        public readonly array $invoices,
        public readonly bool $changePaymentMethod,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Me');

        return new self(
            customer: Customer::fromArray($f->object('customer')),
            subscriptions: array_map(static fn (array $s): Subscription => Subscription::fromArray($s), $f->objects('subscriptions')),
            purchases: array_map(static fn (array $p): Purchase => Purchase::fromArray($p), $f->objects('purchases')),
            invoices: array_map(static fn (array $i): Invoice => Invoice::fromArray($i), $f->objects('invoices')),
            changePaymentMethod: $f->bool('change_payment_method'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'customer' => $this->customer,
            'subscriptions' => $this->subscriptions,
            'purchases' => $this->purchases,
            'invoices' => $this->invoices,
            'change_payment_method' => $this->changePaymentMethod,
        ];
    }
}
