<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * What comes after an order is begun (OrderStarted::$next).
 */
final class Next
{
    /** Send the customer to the provider's payment page. */
    public const PAY = 'pay';
    /** Nothing to pay (Gratis): on to the thank-you page. */
    public const DONE = 'done';

    private function __construct()
    {
    }
}
