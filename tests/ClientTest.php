<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Tests;

use DateTimeImmutable;
use SavageSoftware\ToolboxShop\ChangeInput;
use SavageSoftware\ToolboxShop\Channel;
use SavageSoftware\ToolboxShop\Client;
use SavageSoftware\ToolboxShop\ErrorCode;
use SavageSoftware\ToolboxShop\Exception\ApiException;
use SavageSoftware\ToolboxShop\Exception\InvalidKeyException;
use SavageSoftware\ToolboxShop\Exception\SecretKeyRequiredException;
use SavageSoftware\ToolboxShop\Exception\ShopException;
use SavageSoftware\ToolboxShop\Exception\UnexpectedResponseException;
use SavageSoftware\ToolboxShop\Http\Request;
use SavageSoftware\ToolboxShop\Http\Response;
use SavageSoftware\ToolboxShop\Next;
use SavageSoftware\ToolboxShop\Offer;
use SavageSoftware\ToolboxShop\Status;
use SavageSoftware\ToolboxShop\Term;
use SavageSoftware\ToolboxShop\Testing\FakeShop;
use SavageSoftware\ToolboxShop\Tests\Support\StubTransport;
use SavageSoftware\ToolboxShop\Tests\Support\TestCase;
use SavageSoftware\ToolboxShop\VatMode;

final class ClientTest extends TestCase
{
    public function testTheClientRefusesWhatIsNoKey(): void
    {
        foreach (['', 'stripe_key_123', 'shop_xx_1', 'shop_sk_', "shop_sk_a\r\nb"] as $key) {
            try {
                new Client($key);
                self::fail(sprintf('the client took %s', json_encode($key)));
            } catch (InvalidKeyException $e) {
                self::assertInstanceOf(ShopException::class, $e);
            }
        }

        self::assertTrue((new Client(' ' . FakeShop::SECRET_KEY . "\n"))->isSecret());
        self::assertFalse((new Client(FakeShop::PUBLIC_KEY))->isSecret());
    }

    /**
     * A storefront sells: the offers in a language, a quote, an order that
     * is refused and one that goes, and its state before and after the
     * payment.
     */
    public function testOffersQuoteAndOrder(): void
    {
        $shop = new FakeShop();
        $small = $shop->offers[1];
        $shop->offers[1] = new Offer(
            $small->name, $small->kind, $small->buyers, $small->delivery, $small->product, $small->category,
            ['it' => 'Toolbox · Piccolo team'] + $small->names, $small->trialDays, $small->trialCard, $small->people,
            $small->grants, $small->prices,
        );

        $client = $this->client($shop);

        $offers = $client->offers('it');
        self::assertSame('savage-software-com', $offers->channel->slug);
        self::assertCount(5, $offers->offers);
        self::assertSame('Toolbox · Piccolo team', $offers->offers[1]->name);
        self::assertSame('Toolbox · Small team', $client->offer('toolbox-small', 'en')->name);
        self::assertSame($offers->offers[1]->product, $offers->find('toolbox-small')?->product);

        $year = $offers->offers[1]->priceFor(Term::YEAR);
        self::assertNotNull($year);
        self::assertSame(149000, $year->cents);
        self::assertSame(180290, $year->centsWithVat);
        self::assertNull($offers->offers[1]->priceFor(Term::ONCE));

        try {
            $client->offer('nothing');
            self::fail('an unknown product');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::NOT_FOUND));
            self::assertSame(404, $e->status);
        }

        $quote = $client->quote(self::order(discountCode: 'welcome10'));
        self::assertSame('WELCOME10', $quote->discountCode);
        self::assertSame(14900, $quote->discountCents);
        self::assertSame(VatMode::DUTCH, $quote->vatMode);
        self::assertSame(162261, $quote->totalCents);

        $quote = $client->quote(self::order(country: 'IT', vatNumber: 'IT12345678901', discountCode: 'NOPE'));
        self::assertSame(VatMode::REVERSE, $quote->vatMode);
        self::assertSame(0, $quote->vatCents);
        self::assertNotSame('', $quote->problems['discount_code'] ?? '');

        try {
            $client->createOrder(self::order(email: 'nobody', acceptTerms: false));
            self::fail('a bad order');
        } catch (ApiException $e) {
            self::assertSame(422, $e->status);
            self::assertSame(ErrorCode::INVALID, $e->errorCode);
            self::assertArrayHasKey('accept_terms', $e->fields);
            self::assertArrayHasKey('email', $e->fields);
            self::assertSame('Not everything is right; see per field.', $e->getMessage());
        }

        $started = $client->createOrder(self::order());
        self::assertSame(Next::PAY, $started->next);
        self::assertStringStartsWith(FakeShop::URL . '/pay/', $started->url);

        $state = $client->order($started->order);
        self::assertFalse($state->paid);
        self::assertSame('', $state->status);
        self::assertSame(Term::YEAR, $state->term);
        self::assertTrue($state->toolbox);

        self::assertTrue($shop->pay($started->order));
        self::assertFalse($shop->pay($started->order), 'paid twice');

        $state = $client->order($started->order);
        self::assertTrue($state->paid);
        self::assertSame(Status::ACTIVE, $state->status);

        $started = $client->createOrder(self::order(product: 'toolbox-gratis', term: '', email: 'free@bakkerij.test'));
        self::assertSame(Next::DONE, $started->next);

        $shop->channel = new Channel('savage-software-com', 'savage-software.com', false);

        try {
            $client->createOrder(self::order());
            self::fail('a channel that does not sell');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::NOT_SELLING));
        }
    }

    /**
     * The payment page of FakeShop pays the order when it is opened through
     * it, and sends the customer back to the channel's site.
     */
    public function testThePaymentPage(): void
    {
        $shop = new FakeShop();
        $started = $this->client($shop)->createOrder(self::order());

        $page = $shop->send(new Request('POST', $started->url));
        self::assertSame(303, $page->status);
        self::assertSame('https://savage-software.test/thanks?order=' . $started->order, $page->header('Location'));
        self::assertTrue($this->client($shop)->order($started->order)->paid);
    }

    /**
     * The customer's part: a link, a session, and what the customer's page
     * does, up to signing out.
     */
    public function testTheCustomersPart(): void
    {
        $shop = new FakeShop();
        $shop->doesNotFit = ['toolbox-zzp' => ['5 people in your team, this package is for 1']];

        $client = $this->client($shop);
        $shop->pay($client->createOrder(self::order())->order);

        $client->requestSignInLink('nobody@nowhere.test');
        self::assertSame('', $shop->code('nobody@nowhere.test'));

        $client->requestSignInLink('Lars@Bakkerij.test');

        try {
            $client->signIn('wrong');
            self::fail('a wrong code');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::LINK));
        }

        $session = $client->signIn($shop->code('lars@bakkerij.test'));
        self::assertNotSame('', $session->session);
        self::assertGreaterThan(new DateTimeImmutable('+6 days'), $session->expiresAt);

        $me = $client->me($session->session);
        self::assertSame('Bakkerij Mol', $me->customer->company);
        self::assertCount(1, $me->subscriptions);
        self::assertCount(1, $me->invoices);
        self::assertTrue($me->changePaymentMethod);

        $id = $me->subscriptions[0]->id;

        $subscription = $client->cancelSubscription($session->session, $id);
        self::assertTrue($subscription->cancelAtPeriodEnd);
        self::assertSame(Status::CANCELING, $subscription->status);

        self::assertFalse($client->resumeSubscription($session->session, $id)->cancelAtPeriodEnd);

        $options = $client->changeOptions($session->session, $id, new ChangeInput('toolbox-business', Term::YEAR));
        self::assertCount(2, $options->options);
        self::assertNotNull($options->plan);
        self::assertTrue($options->plan->now);
        self::assertSame(200000, $options->plan->diffCents);
        self::assertNull($client->changeOptions($session->session, $id)->plan);

        try {
            $client->changeSubscription($session->session, $id, new ChangeInput('toolbox-small', Term::YEAR));
            self::fail('a change to the same');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::NO_CHANGE));
        }

        try {
            $client->changeSubscription($session->session, $id, new ChangeInput('toolbox-zzp', Term::YEAR));
            self::fail('a team that does not fit');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::DOES_NOT_FIT));
            self::assertSame(['5 people in your team, this package is for 1'], $e->misfits);
        }

        $shop->doesNotFit = [];

        $plan = $client->changeSubscription($session->session, $id, new ChangeInput('toolbox-zzp', Term::YEAR));
        self::assertFalse($plan->now);
        self::assertNotNull($plan->at);
        self::assertNotNull($client->me($session->session)->subscriptions[0]->pending);

        self::assertNull($client->cancelChange($session->session, $id)->pending);

        self::assertStringStartsWith(FakeShop::URL, $client->paymentMethodUrl($session->session));

        $pdf = $client->invoicePdf($session->session, $me->invoices[0]->id);
        self::assertStringStartsWith('%PDF', $pdf->content);
        self::assertSame($me->invoices[0]->number . '.pdf', $pdf->filename);

        // Shop keeps nothing of a session: signing out is the storefront
        // forgetting it. It stops by itself after a week.
        $client->signOut($session->session);
        self::assertSame('Bakkerij Mol', $client->me($session->session)->customer->company);

        $shop->now = static fn (): DateTimeImmutable => new DateTimeImmutable('+8 days');

        foreach ([$session->session, 'no-such-session', ''] as $gone) {
            try {
                $client->me($gone);
                self::fail(sprintf('signed in with "%s"', $gone));
            } catch (ApiException $e) {
                self::assertTrue($e->is(ErrorCode::SESSION));
                self::assertSame(401, $e->status);
            }
        }
    }

    /**
     * A public key is for a browser: from a server it is refused, and the
     * client does not even try the customer's part with it.
     */
    public function testAPublicKey(): void
    {
        $shop = new FakeShop();
        $checking = $this->checked($shop, FakeShop::BASE_URL);
        $client = new Client(FakeShop::PUBLIC_KEY, FakeShop::BASE_URL, $checking);

        try {
            $client->offers();
            self::fail('a public key from a server');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::ORIGIN));
        }

        $customerPart = [
            static fn () => $client->signIn('code'),
            static fn () => $client->signOut('s'),
            static fn () => $client->me('s'),
            static fn () => $client->cancelSubscription('s', 'sub_1'),
            static fn () => $client->resumeSubscription('s', 'sub_1'),
            static fn () => $client->changeOptions('s', 'sub_1'),
            static fn () => $client->changeSubscription('s', 'sub_1', new ChangeInput('toolbox-zzp', Term::YEAR)),
            static fn () => $client->cancelChange('s', 'sub_1'),
            static fn () => $client->paymentMethodUrl('s'),
            static fn () => $client->invoicePdf('s', 'inv_1'),
        ];

        $sent = array_sum($checking->operations);

        foreach ($customerPart as $i => $call) {
            try {
                $call();
                self::fail(sprintf('call %d of the customer\'s part with a public key', $i));
            } catch (SecretKeyRequiredException $e) {
                self::assertInstanceOf(ShopException::class, $e);
            }
        }

        self::assertSame($sent, array_sum($checking->operations), 'the client sent a call of the customer\'s part');

        // A sign-in link is for the browser too: the client sends it, and
        // Shop refuses it from a server.
        try {
            $client->requestSignInLink('lars@bakkerij.test');
            self::fail('a public key from a server');
        } catch (ApiException $e) {
            self::assertTrue($e->is(ErrorCode::ORIGIN));
        }
    }

    /**
     * The language of a call, the client's own, or none; the key, the
     * session and the User-Agent; never an Origin.
     */
    public function testWhatTheClientSends(): void
    {
        $stub = new StubTransport(static fn (Request $r): Response => new Response(200, ['Content-Type' => 'application/json'], '{"url": "https://pay.example.test/portal"}'));

        $client = new Client(FakeShop::SECRET_KEY, 'https://shop.example.test/api/v1/', $stub, userAgent: 'test-store/1');
        $client->paymentMethodUrl('session-1');

        $request = $stub->last();
        self::assertSame('POST', $request->method);
        self::assertSame('https://shop.example.test/api/v1/me/payment-method', $request->url);
        self::assertSame('Bearer ' . FakeShop::SECRET_KEY, $request->header('Authorization'));
        self::assertSame('session-1', $request->header('Shop-Customer'));
        self::assertSame('test-store/1 toolbox-shop-php/' . Client::VERSION, $request->header('User-Agent'));
        self::assertSame('application/json', $request->header('Accept'));
        self::assertSame('', $request->header('Accept-Language'));
        self::assertSame('', $request->header('Origin'));
        self::assertNull($request->body);

        $client->paymentMethodUrl('s', 'en');
        self::assertSame('en', $stub->last()->header('Accept-Language'));

        $italian = $client->withLanguage('it');
        $italian->paymentMethodUrl('s');
        self::assertSame('it', $stub->last()->header('Accept-Language'));
        self::assertSame('test-store/1 toolbox-shop-php/' . Client::VERSION, $stub->last()->header('User-Agent'));

        $italian->paymentMethodUrl('s', 'nl');
        self::assertSame('nl', $stub->last()->header('Accept-Language'));

        // Any language of the team, such as Danish (HLP-105).
        $client->paymentMethodUrl('s', 'da');
        self::assertSame('da', $stub->last()->header('Accept-Language'));

        $client->paymentMethodUrl('s', "it\r\nX-Evil: 1");
        self::assertSame('', $stub->last()->header('Accept-Language'), 'a language HTTP cannot carry is not sent');

        $client->paymentMethodUrl("a\r\nX-Evil: 1");
        self::assertSame('', $stub->last()->header('Shop-Customer'), 'a session HTTP cannot carry is no session');

        $stub = new StubTransport(static fn (Request $r): Response => new Response(200, ['Content-Type' => 'application/json'], '{}'));
        $client = new Client(FakeShop::SECRET_KEY, 'https://shop.example.test/api/v1', $stub, 'it');

        try {
            $client->changeOptions('s', 'sub/1', new ChangeInput('toolbox business', Term::YEAR));
        } catch (UnexpectedResponseException) {
            // {} is no ChangeOptions; the request is what this is about.
        }

        self::assertSame('https://shop.example.test/api/v1/me/subscriptions/sub%2F1/change?product=toolbox%20business&term=year', $stub->last()->url);
        self::assertSame('it', $stub->last()->header('Accept-Language'));
        self::assertSame('toolbox-shop-php/' . Client::VERSION, $stub->last()->header('User-Agent'));
    }

    /**
     * An answer that is no JSON of the API still becomes an ApiException,
     * with the wait of Retry-After.
     */
    public function testErrorsThatAreNotJson(): void
    {
        $stub = new StubTransport(static fn (Request $r): Response => new Response(429, ['Retry-After' => '60', 'Content-Type' => 'text/plain; charset=utf-8'], "slow down\n"));

        try {
            (new Client(FakeShop::SECRET_KEY, transport: $stub))->offers();
            self::fail('a 429');
        } catch (ApiException $e) {
            self::assertSame(429, $e->status);
            self::assertSame('', $e->errorCode);
            self::assertSame(60, $e->retryAfter);
            self::assertSame('slow down', $e->getMessage());
        }

        $stub = new StubTransport(static fn (Request $r): Response => new Response(502));

        try {
            (new Client(FakeShop::SECRET_KEY, transport: $stub))->offers();
            self::fail('a 502');
        } catch (ApiException $e) {
            self::assertSame('HTTP 502', $e->getMessage());
            self::assertNull($e->retryAfter);
        }
    }

    /**
     * An answer the API took but that is no JSON of it, or not what the
     * contract says, is an UnexpectedResponseException.
     */
    public function testAnswersThatAreNotTheContracts(): void
    {
        $answers = [
            'not JSON' => [new Response(200, ['Content-Type' => 'text/html'], '<html>'), 'no JSON of the API'],
            'a list' => [new Response(200, ['Content-Type' => 'application/json'], '[1, 2]'), 'no object of the API'],
            'a field missing' => [new Response(200, ['Content-Type' => 'application/json'], '{"channel": {"slug": "s", "name": "n", "selling": true}}'), 'Offers.offers is missing'],
            'a field of another type' => [new Response(200, ['Content-Type' => 'application/json'], '{"channel": {"slug": "s", "name": "n", "selling": "yes"}, "offers": []}'), 'Channel.selling is no boolean'],
        ];

        foreach ($answers as $what => [$response, $message]) {
            $client = new Client(FakeShop::SECRET_KEY, transport: new StubTransport(static fn (Request $r): Response => $response));

            try {
                $client->offers();
                self::fail($what);
            } catch (UnexpectedResponseException $e) {
                self::assertStringContainsString($message, $e->getMessage(), $what);
            }
        }

        // A field the contract does not know yet is no problem.
        $client = new Client(FakeShop::SECRET_KEY, transport: new StubTransport(static fn (Request $r): Response => new Response(200, [], '{"channel": {"slug": "s", "name": "n", "selling": true, "new": 1}, "offers": [], "new": {}}')));
        self::assertSame([], $client->offers()->offers);
    }

    /**
     * The file name of an invoice: from the answer, without anything that
     * makes it a path or breaks a header.
     */
    public function testTheFileNameOfAnInvoice(): void
    {
        $names = [
            'attachment; filename="202601000042.pdf"' => '202601000042.pdf',
            'attachment; filename=202601000042.pdf' => '202601000042.pdf',
            "attachment; filename=\"x.pdf\"; filename*=UTF-8''fattura%20n%C2%BA%2042.pdf" => 'fattura nº 42.pdf',
            'attachment; filename="../../etc/passwd"' => '....etcpasswd',
            'attachment; filename=".."' => 'inv_1.pdf',
            'attachment' => 'inv_1.pdf',
            '' => 'inv_1.pdf',
        ];

        foreach ($names as $disposition => $name) {
            $stub = new StubTransport(static fn (Request $r): Response => new Response(200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition], '%PDF-1.4'));
            $pdf = (new Client(FakeShop::SECRET_KEY, transport: $stub))->invoicePdf('s', 'inv_1');

            self::assertSame($name, $pdf->filename, $disposition);
            self::assertSame('%PDF-1.4', $pdf->content);
            self::assertSame('application/pdf, application/json', $stub->last()->header('Accept'));
        }
    }
}
