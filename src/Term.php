<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * How a product is paid: by the month, by the year, or once.
 */
final class Term
{
    public const MONTH = 'month';
    public const YEAR = 'year';
    public const ONCE = 'once';

    private function __construct()
    {
    }
}
