<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * An order begun: send the customer to $url.
 */
final class OrderStarted implements JsonSerializable
{
    /**
     * @param string $next a Next constant: Next::PAY for the provider's payment page,
     *                     Next::DONE (Gratis) for the thank-you page
     */
    public function __construct(
        public readonly string $order,
        public readonly string $next,
        public readonly string $url,
        public readonly string $provider = '',
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'OrderStarted');

        return new self(
            order: $f->string('order'),
            next: $f->string('next'),
            url: $f->string('url'),
            provider: $f->string('provider', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object(
            ['order' => $this->order, 'next' => $this->next, 'url' => $this->url],
            ['provider' => $this->provider],
        );
    }
}
