<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * The codes of the API's errors (ApiException::$errorCode).
 */
final class ErrorCode
{
    /** No key, or one that is wrong or revoked. */
    public const BAD_KEY = 'bad_key';
    /** A public key used from a site not on the channel's list. */
    public const ORIGIN = 'origin';
    /** A secret key sent from a browser. Revoke it. */
    public const SECRET_IN_BROWSER = 'secret_in_browser';
    /** This needs the channel's secret key. */
    public const SECRET_KEY = 'secret_key';
    /** Shop did not understand the request. */
    public const BAD_JSON = 'bad_json';
    /** ApiException::$fields says per field what is wrong. */
    public const INVALID = 'invalid';
    /** No such product, order, subscription or invoice. */
    public const NOT_FOUND = 'not_found';
    /** The channel takes no payments yet. */
    public const NOT_SELLING = 'not_selling';
    /** Too many requests; see ApiException::$retryAfter. */
    public const TOO_MANY = 'too_many';
    /** Shop could not do it now; the message holds a request ID. */
    public const FAILED = 'failed';
    /** The customer is not, or no longer, signed in. */
    public const SESSION = 'session';
    /** The code of a sign-in link no longer works. */
    public const LINK = 'link';
    /** Signing in is not possible now. */
    public const CLOSED = 'closed';
    /** The subscription cannot be changed now. */
    public const CANNOT_CHANGE = 'cannot_change';
    /** That change is not possible. */
    public const NO_CHANGE = 'no_change';
    /** The team uses more than the package allows; see ApiException::$misfits. */
    public const DOES_NOT_FIT = 'does_not_fit';

    private function __construct()
    {
    }
}
