<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Tests;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SavageSoftware\ToolboxShop\Cookies;
use SavageSoftware\ToolboxShop\Http\CurlTransport;
use SavageSoftware\ToolboxShop\Http\Request;
use SavageSoftware\ToolboxShop\Session;
use SavageSoftware\ToolboxShop\Tests\Support\BuiltInServer;

/**
 * The session's cookie: HttpOnly, Secure, SameSite=Lax, until the session
 * ends; and gone again.
 */
final class CookiesTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private static function attributes(string $header): array
    {
        $attributes = [];
        foreach (explode('; ', $header) as $i => $part) {
            [$name, $value] = array_pad(explode('=', $part, 2), 2, '');
            $attributes[$i === 0 ? 'cookie:' . $name : strtolower($name)] = $value;
        }

        return $attributes;
    }

    public function testTheCookieOfASession(): void
    {
        $now = 1_800_000_000;
        $session = new Session('abc', (new DateTimeImmutable())->setTimestamp($now + 3600));

        $header = (new Cookies())->header($session, $now);
        $attributes = self::attributes($header);

        self::assertSame('abc', $attributes['cookie:shop_customer']);
        self::assertSame('/', $attributes['path']);
        self::assertSame('3600', $attributes['max-age']);
        self::assertSame(gmdate('D, d M Y H:i:s \G\M\T', $now + 3600), $attributes['expires']);
        self::assertArrayHasKey('secure', $attributes);
        self::assertArrayHasKey('httponly', $attributes);
        self::assertSame('Lax', $attributes['samesite']);
        self::assertArrayNotHasKey('domain', $attributes);

        // Without a time of its own, now.
        $live = self::attributes((new Cookies())->header(new Session('abc', new DateTimeImmutable('+1 hour'))));
        self::assertGreaterThan(3500, (int) $live['max-age']);

        // A session that ended keeps the cookie a second, not forever.
        $ended = self::attributes((new Cookies())->header(new Session('abc', new DateTimeImmutable('-1 hour'))));
        self::assertSame('1', $ended['max-age']);
    }

    public function testAnotherNamePathAndDomain(): void
    {
        $cookies = new Cookies(name: 'account', path: '/account', domain: 'shop.example', insecure: true);
        $attributes = self::attributes($cookies->header(new Session('a b+c', new DateTimeImmutable('+1 day'))));

        self::assertSame('a%20b%2Bc', $attributes['cookie:account']);
        self::assertSame('/account', $attributes['path']);
        self::assertSame('shop.example', $attributes['domain']);
        self::assertArrayNotHasKey('secure', $attributes, 'insecure, for http://localhost');
        self::assertArrayHasKey('httponly', $attributes);
        self::assertSame('Lax', $attributes['samesite']);

        // PHP decodes a cookie's value: what comes back is the session.
        self::assertSame('a b+c', $cookies->get(['account' => urldecode('a%20b%2Bc')]));
    }

    public function testClearing(): void
    {
        $attributes = self::attributes((new Cookies())->clearHeader());

        self::assertSame('', $attributes['cookie:shop_customer']);
        self::assertSame('0', $attributes['max-age']);
        self::assertSame('Thu, 01 Jan 1970 00:00:00 GMT', $attributes['expires']);
        self::assertArrayHasKey('secure', $attributes);
        self::assertArrayHasKey('httponly', $attributes);
        self::assertSame('Lax', $attributes['samesite']);
    }

    public function testReadingTheSession(): void
    {
        $cookies = new Cookies();

        self::assertSame('abc', $cookies->get(['shop_customer' => 'abc']));
        self::assertSame('', $cookies->get(['other' => 'abc']));
        self::assertSame('', $cookies->get(['shop_customer' => ['abc']]));

        $saved = $_COOKIE;
        $_COOKIE = ['shop_customer' => 'from-php'];

        try {
            self::assertSame('from-php', $cookies->get());
        } finally {
            $_COOKIE = $saved;
        }
    }

    public function testWhatIsNoCookie(): void
    {
        foreach ([['name' => 'a b'], ['name' => 'a;b'], ['name' => ''], ['path' => '/a;b'], ['domain' => "x\r\n"]] as $wrong) {
            try {
                new Cookies(...$wrong);
                self::fail((string) json_encode($wrong));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * set() and clear() send the header in a real web SAPI (PHP's built-in
     * server); after the page began, set() is an exception, not a warning
     * that is easily missed.
     */
    public function testSettingAndClearingThroughPhp(): void
    {
        $base = BuiltInServer::start();
        $transport = new CurlTransport();

        $set = self::attributes($transport->send(new Request('GET', $base . '/cookie'))->header('Set-Cookie'));
        self::assertSame('abc', $set['cookie:shop_customer']);
        self::assertGreaterThan(3500, (int) $set['max-age']);
        self::assertArrayHasKey('secure', $set);
        self::assertArrayHasKey('httponly', $set);
        self::assertSame('Lax', $set['samesite']);

        $cleared = self::attributes($transport->send(new Request('GET', $base . '/cookie/clear'))->header('Set-Cookie'));
        self::assertSame('', $cleared['cookie:shop_customer']);
        self::assertSame('0', $cleared['max-age']);

        $late = $transport->send(new Request('GET', $base . '/cookie/late'));
        self::assertSame('', $late->header('Set-Cookie'));
        self::assertStringContainsString('LogicException: Shop: the cookie shop_customer cannot be set: the headers were sent', $late->body);
    }

    public static function tearDownAfterClass(): void
    {
        BuiltInServer::stop();
    }
}
