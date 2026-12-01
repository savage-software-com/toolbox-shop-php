<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * The products a subscription can change to, and with a preview what that
 * change does.
 */
final class ChangeOptions implements JsonSerializable
{
    /**
     * @param list<Offer> $options
     */
    public function __construct(
        public readonly Subscription $subscription,
        public readonly array $options,
        public readonly ?ChangePlan $plan = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'ChangeOptions');
        $plan = $f->optionalObject('plan');

        return new self(
            subscription: Subscription::fromArray($f->object('subscription')),
            options: array_map(static fn (array $o): Offer => Offer::fromArray($o), $f->objects('options')),
            plan: $plan === null ? null : ChangePlan::fromArray($plan),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object(['subscription' => $this->subscription, 'options' => $this->options], ['plan' => $this->plan]);
    }
}
