<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;

/**
 * Who is signed in.
 */
final class Customer implements JsonSerializable
{
    /**
     * @param string $kind Buyer::BUSINESS or Buyer::PERSON
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $company,
        public readonly string $contactName,
        public readonly string $email,
        public readonly string $country,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Customer');

        return new self(
            kind: $f->string('kind'),
            company: $f->string('company'),
            contactName: $f->string('contact_name'),
            email: $f->string('email'),
            country: $f->string('country'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'kind' => $this->kind,
            'company' => $this->company,
            'contact_name' => $this->contactName,
            'email' => $this->email,
            'country' => $this->country,
        ];
    }
}
