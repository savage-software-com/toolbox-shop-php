<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * How a product is sold.
 */
final class Kind
{
    public const SUBSCRIPTION = 'subscription';
    public const ONCE = 'once';
    public const FREE = 'free';

    private function __construct()
    {
    }
}
