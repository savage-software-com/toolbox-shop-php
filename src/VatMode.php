<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * The VAT of a quote: Dutch VAT, reverse-charged within the EU, or none
 * outside it.
 */
final class VatMode
{
    public const DUTCH = 'nl';
    public const REVERSE = 'reverse';
    public const OUTSIDE = 'outside';

    private function __construct()
    {
    }
}
