<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop\Exception;

use RuntimeException;
use SavageSoftware\ToolboxShop\Http\Response;

/**
 * A request the API refused or could not do: an answer with a status of 400
 * or more.
 *
 * getMessage() is a sentence for the person, in the language asked; show it
 * as it is. getCode() is the HTTP status, as $status.
 */
final class ApiException extends RuntimeException implements ShopException
{
    /**
     * @param string                $errorCode  what to act on, one of the ErrorCode constants;
     *                                          '' when the answer was no error of the API
     * @param array<string, string> $fields     per field what is wrong, for ErrorCode::INVALID
     * @param list<string>          $misfits    what is too much, for ErrorCode::DOES_NOT_FIT
     * @param int|null              $retryAfter seconds to wait (Retry-After), for ErrorCode::TOO_MANY
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
        public readonly array $misfits = [],
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }

    /**
     * Whether this is an error of the API with $errorCode (an ErrorCode
     * constant).
     */
    public function is(string $errorCode): bool
    {
        return $this->errorCode === $errorCode;
    }

    /**
     * The error of an answer with a status of 400 or more. An answer that is
     * no error of the API (a proxy's page, say) keeps its text as the
     * message, with no error code.
     */
    public static function fromResponse(Response $response): self
    {
        $retry = trim($response->header('Retry-After'));
        $retryAfter = $retry !== '' && ctype_digit($retry) ? (int) $retry : null;

        $problem = null;
        if ($response->mediaType() === 'application/json') {
            try {
                $problem = json_decode($response->body, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $problem = null;
            }
        }

        if (!is_array($problem) || !is_string($problem['error'] ?? null) || $problem['error'] === '') {
            $text = trim($response->body);

            return new self($response->status, '', $text !== '' ? $text : 'HTTP ' . $response->status, retryAfter: $retryAfter);
        }

        $fields = [];
        if (is_array($problem['fields'] ?? null)) {
            foreach ($problem['fields'] as $name => $why) {
                if (is_string($why)) {
                    $fields[(string) $name] = $why;
                }
            }
        }

        $misfits = [];
        if (is_array($problem['misfits'] ?? null)) {
            foreach ($problem['misfits'] as $misfit) {
                if (is_string($misfit)) {
                    $misfits[] = $misfit;
                }
            }
        }

        $message = is_string($problem['message'] ?? null) ? $problem['message'] : '';

        return new self($response->status, $problem['error'], $message, $fields, $misfits, $retryAfter);
    }
}
