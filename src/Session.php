<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * A signed-in customer's session. Keep it on the server, or in a cookie
 * scripts cannot read (see Cookies).
 */
final class Session implements JsonSerializable
{
    public function __construct(
        public readonly string $session,
        public readonly DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Session');

        return new self(session: $f->string('session'), expiresAt: $f->time('expires_at'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['session' => $this->session, 'expires_at' => Json::time($this->expiresAt)];
    }
}
