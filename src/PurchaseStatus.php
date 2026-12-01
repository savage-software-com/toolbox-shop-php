<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * The statuses of a purchase paid once.
 */
final class PurchaseStatus
{
    public const PAID = 'paid';
    public const DELIVERED = 'delivered';

    private function __construct()
    {
    }
}
