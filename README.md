# toolbox-shop-php

The PHP client of the **storefront API of Shop**, the sales tool of the
Savage Software Toolbox. With it a storefront's server shows what a channel
sells, asks what an order costs a buyer, begins an order and sends the
customer to the payment page. It also gives the customer their own page:
sign in by mail, cancel or change a subscription, and download invoices.

```sh
composer require savage-software/toolbox-shop
```

It needs PHP 8.1 or newer with the `curl` and `json` extensions, and
nothing else. Clients for Go and JavaScript follow the same contract:
toolbox-shop-go and toolbox-shop-js.

## Keys

A team makes the keys of a channel in Shop (Channels › the channel › Keys
for the storefront API). Shop shows a key once.

| Key | Begins with | Where | May |
| --- | --- | --- | --- |
| secret | `shop_sk_` | on a server, never in a browser | everything |
| public | `shop_pk_` | in a browser, only from the channel's own sites | the offers, a quote, beginning an order, its state, a sign-in link |

This client runs on a server, so give it the **secret key**, from the
environment, never from code. Shop refuses a secret key that comes from a
browser; revoke such a key at once.

## Selling

```php
use SavageSoftware\ToolboxShop\Client;
use SavageSoftware\ToolboxShop\ErrorCode;
use SavageSoftware\ToolboxShop\Exception\ApiException;
use SavageSoftware\ToolboxShop\OrderInput;
use SavageSoftware\ToolboxShop\Term;

$shop = new Client(getenv('SHOP_SECRET_KEY'));

// What the channel sells, with names in the visitor's language when the team has it
// (any language chosen at Account, such as da); Shop's messages in nl, en or it.
$offers = $shop->offers('it');
foreach ($offers->offers as $offer) {
    $year = $offer->priceFor(Term::YEAR);
    if ($year !== null) {
        echo $offer->name, ' ', $year->cents, ' ', $year->centsWithVat, "\n"; // euro cents
    }
}

$order = new OrderInput(
    product: 'toolbox-small',
    term: Term::YEAR,
    company: 'Bakkerij Mol',
    registration: '12345678',
    vatNumber: 'NL004433008B71',
    street: 'Dorpsstraat 1',
    postcode: '1234 AB',
    city: 'Utrecht',
    country: 'NL',
    contactName: 'Lars Mol',
    email: 'lars@bakkerij.example',
    acceptTerms: true,
);

// What it costs this buyer: a discount code, and VAT after checking the
// VAT number at VIES. $quote->problems lists what would make the order fail.
$quote = $shop->quote($order);

// Begin the order, and send the customer to the payment page. Shop never
// takes card details at the storefront.
try {
    $started = $shop->createOrder($order, 'it');
    header('Location: ' . $started->url, true, 303);
} catch (ApiException $e) {
    if ($e->is(ErrorCode::INVALID)) {
        // $e->fields says per field what is wrong, in the language asked.
    }
}

// The thank-you page: has the payment come in?
$state = $shop->order($_GET['order']);
if ($state->paid) { … }
```

Every call takes the language as its last argument. Without it, the call
uses the client's own language (`new Client($key, language: 'it')`, or
`$shop->withLanguage('it')` for a copy), and without that Shop's: `nl`.

## The customer's page

A customer signs in without a password. Shop mails a link to the channel's
customer page with `?code=…`, and the storefront turns that code into a
session. Keep the session on the server, or in a cookie that scripts cannot
read. `Cookies` does that: HttpOnly, Secure and SameSite=Lax.

```php
use SavageSoftware\ToolboxShop\ChangeInput;
use SavageSoftware\ToolboxShop\Cookies;

$cookies = new Cookies(); // the cookie shop_customer on the whole site

// The form: mail a link. The answer is the same for every address, so
// nobody learns who is a customer.
$shop->requestSignInLink($email);

// The link lands on the customer page with ?code=…
$cookies->set($shop->signIn($_GET['code']));

// Later requests.
try {
    $me = $shop->me($cookies->get());
} catch (ApiException $e) {
    if ($e->is(ErrorCode::SESSION)) {
        // not (or no longer) signed in: show the form again
    }
}

$session = $cookies->get();
$shop->cancelSubscription($session, $me->subscriptions[0]->id);
$shop->changeSubscription($session, $id, new ChangeInput('toolbox-business', Term::YEAR));
$pdf = $shop->invoicePdf($session, $me->invoices[0]->id); // $pdf->content, $pdf->filename
$address = $shop->paymentMethodUrl($session); // the provider's page

$shop->signOut($session);
$cookies->clear();
```

Shop keeps nothing of a session: signing out is the storefront forgetting
it, and a session stops by itself after a week.

`Cookies::set()` and `clear()` send the header with PHP's `header()`. With
a framework, put the header on its response instead:
`$response->headers->set('Set-Cookie', $cookies->header($session), false)`
in Symfony, `$response->withAddedHeader('Set-Cookie', $cookies->header($session))`
with PSR-7, and read the session with `$cookies->get($request->cookies->all())`.
For a storefront on `http://localhost`, `new Cookies(insecure: true)`.

A smaller package waits until the customer's team fits in it. If it does
not fit, the change gives `ErrorCode::DOES_NOT_FIT`, and
`ApiException::$misfits` says what is too much.

## Errors

Everything the client throws is a `ShopException`:

- `ApiException`: the API refused the request. It has the HTTP `$status`,
  an `$errorCode` to act on (`ErrorCode::INVALID`, `ErrorCode::NOT_FOUND`,
  `ErrorCode::SESSION`, `ErrorCode::TOO_MANY` with `$retryAfter` in
  seconds, …), `$fields` and `$misfits`. `getMessage()` is a sentence for
  the person, in the language asked; `$e->is($code)` checks the code.
- `TransportException`: no answer (the network, a time-out).
- `UnexpectedResponseException`: an answer that is not what the contract
  says.
- `SecretKeyRequiredException`: a call of the customer's part with a public
  key; the client does not send it.
- `InvalidKeyException`: the key is no key of a channel.

## Your own HTTP client

The client sends its requests through a `Transport`: `CurlTransport` by
default (certificates checked, no redirects followed, 30 seconds). Give it
another one to change the time-out, or to send with your own HTTP client:

```php
use SavageSoftware\ToolboxShop\Http\CurlTransport;

$shop = new Client($key, transport: new CurlTransport(timeout: 10));
```

A `Transport` has one method, `send(Request): Response`, which gives every
answer as it came, also one with a status of 400 or more.

## Testing a storefront

`Testing\FakeShop` is a Shop in memory, given to the client as its
transport. It sells the Toolbox and a licence, and pays an order when the
test says so:

```php
use SavageSoftware\ToolboxShop\Testing\FakeShop;

$fake = new FakeShop();
$shop = $fake->client(); // or new Client(FakeShop::SECRET_KEY, FakeShop::BASE_URL, $fake)

$started = $shop->createOrder($order);
$fake->pay($started->order);

$shop->requestSignInLink($order->email);
$session = $shop->signIn($fake->code($order->email));
```

Change its public properties (`$channel`, `$offers`, `$discounts`,
`$doesNotFit`, `$now`) to test other cases.

## The contract

`openapi.json` is the contract of the API (OpenAPI 3.1). It is the same
file as Shop's own, and this client's tests check that:

- every class follows it, field for field, required or not;
- every operation has a method, which takes a language;
- every request the client sends, and every answer it gets, from
  `FakeShop` and from a real Shop, holds to it.

Changes that would break a storefront come in `/api/v2`. Until the client
reaches v1.0.0, its own API may still change in a minor version.

## Development

```sh
composer install
composer check      # composer validate, PHPStan at its highest level, the tests
composer test:shop  # against a real Shop: shop-dev on http://127.0.0.1:7901 (SHOP_DEV_URL)
```

## Licence

MIT, see [LICENSE](LICENSE).
