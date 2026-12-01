<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Exception;

use RuntimeException;

/**
 * No answer from Shop: the network, a time-out, or an answer too big to
 * take. The message never holds the key or a customer's session.
 */
final class TransportException extends RuntimeException implements ShopException
{
}
