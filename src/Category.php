<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

use JsonSerializable;
use SavageSoftware\ToolboxShop\Internal\Fields;

/**
 * A category of Catalog on offer as a whole.
 */
final class Category implements JsonSerializable
{
    /**
     * @param string $path the category with its parents, such as "Software › Navigation"
     */
    public function __construct(
        public readonly string $id,
        public readonly string $path,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Category');

        return new self(id: $f->string('id'), path: $f->string('path'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'path' => $this->path];
    }
}
