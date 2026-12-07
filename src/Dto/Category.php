<?php

declare(strict_types=1);

namespace Ucubix\PhpClient\Dto;

use Spatie\LaravelData\Data;

class Category extends Data
{
    /**
     * @param string[] $child_ids
     * @param Category|null $parent Null unless requested via `include: ['parent']` (or the category has no parent)
     * @param Category[]|null $children Null unless requested via `include: ['children']`
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $parent_id,
        public readonly array $child_ids,
        public readonly ?Category $parent = null,
        public readonly ?array $children = null,
    ) {}
}
