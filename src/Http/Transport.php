<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Http;

use SavageSoftware\ToolboxShop\Exception\TransportException;

/**
 * How the client sends a request and gets its answer: CurlTransport, or
 * FakeShop in a test, or an adapter of your own HTTP client.
 *
 * A transport gives every answer as it came, also one with a status of 400
 * or more, and does not follow redirects.
 */
interface Transport
{
    /**
     * @throws TransportException when there is no answer
     */
    public function send(Request $request): Response;
}
