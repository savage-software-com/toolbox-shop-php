<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Exception;

use InvalidArgumentException;

/**
 * The key given to the client is no key of a channel: one begins with
 * shop_sk_ (secret) or shop_pk_ (public).
 */
final class InvalidKeyException extends InvalidArgumentException implements ShopException
{
}
