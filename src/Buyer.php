<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * Who buys: a business (the default) or a private person.
 */
final class Buyer
{
    public const BUSINESS = 'business';
    public const PERSON = 'person';

    private function __construct()
    {
    }
}
