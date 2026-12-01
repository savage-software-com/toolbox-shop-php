<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Tests\Support;

use SavageSoftware\ToolboxShop\Client;
use SavageSoftware\ToolboxShop\Http\Transport;
use SavageSoftware\ToolboxShop\OrderInput;
use SavageSoftware\ToolboxShop\Term;
use SavageSoftware\ToolboxShop\Testing\FakeShop;

/**
 * A test whose answers of the API are checked against the contract: a test
 * fails when one does not hold to it.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** @var list<CheckingTransport> */
    private array $checking = [];

    protected function checked(Transport $next, string $baseUrl): CheckingTransport
    {
        $checking = new CheckingTransport($next, $baseUrl);
        $this->checking[] = $checking;

        return $checking;
    }

    /**
     * A client of $shop whose answers are checked against the contract.
     */
    protected function client(FakeShop $shop, string $key = FakeShop::SECRET_KEY, ?string $language = null): Client
    {
        return new Client($key, FakeShop::BASE_URL, $this->checked($shop, FakeShop::BASE_URL), $language, 'test-store/1');
    }

    protected function assertPostConditions(): void
    {
        foreach ($this->checking as $checking) {
            self::assertSame([], $checking->problems, 'what the API answered must hold to openapi.json');
        }
    }

    protected static function order(
        string $product = 'toolbox-small',
        string $term = Term::YEAR,
        string $email = 'lars@bakkerij.test',
        string $discountCode = '',
        string $country = 'NL',
        string $vatNumber = 'NL004433008B71',
        bool $acceptTerms = true,
    ): OrderInput {
        return new OrderInput(
            product: $product,
            term: $term,
            discountCode: $discountCode,
            company: 'Bakkerij Mol',
            registration: '12345678',
            vatNumber: $vatNumber,
            street: 'Dorpsstraat 1',
            postcode: '1234 AB',
            city: 'Utrecht',
            country: $country,
            contactName: 'Lars Mol',
            email: $email,
            acceptTerms: $acceptTerms,
        );
    }
}
