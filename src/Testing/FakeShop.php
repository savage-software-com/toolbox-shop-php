<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Testing;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use SavageSoftware\ToolboxShop\Buyer;
use SavageSoftware\ToolboxShop\ChangeInput;
use SavageSoftware\ToolboxShop\ChangeOptions;
use SavageSoftware\ToolboxShop\ChangePlan;
use SavageSoftware\ToolboxShop\Channel;
use SavageSoftware\ToolboxShop\Client;
use SavageSoftware\ToolboxShop\Customer;
use SavageSoftware\ToolboxShop\ErrorCode;
use SavageSoftware\ToolboxShop\Exception\UnexpectedResponseException;
use SavageSoftware\ToolboxShop\Grant;
use SavageSoftware\ToolboxShop\Http\Request;
use SavageSoftware\ToolboxShop\Http\Response;
use SavageSoftware\ToolboxShop\Http\Transport;
use SavageSoftware\ToolboxShop\Internal\Json;
use SavageSoftware\ToolboxShop\Invoice;
use SavageSoftware\ToolboxShop\Kind;
use SavageSoftware\ToolboxShop\Me;
use SavageSoftware\ToolboxShop\Next;
use SavageSoftware\ToolboxShop\Offer;
use SavageSoftware\ToolboxShop\Offers;
use SavageSoftware\ToolboxShop\OrderInput;
use SavageSoftware\ToolboxShop\OrderStarted;
use SavageSoftware\ToolboxShop\OrderState;
use SavageSoftware\ToolboxShop\PendingChange;
use SavageSoftware\ToolboxShop\Price;
use SavageSoftware\ToolboxShop\Purchase;
use SavageSoftware\ToolboxShop\PurchaseStatus;
use SavageSoftware\ToolboxShop\Quote;
use SavageSoftware\ToolboxShop\Session;
use SavageSoftware\ToolboxShop\Status;
use SavageSoftware\ToolboxShop\Subscription;
use SavageSoftware\ToolboxShop\Term;
use SavageSoftware\ToolboxShop\VatMode;

/**
 * A Shop in memory with the storefront API, to test a storefront without a
 * network: give it to the client as its transport. It sells the Toolbox
 * (three packages by the month or the year, and a year of Gratis) and a
 * licence paid once, takes an order, and pays it when the test says so
 * (pay()) or when the order's payment page is opened through it. Its answers
 * follow the same contract (openapi.json) as Shop's; its messages are in
 * English. As at Shop, signing out keeps nothing: a session works until it
 * expires, a week after signing in (move $now to see that).
 *
 *     $shop = new FakeShop();
 *     $client = $shop->client();
 *     $started = $client->createOrder($order);
 *     $shop->pay($started->order);
 *
 * Change its public properties before the first request, or between two.
 */
final class FakeShop implements Transport
{
    /** The channel's secret key: made up, for tests only. */
    public const SECRET_KEY = 'shop_sk_test_0000000000000000000000000000000000000';

    /** The channel's public key: made up, for tests only. */
    public const PUBLIC_KEY = 'shop_pk_test_0000000000000000000000000000000000000';

    /** Where the fake lives; nothing is ever sent there. */
    public const URL = 'https://shop.test';

    /** The address of its API, for the client's $baseUrl. */
    public const BASE_URL = self::URL . '/api/v1';

    private const API = '/api/v1';

    /** The channel of the keys. */
    public Channel $channel;

    /** @var list<string> the sites the public key works from */
    public array $origins = ['https://savage-software.test'];

    /** @var array<int, Offer> what the channel sells; replace one by its index, or all */
    public array $offers;

    /** @var array<string, int> the discount codes, with their percentage off */
    public array $discounts = ['WELCOME10' => 10];

    /** @var array<string, list<string>> a change to a product is refused, with these misfits */
    public array $doesNotFit = [];

    /** @var Closure(): DateTimeImmutable the time of the fake */
    public Closure $now;

    /** @var array<string, array{input: OrderInput, offer: Offer, state: OrderState}> */
    private array $orders = [];

    /** @var array<string, array{info: Customer, subscriptions: list<Subscription>, purchases: list<Purchase>, invoices: list<Invoice>}> */
    private array $customers = [];

    /** @var array<string, string> the code of a sign-in link → e-mail address */
    private array $codes = [];

    /** @var array<string, array{email: string, expires: DateTimeImmutable}> session → who, until when */
    private array $sessions = [];

    /** @var array<string, string> e-mail address → its last code */
    private array $sent = [];

    private int $next = 0;

    public function __construct()
    {
        $this->channel = new Channel(
            slug: 'savage-software-com',
            name: 'savage-software.com',
            selling: true,
            website: 'https://savage-software.test',
            termsUrl: 'https://savage-software.test/terms',
        );
        $this->offers = self::toolbox();
        $this->now = static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /**
     * What a FakeShop sells at first: the Toolbox's ZZP, Small team and
     * Business by the month or the year, Gratis, and a licence paid once.
     *
     * @return list<Offer>
     */
    public static function toolbox(): array
    {
        $package = static fn (string $code, string $name, int $people, int $month): Offer => new Offer(
            name: $name,
            kind: Kind::SUBSCRIPTION,
            buyers: 'business',
            delivery: 'toolbox',
            product: $code,
            names: ['nl' => $name, 'en' => $name, 'it' => $name],
            trialDays: 30,
            people: $people,
            grants: [new Grant('flow', ['people' => $people, 'projects' => Grant::UNLIMITED])],
            prices: [
                new Price(Term::MONTH, $month, 21, self::withVat($month)),
                new Price(Term::YEAR, $month * 10, 21, self::withVat($month * 10)),
            ],
        );

        return [
            $package('toolbox-zzp', 'Toolbox · ZZP', 1, 3900),
            $package('toolbox-small', 'Toolbox · Small team', 5, 14900),
            $package('toolbox-business', 'Toolbox · Business', 15, 34900),
            new Offer(
                name: 'Toolbox · Gratis',
                kind: Kind::FREE,
                buyers: 'business',
                delivery: 'toolbox',
                product: 'toolbox-gratis',
                people: 1,
                prices: [new Price(Term::YEAR, 0, 21, 0)],
            ),
            new Offer(
                name: 'Licence',
                kind: Kind::ONCE,
                buyers: 'everyone',
                delivery: 'manual',
                product: 'licence',
                prices: [new Price(Term::ONCE, 4900, 21, self::withVat(4900))],
            ),
        ];
    }

    private static function withVat(int $cents): int
    {
        return $cents + intdiv($cents * 21 + 50, 100);
    }

    /**
     * A client of the fake, with its secret key unless another is given.
     */
    public function client(string $key = self::SECRET_KEY, ?string $language = null, ?string $userAgent = null): Client
    {
        return new Client($key, self::BASE_URL, $this, $language, $userAgent);
    }

    /**
     * The code of the last sign-in link mailed to $email, or ''.
     */
    public function code(string $email): string
    {
        return $this->sent[strtolower($email)] ?? '';
    }

    /**
     * Pays the order, as the provider would: the customer, the subscription
     * or purchase, and an invoice. It reports whether there was such an
     * order not paid yet.
     */
    public function pay(string $orderId): bool
    {
        if (!isset($this->orders[$orderId]) || $this->orders[$orderId]['state']->paid) {
            return false;
        }

        $this->complete($orderId);

        return true;
    }

    public function send(Request $request): Response
    {
        $path = $request->path();

        // The provider's payment page: paying, and going back to the
        // channel's site.
        if (str_starts_with($request->url, self::URL . '/pay/')) {
            $id = rawurldecode(substr($path, strlen('/pay/')));
            $this->pay($id);

            return new Response(303, ['Location' => $this->channel->website . '/thanks?order=' . rawurlencode($id)]);
        }

        if (!str_starts_with($request->url, self::URL . self::API . '/')) {
            return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
        }

        $path = substr($path, strlen(self::API));

        foreach ($this->routes() as [$method, $pattern, $secret, $customer, $handler]) {
            if ($request->method !== $method || preg_match($pattern, $path, $m) !== 1) {
                continue;
            }

            $refused = $this->key($request, $secret);
            if ($refused !== null) {
                return $refused;
            }

            // A route of the customer's part lets a request in with the
            // session of a customer.
            $email = '';
            if ($customer) {
                $session = $this->sessions[$request->header('Shop-Customer')] ?? null;
                $email = $session !== null && $session['expires'] > $this->now() ? $session['email'] : '';
                if (!isset($this->customers[$email])) {
                    return self::problem(401, ErrorCode::SESSION, 'The customer is not (or no longer) signed in.');
                }
            }

            return $handler($request, array_values(array_map('rawurldecode', array_slice($m, 1))), $email);
        }

        return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
    }

    /**
     * The routes: method, path, whether they need the secret key and a
     * signed-in customer, and what answers. A handler gets the request, the
     * parts of the path, and the signed-in customer's e-mail address ('' when
     * the route has no customer).
     *
     * @return list<array{string, string, bool, bool, Closure(Request, list<string>, string): Response}>
     */
    private function routes(): array
    {
        $id = '([^/]+)';

        return [
            ['GET', '#^/offers$#', false, false, $this->offersAnswer(...)],
            ['GET', "#^/offers/$id$#", false, false, $this->offer(...)],
            ['POST', '#^/quotes$#', false, false, $this->quote(...)],
            ['POST', '#^/orders$#', false, false, $this->createOrder(...)],
            ['GET', "#^/orders/$id$#", false, false, $this->orderState(...)],
            ['POST', '#^/customers/link$#', false, false, $this->link(...)],
            ['POST', '#^/customers/sessions$#', true, false, $this->signIn(...)],
            ['DELETE', '#^/customers/sessions/current$#', true, false, $this->signOut(...)],
            ['GET', '#^/me$#', true, true, $this->getMe(...)],
            ['POST', "#^/me/subscriptions/$id/cancel$#", true, true, $this->cancel(...)],
            ['POST', "#^/me/subscriptions/$id/resume$#", true, true, $this->resume(...)],
            ['GET', "#^/me/subscriptions/$id/change$#", true, true, $this->changeOptions(...)],
            ['POST', "#^/me/subscriptions/$id/change$#", true, true, $this->change(...)],
            ['POST', "#^/me/subscriptions/$id/change/cancel$#", true, true, $this->changeCancel(...)],
            ['POST', '#^/me/payment-method$#', true, true, $this->paymentMethod(...)],
            ['GET', "#^/me/invoices/$id/pdf$#", true, true, $this->invoicePdf(...)],
        ];
    }

    /**
     * Lets a request in with a key of the channel, as Shop does; $secret
     * asks for the secret key. A refusal, or null.
     */
    private function key(Request $request, bool $secret): ?Response
    {
        $authorization = $request->header('Authorization');
        $key = str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : '';
        $origin = $request->header('Origin');

        return match (true) {
            $key !== self::SECRET_KEY && $key !== self::PUBLIC_KEY => self::problem(401, ErrorCode::BAD_KEY, 'The key is wrong, or revoked.'),
            $key === self::SECRET_KEY && $origin !== '' => self::problem(403, ErrorCode::SECRET_IN_BROWSER, 'A secret key belongs on a server, never in a browser.'),
            $key === self::PUBLIC_KEY && !in_array($origin, $this->origins, true) => self::problem(403, ErrorCode::ORIGIN, "This public key works only from the channel's sites."),
            $secret && $key !== self::SECRET_KEY => self::problem(403, ErrorCode::SECRET_KEY, 'This needs the secret key, from a server.'),
            default => null,
        };
    }

    /**
     * An error of the API.
     *
     * @param array<string, string> $fields
     * @param list<string>          $misfits
     */
    private static function problem(int $status, string $code, string $message, array $fields = [], array $misfits = []): Response
    {
        return self::json($status, Json::object(['error' => $code, 'message' => $message], ['fields' => $fields, 'misfits' => $misfits]));
    }

    /**
     * @param array<array-key, mixed>|\JsonSerializable $value
     */
    private static function json(int $status, array|\JsonSerializable $value): Response
    {
        return new Response($status, ['Content-Type' => 'application/json; charset=utf-8'], Json::encode($value) . "\n");
    }

    /**
     * The body of a request as an object with only the fields in $known, or
     * the refusal of a body Shop would not understand.
     *
     * @param list<string> $known
     *
     * @return array<array-key, mixed>|Response
     */
    private static function body(Request $request, array $known): array|Response
    {
        try {
            $data = json_decode($request->body ?? '', true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return self::problem(400, ErrorCode::BAD_JSON, 'This is no JSON Shop understands: ' . $e->getMessage());
        }

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            return self::problem(400, ErrorCode::BAD_JSON, 'This is no JSON Shop understands: no object.');
        }

        foreach (array_keys($data) as $name) {
            if (!in_array($name, $known, true)) {
                return self::problem(400, ErrorCode::BAD_JSON, sprintf('This is no JSON Shop understands: unknown field "%s".', $name));
            }
        }

        return $data;
    }

    private static function orderInput(Request $request): OrderInput|Response
    {
        $data = self::body($request, [
            'product', 'term', 'discount_code', 'buyer', 'company', 'registration', 'vat_number', 'street', 'postcode',
            'city', 'country', 'contact_name', 'email', 'accept_terms', 'waiver', 'trial', 'after_free',
        ]);
        if ($data instanceof Response) {
            return $data;
        }

        try {
            return OrderInput::fromArray($data);
        } catch (UnexpectedResponseException $e) {
            return self::problem(400, ErrorCode::BAD_JSON, 'This is no JSON Shop understands: ' . $e->getMessage());
        }
    }

    /**
     * The language of the names the request asks for, as its first tag (da
     * of da-DK); Dutch without one.
     */
    private static function language(Request $request): string
    {
        $first = explode(',', (string) $request->header('Accept-Language'))[0];
        $tag = strtolower(trim(explode(';', $first)[0]));
        $language = explode('-', $tag)[0];

        return $language !== '' ? $language : 'nl';
    }

    /**
     * $offer with its name in the language of the request.
     */
    private static function named(Offer $offer, Request $request): Offer
    {
        $name = $offer->names[self::language($request)] ?? '';
        if ($name === '' || $name === $offer->name) {
            return $offer;
        }

        return new Offer(
            $name, $offer->kind, $offer->buyers, $offer->delivery, $offer->product, $offer->category, $offer->names,
            $offer->trialDays, $offer->trialCard, $offer->people, $offer->grants, $offer->prices,
        );
    }

    private function findOffer(string $product): ?Offer
    {
        foreach ($this->offers as $offer) {
            if ($offer->product === $product) {
                return $offer;
            }
        }

        return null;
    }

    private function id(string $prefix): string
    {
        return sprintf('%s_%d', $prefix, ++$this->next);
    }

    private function now(): DateTimeImmutable
    {
        return ($this->now)()->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * @param list<string> $path
     */
    private function offersAnswer(Request $request, array $path, string $email): Response
    {
        return self::json(200, new Offers($this->channel, array_values(array_map(static fn (Offer $o): Offer => self::named($o, $request), $this->offers))));
    }

    /**
     * @param list<string> $path
     */
    private function offer(Request $request, array $path, string $email): Response
    {
        $offer = $this->findOffer($path[0] ?? '');

        return $offer === null ? self::problem(404, ErrorCode::NOT_FOUND, 'Not found.') : self::json(200, self::named($offer, $request));
    }

    /** The countries of the EU besides the Netherlands. */
    private const EU = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV',
        'MT', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    /**
     * What $in costs, or null when there is no such product.
     *
     * @return array{Offer, Quote}|null
     */
    private function price(OrderInput $in): ?array
    {
        $offer = $this->findOffer($in->product);
        if ($offer === null) {
            return null;
        }

        $term = match ($offer->kind) {
            Kind::ONCE => Term::ONCE,
            Kind::FREE => Term::YEAR,
            default => $in->term,
        };

        $price = $offer->priceFor($term);
        if ($price === null) {
            return [$offer, new Quote(
                $offer->product, $term, 0, 0, 21, $in->vatNumber !== '', 0, 0,
                problems: ['term' => 'Choose a term the product has.'],
            )];
        }

        $problems = [];
        $discountCode = '';
        $discount = '';
        $discountCents = 0;

        if ($in->discountCode !== '') {
            $code = strtoupper($in->discountCode);
            if (isset($this->discounts[$code])) {
                $discountCode = $code;
                $discount = sprintf('-%d %%', $this->discounts[$code]);
                $discountCents = intdiv($price->cents * $this->discounts[$code], 100);
            } else {
                $problems['discount_code'] = 'This code does not exist.';
            }
        }

        $country = strtoupper($in->country);
        [$vatMode, $vatPercent] = match (true) {
            $country === 'NL' || $country === '' || ($in->buyer === Buyer::PERSON && in_array($country, self::EU, true)) => [VatMode::DUTCH, 21],
            in_array($country, self::EU, true) && $in->vatNumber !== '' => [VatMode::REVERSE, 0],
            default => [VatMode::OUTSIDE, 0],
        };

        $net = $price->cents - $discountCents;
        $vatCents = intdiv($net * $vatPercent + 50, 100);

        return [$offer, new Quote(
            product: $offer->product,
            term: $term,
            cents: $price->cents,
            discountCents: $discountCents,
            vatPercent: $vatPercent,
            vatValid: $in->vatNumber !== '',
            vatCents: $vatCents,
            totalCents: $net + $vatCents,
            discountCode: $discountCode,
            discount: $discount,
            vatMode: $vatMode,
            problems: $problems,
        )];
    }

    /**
     * @param list<string> $path
     */
    private function quote(Request $request, array $path, string $email): Response
    {
        $in = self::orderInput($request);
        if ($in instanceof Response) {
            return $in;
        }

        $priced = $this->price($in);

        return $priced === null ? self::problem(404, ErrorCode::NOT_FOUND, 'Not found.') : self::json(200, $priced[1]);
    }

    /**
     * Per field what is wrong with $in.
     *
     * @return array<string, string>
     */
    private static function refuse(OrderInput $in, Quote $quote): array
    {
        $bad = $quote->problems;

        if (!str_contains($in->email, '@')) {
            $bad['email'] = 'An e-mail address such as name@company.com.';
        }

        if ($in->contactName === '') {
            $bad['contact_name'] = 'Who is the contact?';
        }

        if ($in->buyer !== Buyer::PERSON && $in->company === '') {
            $bad['company'] = "The company's name.";
        }

        if (!$in->acceptTerms) {
            $bad['accept_terms'] = 'Accept the terms.';
        }

        return $bad;
    }

    /**
     * @param list<string> $path
     */
    private function createOrder(Request $request, array $path, string $email): Response
    {
        $in = self::orderInput($request);
        if ($in instanceof Response) {
            return $in;
        }

        $priced = $this->price($in);
        if ($priced === null) {
            return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
        }

        [$offer, $quote] = $priced;

        $bad = self::refuse($in, $quote);
        if ($bad !== []) {
            return self::problem(422, ErrorCode::INVALID, 'Not everything is right; see per field.', $bad);
        }

        if (!$this->channel->selling) {
            return self::problem(409, ErrorCode::NOT_SELLING, 'This channel takes no payments yet.');
        }

        $id = $this->id('ord');
        $this->orders[$id] = ['input' => $in, 'offer' => $offer, 'state' => new OrderState(
            order: $id,
            product: $offer->product,
            name: self::named($offer, $request)->name,
            kind: $offer->kind,
            term: $quote->term,
            status: '',
            paid: false,
            toolbox: $offer->delivery === 'toolbox',
            createdAt: $this->now(),
        )];

        if ($offer->kind === Kind::FREE) {
            $this->complete($id);

            return self::json(201, new OrderStarted($id, Next::DONE, $this->channel->website . '/thanks?order=' . $id));
        }

        return self::json(201, new OrderStarted($id, Next::PAY, self::URL . '/pay/' . $id, 'test'));
    }

    /**
     * Turns the order into what it buys.
     */
    private function complete(string $orderId): void
    {
        ['input' => $in, 'offer' => $offer, 'state' => $state] = $this->orders[$orderId];
        $now = $this->now();
        $email = strtolower($in->email);

        if (!isset($this->customers[$email])) {
            $this->customers[$email] = [
                'info' => new Customer(
                    kind: $in->buyer === Buyer::PERSON ? Buyer::PERSON : Buyer::BUSINESS,
                    company: $in->company !== '' ? $in->company : $in->contactName,
                    contactName: $in->contactName,
                    email: $email,
                    country: $in->country,
                ),
                'subscriptions' => [],
                'purchases' => [],
                'invoices' => [],
            ];
        }

        $price = $offer->priceFor($state->term) ?? new Price($state->term, 0, 21, 0);

        if ($offer->kind === Kind::ONCE) {
            $purchase = new Purchase($this->id('pur'), $offer->product, $offer->name, $price->centsWithVat, PurchaseStatus::PAID, $now);
            $this->customers[$email]['purchases'][] = $purchase;
            $status = $purchase->status;
        } else {
            $free = $offer->kind === Kind::FREE;
            $subscription = new Subscription(
                id: $this->id('sub'),
                product: $offer->product,
                name: $offer->name,
                term: $state->term,
                cents: $price->cents,
                vatPercent: $price->vatPercent,
                status: $free ? Status::FREE : Status::ACTIVE,
                free: $free,
                cancelAtPeriodEnd: false,
                startedAt: $now,
                periodStart: $now,
                periodEnd: $now->modify($state->term === Term::YEAR ? '+1 year' : '+1 month'),
            );
            $this->customers[$email]['subscriptions'][] = $subscription;
            $status = $subscription->status;
        }

        $this->orders[$orderId]['state'] = new OrderState(
            $state->order, $state->product, $state->name, $state->kind, $state->term, $status, true, $state->toolbox, $state->createdAt,
        );

        if ($price->cents > 0) {
            $this->customers[$email]['invoices'][] = new Invoice(
                id: $this->id('inv'),
                number: sprintf('%d01%06d', (int) $now->format('Y'), $this->next),
                date: $now,
                cents: $price->centsWithVat,
                what: $offer->name,
                credit: false,
            );
        }
    }

    /**
     * @param list<string> $path
     */
    private function orderState(Request $request, array $path, string $email): Response
    {
        $order = $this->orders[$path[0] ?? ''] ?? null;

        return $order === null ? self::problem(404, ErrorCode::NOT_FOUND, 'Not found.') : self::json(200, $order['state']);
    }

    /**
     * @param list<string> $path
     */
    private function link(Request $request, array $path, string $email): Response
    {
        $data = self::body($request, ['email']);
        if ($data instanceof Response) {
            return $data;
        }

        $email = is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';
        if (!str_contains($email, '@')) {
            return self::problem(422, ErrorCode::INVALID, 'Not everything is right; see per field.', [
                'email' => 'An e-mail address such as name@company.com.',
            ]);
        }

        if (isset($this->customers[$email])) {
            $code = bin2hex(random_bytes(16));
            $this->codes[$code] = $email;
            $this->sent[$email] = $code;
        }

        return self::json(202, ['sent' => true]);
    }

    /**
     * @param list<string> $path
     */
    private function signIn(Request $request, array $path, string $email): Response
    {
        $data = self::body($request, ['code']);
        if ($data instanceof Response) {
            return $data;
        }

        $code = is_string($data['code'] ?? null) ? trim($data['code']) : '';
        if (!isset($this->codes[$code])) {
            return self::problem(401, ErrorCode::LINK, 'This link no longer works; ask for a new one.');
        }

        $session = new Session(bin2hex(random_bytes(16)), $this->now()->modify('+7 days'));
        $this->sessions[$session->session] = ['email' => $this->codes[$code], 'expires' => $session->expiresAt];
        unset($this->codes[$code]);

        return self::json(201, $session);
    }

    /**
     * @param list<string> $path
     */
    private function signOut(Request $request, array $path, string $email): Response
    {
        // As at Shop: a session holds no state there. The storefront forgets
        // it (Cookies::clear), and it stops by itself after a week.
        return new Response(204);
    }

    /**
     * @param list<string> $path
     */
    private function getMe(Request $request, array $path, string $email): Response
    {
        $customer = $this->customers[$email];

        return self::json(200, new Me($customer['info'], $customer['subscriptions'], $customer['purchases'], $customer['invoices'], true));
    }

    /**
     * The index of the customer's subscription in the path, or null.
     *
     * @param list<string> $path
     */
    private function subscription(string $email, array $path): ?int
    {
        foreach ($this->customers[$email]['subscriptions'] as $i => $subscription) {
            if ($subscription->id === ($path[0] ?? '')) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Keeps $subscription as the customer's subscription number $i.
     */
    private function keep(string $email, int $i, Subscription $subscription): Subscription
    {
        $list = $this->customers[$email]['subscriptions'];
        $list[$i] = $subscription;
        $this->customers[$email]['subscriptions'] = array_values($list);

        return $subscription;
    }

    /**
     * $s with other values for the fields given; $pending false keeps it.
     */
    private static function updated(
        Subscription $s,
        ?string $product = null,
        ?string $name = null,
        ?int $cents = null,
        ?string $status = null,
        ?bool $cancelAtPeriodEnd = null,
        PendingChange|false|null $pending = false,
    ): Subscription {
        return new Subscription(
            id: $s->id,
            product: $product ?? $s->product,
            name: $name ?? $s->name,
            term: $s->term,
            cents: $cents ?? $s->cents,
            vatPercent: $s->vatPercent,
            status: $status ?? $s->status,
            free: $s->free,
            cancelAtPeriodEnd: $cancelAtPeriodEnd ?? $s->cancelAtPeriodEnd,
            startedAt: $s->startedAt,
            periodStart: $s->periodStart,
            periodEnd: $s->periodEnd,
            discountCode: $s->discountCode,
            endedAt: $s->endedAt,
            pending: $pending === false ? $s->pending : $pending,
        );
    }

    /**
     * @param list<string> $path
     */
    private function cancel(Request $request, array $path, string $email): Response
    {
        return $this->cancelOrResume($path, $email, true);
    }

    /**
     * @param list<string> $path
     */
    private function resume(Request $request, array $path, string $email): Response
    {
        return $this->cancelOrResume($path, $email, false);
    }

    /**
     * @param list<string> $path
     */
    private function cancelOrResume(array $path, string $email, bool $cancel): Response
    {
        $i = $this->subscription($email, $path);
        if ($i === null) {
            return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
        }

        $subscription = $this->customers[$email]['subscriptions'][$i];
        if ($subscription->status === Status::ENDED) {
            return self::problem(409, ErrorCode::CANNOT_CHANGE, 'This subscription cannot be changed now.');
        }

        $subscription = self::updated($subscription, status: $cancel ? Status::CANCELING : Status::ACTIVE, cancelAtPeriodEnd: $cancel);

        return self::json(200, $this->keep($email, $i, $subscription));
    }

    /**
     * What changing $subscription to $product and $term does, or null when
     * it cannot.
     */
    private function plan(Subscription $subscription, string $product, string $term): ?ChangePlan
    {
        $offer = $this->findOffer($product);
        if ($offer === null || $offer->kind !== Kind::SUBSCRIPTION || ($product === $subscription->product && $term === $subscription->term)) {
            return null;
        }

        $price = $offer->priceFor($term);
        if ($price === null) {
            return null;
        }

        $now = $term === $subscription->term && $price->cents > $subscription->cents;
        $misfits = $now ? [] : ($this->doesNotFit[$product] ?? []);

        return new ChangePlan(
            product: $offer->product,
            name: $offer->name,
            term: $term,
            now: $now,
            cents: $price->cents,
            diffCents: $now ? $price->cents - $subscription->cents : 0,
            keepsDiscount: false,
            fits: $misfits === [],
            at: $now ? null : $subscription->periodEnd,
            misfits: $misfits,
        );
    }

    /**
     * @param list<string> $path
     */
    private function changeOptions(Request $request, array $path, string $email): Response
    {
        $i = $this->subscription($email, $path);
        if ($i === null) {
            return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
        }

        $subscription = $this->customers[$email]['subscriptions'][$i];

        $options = [];
        foreach ($this->offers as $offer) {
            if ($offer->kind === Kind::SUBSCRIPTION && $offer->product !== $subscription->product) {
                $options[] = self::named($offer, $request);
            }
        }

        $plan = null;
        $query = $request->query();
        if (($query['product'] ?? '') !== '') {
            $plan = $this->plan($subscription, $query['product'], $query['term'] ?? '');
            if ($plan === null) {
                return self::problem(422, ErrorCode::NO_CHANGE, 'That is not possible: choose another package or term.');
            }
        }

        return self::json(200, new ChangeOptions($subscription, $options, $plan));
    }

    /**
     * @param list<string> $path
     */
    private function change(Request $request, array $path, string $email): Response
    {
        $i = $this->subscription($email, $path);
        if ($i === null) {
            return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
        }

        $data = self::body($request, ['product', 'term']);
        if ($data instanceof Response) {
            return $data;
        }

        try {
            $in = ChangeInput::fromArray($data);
        } catch (UnexpectedResponseException $e) {
            return self::problem(400, ErrorCode::BAD_JSON, 'This is no JSON Shop understands: ' . $e->getMessage());
        }

        $plan = $this->plan($this->customers[$email]['subscriptions'][$i], $in->product, $in->term);

        if ($plan === null) {
            return self::problem(422, ErrorCode::NO_CHANGE, 'That is not possible: choose another package or term.');
        }

        if (!$plan->fits) {
            return self::problem(422, ErrorCode::DOES_NOT_FIT, 'Your team does not fit this package yet.', misfits: $plan->misfits);
        }

        $subscription = $this->customers[$email]['subscriptions'][$i];
        if ($plan->now) {
            $this->keep($email, $i, self::updated($subscription, product: $plan->product, name: $plan->name, cents: $plan->cents));
        } elseif ($plan->at !== null) {
            $pending = new PendingChange($plan->product, $plan->name, $plan->term, $plan->cents, $plan->at);
            $this->keep($email, $i, self::updated($subscription, pending: $pending));
        }

        return self::json(200, $plan);
    }

    /**
     * @param list<string> $path
     */
    private function changeCancel(Request $request, array $path, string $email): Response
    {
        $i = $this->subscription($email, $path);
        if ($i === null) {
            return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
        }

        return self::json(200, $this->keep($email, $i, self::updated($this->customers[$email]['subscriptions'][$i], pending: null)));
    }

    /**
     * @param list<string> $path
     */
    private function paymentMethod(Request $request, array $path, string $email): Response
    {
        return self::json(200, ['url' => self::URL . '/portal']);
    }

    /**
     * @param list<string> $path
     */
    private function invoicePdf(Request $request, array $path, string $email): Response
    {
        foreach ($this->customers[$email]['invoices'] as $invoice) {
            if ($invoice->id === ($path[0] ?? '')) {
                return new Response(200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => sprintf('attachment; filename="%s.pdf"', $invoice->number),
                ], "%PDF-1.4\n% invoice " . $invoice->number . "\n");
            }
        }

        return self::problem(404, ErrorCode::NOT_FOUND, 'Not found.');
    }
}
