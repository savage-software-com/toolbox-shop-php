<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Tests\Integration;

use SavageSoftware\ToolboxShop\ChangeInput;
use SavageSoftware\ToolboxShop\Client;
use SavageSoftware\ToolboxShop\ErrorCode;
use SavageSoftware\ToolboxShop\Exception\ApiException;
use SavageSoftware\ToolboxShop\Exception\TransportException;
use SavageSoftware\ToolboxShop\Http\CurlTransport;
use SavageSoftware\ToolboxShop\Http\Request;
use SavageSoftware\ToolboxShop\Next;
use SavageSoftware\ToolboxShop\OrderInput;
use SavageSoftware\ToolboxShop\OrderState;
use SavageSoftware\ToolboxShop\Status;
use SavageSoftware\ToolboxShop\Term;
use SavageSoftware\ToolboxShop\Tests\Support\CheckingTransport;
use SavageSoftware\ToolboxShop\Tests\Support\Contract;
use SavageSoftware\ToolboxShop\Tests\Support\TestCase;
use SavageSoftware\ToolboxShop\VatMode;

/**
 * The client against a real Shop: shop-dev, Shop's program for one
 * machine, with its stand-in payment page and its tools under /dev
 * (composer test:shop; SHOP_DEV_URL is http://127.0.0.1:7901 when not set).
 * Every request and answer is checked against openapi.json, every operation
 * is called, and the copy of the contract must be Shop's own.
 */
final class AgainstShopTest extends TestCase
{
    private string $base = '';

    private CurlTransport $dev;

    protected function setUp(): void
    {
        $base = getenv('SHOP_DEV_URL');
        $this->base = rtrim(is_string($base) && $base !== '' ? $base : 'http://127.0.0.1:7901', '/');
        $this->dev = new CurlTransport();
    }

    public function testAgainstShop(): void
    {
        self::sameContract();

        $key = $this->devCall('POST', '/dev/keys?channel=savage-software-com&kind=secret');
        self::assertIsArray($key);
        self::assertIsString($key['key'] ?? null);

        $checking = $this->checked(new CurlTransport(), $this->base . '/api/v1');
        $client = new Client($key['key'], $this->base . '/api/v1', $checking, userAgent: 'toolbox-shop-php-test');

        $offers = $client->offers('en');
        self::assertNotEmpty($offers->offers);
        self::assertSame('savage-software-com', $offers->channel->slug);
        self::assertSame('toolbox-small', $client->offer('toolbox-small', 'it')->product);

        $email = sprintf('php-client-%s@example.test', hrtime(true));
        $order = self::order(email: $email);

        $quote = $client->quote($order);
        self::assertSame(180290, $quote->totalCents);
        self::assertSame(VatMode::DUTCH, $quote->vatMode);

        try {
            $client->createOrder(new OrderInput(product: 'toolbox-small', term: Term::YEAR), 'en');
            self::fail('an empty order');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::INVALID));
            self::assertNotEmpty($e->fields);
        }

        $started = $client->createOrder($order);
        self::assertSame(Next::PAY, $started->next);
        self::assertFalse($client->order($started->order)->paid);

        // Paying at shop-dev's stand-in of the payment page.
        $this->devCall('POST', $started->url);

        $state = $this->waitPaid($client, $started->order);
        self::assertSame(Status::ACTIVE, $state->status);
        self::assertTrue($state->toolbox);

        try {
            $client->signIn('no-such-code');
            self::fail('a wrong code');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::LINK));
        }

        $session = $this->signIn($client, $email);

        $me = $client->me($session);
        self::assertSame($email, $me->customer->email);
        self::assertCount(1, $me->subscriptions);

        $id = $me->subscriptions[0]->id;

        self::assertTrue($client->cancelSubscription($session, $id)->cancelAtPeriodEnd);
        self::assertFalse($client->resumeSubscription($session, $id)->cancelAtPeriodEnd);

        $options = $client->changeOptions($session, $id, new ChangeInput('toolbox-business', Term::YEAR));
        self::assertNotNull($options->plan);
        self::assertTrue($options->plan->now);

        // Smaller, at the end of the period; and let go again.
        $plan = $client->changeSubscription($session, $id, new ChangeInput('toolbox-zzp', Term::YEAR));
        self::assertFalse($plan->now);
        self::assertNotNull($plan->at);
        self::assertNotNull($client->me($session)->subscriptions[0]->pending);
        self::assertNull($client->cancelChange($session, $id)->pending);

        self::assertStringStartsWith('http', $client->paymentMethodUrl($session));

        // Shop lists only the invoices Flow made: shop-dev has them when it
        // runs with a local Flow (SHOP_FLOW_URL). Without, the call is still
        // made, and its refusal checked against the contract.
        $invoices = $this->invoices($client, $session);
        foreach ($invoices as $invoice) {
            $pdf = $client->invoicePdf($session, $invoice->id);
            self::assertStringStartsWith('%PDF', $pdf->content, $invoice->number);
            self::assertSame($invoice->number . '.pdf', $pdf->filename);
        }

        if ($invoices === []) {
            fwrite(STDERR, "shop-dev made no invoice (no local Flow, SHOP_FLOW_URL): invoicePdf is checked by its refusal only\n");

            try {
                $client->invoicePdf($session, 'no-such-invoice');
                self::fail('the PDF of no invoice');
            } catch (ApiException $e) {
                self::assertContains($e->errorCode, [ErrorCode::NOT_FOUND, ErrorCode::FAILED], $e->getMessage());
            }
        }

        // Shop keeps nothing of a session: signing out is the storefront
        // forgetting it.
        $client->signOut($session);

        try {
            $client->me('no-such-session');
            self::fail('signed in without a session');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::SESSION));
        }

        self::everyOperation($checking);
    }

    /**
     * Fails when the copy of the contract differs from the one in a checkout
     * of Shop beside this one.
     */
    private static function sameContract(): void
    {
        $theirs = dirname(__DIR__, 3) . '/shop/api/openapi.json';
        if (!is_file($theirs)) {
            fwrite(STDERR, "no checkout of Shop beside this one: the copy of openapi.json is not compared\n");

            return;
        }

        self::assertFileEquals($theirs, Contract::file(), "openapi.json differs from Shop's api/openapi.json: copy it, and follow the change");
    }

    private static function everyOperation(CheckingTransport $checking): void
    {
        $all = array_map(static fn (array $o): string => $o['id'], Contract::load()->operations());
        $missing = array_values(array_diff($all, array_keys($checking->operations)));

        self::assertSame([], $missing, 'operations the test did not call');
    }

    /**
     * A request to shop-dev itself; its JSON answer, or null.
     */
    private function devCall(string $method, string $address): mixed
    {
        if (str_starts_with($address, '/')) {
            $address = $this->base . $address;
        }

        try {
            $response = $this->dev->send(new Request($method, $address));
        } catch (TransportException $e) {
            self::fail(sprintf('%s (is shop-dev running? task dev in the Shop repository)', $e->getMessage()));
        }

        self::assertLessThan(400, $response->status, sprintf('%s %s: %d %s', $method, $address, $response->status, $response->body));

        return $response->mediaType() === 'application/json' ? json_decode($response->body, true) : null;
    }

    private function waitPaid(Client $client, string $order): OrderState
    {
        for ($i = 0; $i < 40; $i++) {
            $state = $client->order($order);
            if ($state->paid) {
                return $state;
            }

            usleep(250_000);
        }

        self::fail('the order was not paid within ten seconds');
    }

    /**
     * The customer's invoices, after Shop's outbox went out: none when
     * shop-dev has no Flow.
     *
     * @return list<\SavageSoftware\ToolboxShop\Invoice>
     */
    private function invoices(Client $client, string $session): array
    {
        for ($i = 0; $i < 6; $i++) {
            $this->devCall('POST', '/dev/outbox');

            $invoices = $client->me($session)->invoices;
            if ($invoices !== []) {
                return $invoices;
            }

            usleep(250_000);
        }

        return [];
    }

    /**
     * Asks for a link to $email, reads it from shop-dev's mail, and signs in
     * with its code.
     */
    private function signIn(Client $client, string $email): string
    {
        $before = $this->devCall('GET', '/dev/mails');
        self::assertIsArray($before);

        $client->requestSignInLink($email);

        $mails = $this->devCall('GET', '/dev/mails?from=' . count($before));
        self::assertIsArray($mails);

        foreach ($mails as $mail) {
            if (!is_array($mail) || !is_array($mail['to'] ?? null) || !is_string($mail['text'] ?? null)) {
                continue;
            }

            if (count($mail['to']) === 1 && is_string($mail['to'][0]) && strcasecmp($mail['to'][0], $email) === 0
                && preg_match('/[?&](?:code|t)=([^\s&]+)/', $mail['text'], $m) === 1) {
                return $client->signIn(urldecode($m[1]))->session;
            }
        }

        self::fail(sprintf("no sign-in link to %s in shop-dev's mail", $email));
    }
}
