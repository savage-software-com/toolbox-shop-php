<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * The statuses of a subscription.
 */
final class Status
{
    public const PENDING = 'pending';
    public const TRIAL = 'trial';
    public const FREE = 'free';
    public const ACTIVE = 'active';
    public const PAST_DUE = 'past_due';
    public const CANCELING = 'canceling';
    public const ENDED = 'ended';

    private function __construct()
    {
    }
}
