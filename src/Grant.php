<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;
use SavageSoftware\ToolboxShop\Internal\Json;

/**
 * What a Toolbox package gives in one tool: per limit (people, projects, …)
 * how many, Grant::UNLIMITED for no limit.
 */
final class Grant implements JsonSerializable
{
    /** The value of a limit without an end. */
    public const UNLIMITED = -1;

    /**
     * @param array<string, int> $limits
     */
    public function __construct(
        public readonly string $tool,
        public readonly array $limits,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Grant');

        return new self(tool: $f->string('tool'), limits: $f->intMap('limits'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['tool' => $this->tool, 'limits' => Json::map($this->limits)];
    }
}
