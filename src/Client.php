<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use SavageSoftware\ToolboxShop\Exception\ApiException;
use SavageSoftware\ToolboxShop\Exception\InvalidKeyException;
use SavageSoftware\ToolboxShop\Exception\SecretKeyRequiredException;
use SavageSoftware\ToolboxShop\Exception\ShopException;
use SavageSoftware\ToolboxShop\Exception\TransportException;
use SavageSoftware\ToolboxShop\Exception\UnexpectedResponseException;
use SavageSoftware\ToolboxShop\Http\CurlTransport;
use SavageSoftware\ToolboxShop\Http\Request;
use SavageSoftware\ToolboxShop\Http\Response;
use SavageSoftware\ToolboxShop\Http\Transport;

/**
 * The client of the storefront API of Shop, with a key of a channel.
 *
 * Every call takes the language of names and messages as its last argument,
 * such as da; without it the client's own language. The products' names
 * come in it when the team has it (chosen at Account), otherwise in the
 * team's main language; Shop's own messages in nl, en or it, otherwise nl. Every call throws an ApiException when the API refuses it,
 * and a TransportException when there is no answer; both are a
 * ShopException.
 */
final class Client
{
    /** Where the storefront API of Shop lives. */
    public const DEFAULT_BASE_URL = 'https://shop.savage-software.com/api/v1';

    /** The version of this client, sent in its User-Agent. */
    public const VERSION = '0.1.0';

    /** The header that carries a signed-in customer's session. */
    private const CUSTOMER_HEADER = 'Shop-Customer';

    private readonly string $key;
    private readonly string $baseUrl;
    private readonly Transport $transport;
    private readonly ?string $storefront;
    private readonly string $userAgent;

    /**
     * @param string         $key       a key of the channel: shop_sk_… on a server (needed for the
     *                                  customer's part), shop_pk_… only for what a browser may do
     * @param string         $baseUrl   another Shop, such as a local one: http://127.0.0.1:7901/api/v1
     * @param Transport|null $transport how requests are sent; CurlTransport when null
     * @param string|null    $language  the language when a call does not ask for one, such as da
     * @param string|null    $userAgent the storefront's name, put before the client's in the User-Agent
     *
     * @throws InvalidKeyException when $key is no key of a channel
     */
    public function __construct(
        string $key,
        string $baseUrl = self::DEFAULT_BASE_URL,
        ?Transport $transport = null,
        private readonly ?string $language = null,
        ?string $userAgent = null,
    ) {
        $key = trim($key);
        if (preg_match('/^shop_[sp]k_[\x21-\x7E]+$/', $key) !== 1) {
            throw new InvalidKeyException('Shop: a key of a channel begins with shop_sk_ or shop_pk_');
        }

        $this->key = $key;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport ?? new CurlTransport();

        $userAgent = $userAgent === null ? '' : trim($userAgent);
        $this->storefront = $userAgent === '' ? null : $userAgent;
        $this->userAgent = ltrim($userAgent . ' toolbox-shop-php/' . self::VERSION);
    }

    /**
     * A copy of the client whose calls are in $language when they do not ask
     * for another, such as the visitor's (any language of the team, such as da).
     */
    public function withLanguage(string $language): self
    {
        return new self($this->key, $this->baseUrl, $this->transport, $language, $this->storefront);
    }

    /**
     * Whether the client has the channel's secret key.
     */
    public function isSecret(): bool
    {
        return str_starts_with($this->key, 'shop_sk_');
    }

    /**
     * The channel of the key and what it sells.
     *
     * @throws ShopException
     */
    public function offers(?string $language = null): Offers
    {
        return Offers::fromArray($this->json('GET', '/offers', $language));
    }

    /**
     * One product the channel sells, by its code; also one of a category on
     * offer.
     *
     * @throws ShopException ErrorCode::NOT_FOUND for no such product
     */
    public function offer(string $product, ?string $language = null): Offer
    {
        return Offer::fromArray($this->json('GET', '/offers/' . rawurlencode($product), $language));
    }

    /**
     * What $order would cost this buyer now: the discount of a code, and the
     * VAT after VIES. Quote::$problems says what would make the order fail.
     *
     * @throws ShopException
     */
    public function quote(OrderInput $order, ?string $language = null): Quote
    {
        return Quote::fromArray($this->json('POST', '/quotes', $language, $order));
    }

    /**
     * Begins an order. Send the customer to OrderStarted::$url: the
     * provider's payment page, or for Gratis (Next::DONE) the thank-you
     * page. What is wrong comes as an ApiException with ErrorCode::INVALID
     * and $fields.
     *
     * @throws ShopException
     */
    public function createOrder(OrderInput $order, ?string $language = null): OrderStarted
    {
        return OrderStarted::fromArray($this->json('POST', '/orders', $language, $order));
    }

    /**
     * How an order stands, for the thank-you page: OrderState::$paid once
     * the payment came in.
     *
     * @throws ShopException
     */
    public function order(string $id, ?string $language = null): OrderState
    {
        return OrderState::fromArray($this->json('GET', '/orders/' . rawurlencode($id), $language));
    }

    /**
     * Mails a link to the channel's customer page, with ?code=, when the
     * channel has a customer with $email. It answers the same either way,
     * so nobody learns who is a customer.
     *
     * @throws ShopException
     */
    public function requestSignInLink(string $email, ?string $language = null): void
    {
        $this->call('POST', '/customers/link', $language, ['email' => $email]);
    }

    /**
     * Opens a session with the code of a sign-in link. The code works half
     * an hour, the session a week.
     *
     * @throws ShopException ErrorCode::LINK when the code no longer works
     */
    public function signIn(string $code, ?string $language = null): Session
    {
        $this->needSecret();

        return Session::fromArray($this->json('POST', '/customers/sessions', $language, ['code' => $code]));
    }

    /**
     * Ends a session; forget it too (Cookies::clear).
     *
     * @throws ShopException
     */
    public function signOut(string $session, ?string $language = null): void
    {
        $this->needSecret();
        $this->call('DELETE', '/customers/sessions/current', $language, session: $session);
    }

    /**
     * The signed-in customer, with their subscriptions, purchases and
     * invoices. An ApiException with ErrorCode::SESSION means: sign in
     * again.
     *
     * @throws ShopException
     */
    public function me(string $session, ?string $language = null): Me
    {
        $this->needSecret();

        return Me::fromArray($this->json('GET', '/me', $language, session: $session));
    }

    /**
     * Has the subscription stop at the end of the period paid for; the
     * customer gets a mail.
     *
     * @throws ShopException
     */
    public function cancelSubscription(string $session, string $id, ?string $language = null): Subscription
    {
        return $this->subscriptionCall($session, $id, '/cancel', $language);
    }

    /**
     * Undoes a cancellation before the end of the period.
     *
     * @throws ShopException
     */
    public function resumeSubscription(string $session, string $id, ?string $language = null): Subscription
    {
        return $this->subscriptionCall($session, $id, '/resume', $language);
    }

    /**
     * The products the subscription can change to; with $preview, also what
     * that change would do (ChangeOptions::$plan).
     *
     * @throws ShopException
     */
    public function changeOptions(string $session, string $id, ?ChangeInput $preview = null, ?string $language = null): ChangeOptions
    {
        $this->needSecret();

        $query = $preview === null ? [] : ['product' => $preview->product, 'term' => $preview->term];

        return ChangeOptions::fromArray($this->json('GET', self::subscriptionPath($id, '/change'), $language, session: $session, query: $query));
    }

    /**
     * Changes the subscription to another product or term: bigger with the
     * same term at once (the difference paid now), smaller or another term
     * at the end of the period. When the team does not fit the smaller
     * package, nothing changes: an ApiException with ErrorCode::DOES_NOT_FIT
     * and $misfits.
     *
     * @throws ShopException
     */
    public function changeSubscription(string $session, string $id, ChangeInput $change, ?string $language = null): ChangePlan
    {
        $this->needSecret();

        return ChangePlan::fromArray($this->json('POST', self::subscriptionPath($id, '/change'), $language, $change, $session));
    }

    /**
     * Lets go of a change planned for the end of the period.
     *
     * @throws ShopException
     */
    public function cancelChange(string $session, string $id, ?string $language = null): Subscription
    {
        return $this->subscriptionCall($session, $id, '/change/cancel', $language);
    }

    /**
     * The provider's page where the customer changes how they pay; it sends
     * them back to the channel's customer page.
     *
     * @throws ShopException
     */
    public function paymentMethodUrl(string $session, ?string $language = null): string
    {
        $this->needSecret();

        $answer = $this->json('POST', '/me/payment-method', $language, session: $session);
        if (!is_string($answer['url'] ?? null) || $answer['url'] === '') {
            throw new UnexpectedResponseException('Shop: PaymentMethodPage.url is missing');
        }

        return $answer['url'];
    }

    /**
     * One of the customer's invoices or credit notes (Invoice::$id) as PDF,
     * with its file name.
     *
     * @throws ShopException
     */
    public function invoicePdf(string $session, string $id, ?string $language = null): InvoicePdf
    {
        $this->needSecret();

        $response = $this->call('GET', '/me/invoices/' . rawurlencode($id) . '/pdf', $language, session: $session, accept: 'application/pdf');

        return new InvoicePdf($response->body, self::filename($response->header('Content-Disposition'), $id . '.pdf'));
    }

    /**
     * @throws ShopException
     */
    private function subscriptionCall(string $session, string $id, string $action, ?string $language): Subscription
    {
        $this->needSecret();

        return Subscription::fromArray($this->json('POST', self::subscriptionPath($id, $action), $language, session: $session));
    }

    private static function subscriptionPath(string $id, string $action): string
    {
        return '/me/subscriptions/' . rawurlencode($id) . $action;
    }

    /**
     * Refuses a call of the customer's part with a public key.
     */
    private function needSecret(): void
    {
        if (!$this->isSecret()) {
            throw new SecretKeyRequiredException();
        }
    }

    /**
     * A call whose answer is a JSON object.
     *
     * @param array<string, string>|\JsonSerializable|null $body
     * @param array<string, string>                         $query
     *
     * @return array<array-key, mixed>
     *
     * @throws ShopException
     */
    private function json(string $method, string $path, ?string $language, array|\JsonSerializable|null $body = null, ?string $session = null, array $query = []): array
    {
        $response = $this->call($method, $path, $language, $body, $session, $query);

        try {
            $answer = json_decode($response->body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnexpectedResponseException(sprintf('Shop: %s %s: the answer is no JSON of the API: %s', $method, $path, $e->getMessage()), 0, $e);
        }

        if (!is_array($answer) || ($answer !== [] && array_is_list($answer))) {
            throw new UnexpectedResponseException(sprintf('Shop: %s %s: the answer is no object of the API', $method, $path));
        }

        return $answer;
    }

    /**
     * Sends one request, and gives its answer when the API took it.
     *
     * @param array<string, string>|\JsonSerializable|null $body
     * @param array<string, string>                         $query
     *
     * @throws ApiException       when the answer has a status of 400 or more
     * @throws TransportException when there is no answer
     */
    private function call(
        string $method,
        string $path,
        ?string $language,
        array|\JsonSerializable|null $body = null,
        ?string $session = null,
        array $query = [],
        string $accept = 'application/json',
    ): Response {
        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $headers = [
            'Authorization' => 'Bearer ' . $this->key,
            'Accept' => $accept === 'application/json' ? $accept : $accept . ', application/json',
            'User-Agent' => $this->userAgent,
        ];

        $payload = null;
        if ($body !== null) {
            try {
                $payload = Internal\Json::encode($body);
            } catch (\JsonException $e) {
                throw new \InvalidArgumentException(sprintf('Shop: %s %s: %s', $method, $path, $e->getMessage()), 0, $e);
            }

            $headers['Content-Type'] = 'application/json';
        }

        $language ??= $this->language;
        if ($language !== null && preg_match('/^[A-Za-z]{1,8}(-[A-Za-z0-9]{1,8})*$/', $language) === 1) {
            $headers['Accept-Language'] = $language;
        }

        // A session that HTTP cannot carry is no session: Shop answers that
        // the customer is not signed in.
        if ($session !== null && preg_match('/^[\x21-\x7E]+$/', $session) === 1) {
            $headers[self::CUSTOMER_HEADER] = $session;
        }

        $response = $this->transport->send(new Request($method, $url, $headers, $payload));
        if ($response->status >= 400) {
            throw ApiException::fromResponse($response);
        }

        return $response;
    }

    /**
     * The file name of a Content-Disposition header, without anything that
     * could make it a path or break a header; $default when there is none.
     */
    private static function filename(string $disposition, string $default): string
    {
        $name = '';
        if (preg_match("/filename\\*\\s*=\\s*(?:UTF-8|utf-8)''([^;\\s]+)/", $disposition, $m) === 1) {
            $name = rawurldecode($m[1]);
        } elseif (preg_match('/filename\s*=\s*"((?:[^"\\\\]|\\\\.)*)"/', $disposition, $m) === 1) {
            $name = stripslashes($m[1]);
        } elseif (preg_match('/filename\s*=\s*([^;\s]+)/', $disposition, $m) === 1) {
            $name = $m[1];
        }

        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\/\\\\]/', '', $name));

        return $name === '' || $name === '.' || $name === '..' ? $default : $name;
    }
}
