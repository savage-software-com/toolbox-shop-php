<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * An order (Client::createOrder), or the question what one costs
 * (Client::quote). Use named arguments:
 *
 *     new OrderInput(product: 'toolbox-small', term: Term::YEAR, company: 'Bakkerij Mol', …, acceptTerms: true)
 */
final class OrderInput implements JsonSerializable
{
    /**
     * @param string $term       Term::MONTH or Term::YEAR for a subscription, '' for a purchase paid once
     * @param string $buyer      Buyer::BUSINESS (the default) or Buyer::PERSON
     * @param string $country    ISO 3166-1 alpha-2, such as NL or IT
     * @param bool   $waiver     a private person waives the right of withdrawal for a delivery that starts at once
     * @param bool   $trial      start with the offer's trial, when it has one
     * @param bool   $afterFree  have the payment start when the customer's year of Gratis ends
     */
    public function __construct(
        public readonly string $product,
        public readonly string $term = '',
        public readonly string $discountCode = '',
        public readonly string $buyer = '',
        public readonly string $company = '',
        public readonly string $registration = '',
        public readonly string $vatNumber = '',
        public readonly string $street = '',
        public readonly string $postcode = '',
        public readonly string $city = '',
        public readonly string $country = '',
        public readonly string $contactName = '',
        public readonly string $email = '',
        public readonly bool $acceptTerms = false,
        public readonly bool $waiver = false,
        public readonly bool $trial = false,
        public readonly bool $afterFree = false,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'OrderInput');

        return new self(
            product: $f->string('product'),
            term: $f->string('term', false),
            discountCode: $f->string('discount_code', false),
            buyer: $f->string('buyer', false),
            company: $f->string('company', false),
            registration: $f->string('registration', false),
            vatNumber: $f->string('vat_number', false),
            street: $f->string('street', false),
            postcode: $f->string('postcode', false),
            city: $f->string('city', false),
            country: $f->string('country', false),
            contactName: $f->string('contact_name', false),
            email: $f->string('email', false),
            acceptTerms: $f->bool('accept_terms', false),
            waiver: $f->bool('waiver', false),
            trial: $f->bool('trial', false),
            afterFree: $f->bool('after_free', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object(['product' => $this->product], [
            'term' => $this->term,
            'discount_code' => $this->discountCode,
            'buyer' => $this->buyer,
            'company' => $this->company,
            'registration' => $this->registration,
            'vat_number' => $this->vatNumber,
            'street' => $this->street,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'country' => $this->country,
            'contact_name' => $this->contactName,
            'email' => $this->email,
            'accept_terms' => $this->acceptTerms,
            'waiver' => $this->waiver,
            'trial' => $this->trial,
            'after_free' => $this->afterFree,
        ]);
    }
}
