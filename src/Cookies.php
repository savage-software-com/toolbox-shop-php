<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use InvalidArgumentException;
use LogicException;

/**
 * Keeps a customer's session in a cookie the browser's scripts cannot read
 * (HttpOnly), sent only over HTTPS unless $insecure, and only with requests
 * from this site and links to it (SameSite=Lax). By default the cookie is
 * shop_customer on the whole site.
 *
 * set() and clear() send the header with PHP's header(); header() and
 * clearHeader() give the value of the Set-Cookie header, for a framework's
 * response object.
 */
final class Cookies
{
    /**
     * @param string $name     the cookie's name
     * @param string $path     where the cookie goes
     * @param string $domain   the cookie's domain; the site's host when ''
     * @param bool   $insecure let the cookie go over plain HTTP, for a storefront on http://localhost only
     */
    public function __construct(
        public readonly string $name = 'shop_customer',
        public readonly string $path = '/',
        public readonly string $domain = '',
        public readonly bool $insecure = false,
    ) {
        if (preg_match('/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]+$/', $name) !== 1) {
            throw new InvalidArgumentException('Shop: a cookie name is letters, digits and !#$%&\'*+-.^_`|~');
        }

        if (preg_match('/[\x00-\x1F\x7F;,\s]/', $path . $domain) === 1) {
            throw new InvalidArgumentException("Shop: a cookie's path or domain has no spaces, commas or semicolons");
        }
    }

    /**
     * Sends the cookie with $session, until the session ends.
     *
     * @throws LogicException when the headers were sent already
     */
    public function set(Session $session): void
    {
        $this->send($this->header($session));
    }

    /**
     * Forgets the session in the browser.
     *
     * @throws LogicException when the headers were sent already
     */
    public function clear(): void
    {
        $this->send($this->clearHeader());
    }

    /**
     * The session in the request's cookie, or ''. $cookies are the cookies
     * of the request, such as $request->cookies->all() in Symfony; $_COOKIE
     * when null.
     *
     * @param array<array-key, mixed>|null $cookies
     */
    public function get(?array $cookies = null): string
    {
        $value = ($cookies ?? $_COOKIE)[$this->name] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * The value of the Set-Cookie header that keeps $session until it ends.
     */
    public function header(Session $session, ?int $now = null): string
    {
        $expires = $session->expiresAt->getTimestamp();
        $maxAge = max($expires - ($now ?? time()), 1);

        return $this->cookie(rawurlencode($session->session), $expires, $maxAge);
    }

    /**
     * The value of the Set-Cookie header that forgets the session.
     */
    public function clearHeader(): string
    {
        return $this->cookie('', 0, 0);
    }

    private function cookie(string $value, int $expires, int $maxAge): string
    {
        $parts = [
            $this->name . '=' . $value,
            'Expires=' . gmdate('D, d M Y H:i:s \G\M\T', $expires),
            'Max-Age=' . $maxAge,
            'Path=' . $this->path,
        ];

        if ($this->domain !== '') {
            $parts[] = 'Domain=' . $this->domain;
        }

        if (!$this->insecure) {
            $parts[] = 'Secure';
        }

        $parts[] = 'HttpOnly';
        $parts[] = 'SameSite=Lax';

        return implode('; ', $parts);
    }

    private function send(string $cookie): void
    {
        if (headers_sent($file, $line)) {
            throw new LogicException(sprintf('Shop: the cookie %s cannot be set: the headers were sent at %s:%d', $this->name, $file, $line));
        }

        header('Set-Cookie: ' . $cookie, false);
    }
}
