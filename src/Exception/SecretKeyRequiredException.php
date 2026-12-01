<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Exception;

use LogicException;

/**
 * A call of the customer's part, made with the channel's public key: it
 * needs the secret key (shop_sk_…), on a server. The client does not send
 * such a call.
 */
final class SecretKeyRequiredException extends LogicException implements ShopException
{
    public function __construct()
    {
        parent::__construct("Shop: this needs the channel's secret key (shop_sk_…)");
    }
}
