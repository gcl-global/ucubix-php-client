<?php

declare(strict_types=1);

namespace Ucubix\PhpClient\Dto;

use Spatie\LaravelData\Data;

class Product extends Data
{
    /**
     * Relationship properties are null unless requested via `include`.
     *
     * @param RegionalPricing[] $regional_pricing Only present on single-resource requests
     * @param Category[]|null $categories
     * @param Publisher[]|null $publishers
     * @param Developer[]|null $developers
     * @param Franchise[]|null $franchises
     * @param Platform[]|null $platforms
     * @param Media[]|null $photos
     * @param Media[]|null $screenshots
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $summary,
        public readonly ?string $description,
        public readonly ?string $release_date,
        public readonly ?string $type,
        public readonly ?string $created_at,
        public readonly array $regional_pricing,
        public readonly ?ProductMetadata $metadata,
        public readonly ?array $categories = null,
        public readonly ?array $publishers = null,
        public readonly ?array $developers = null,
        public readonly ?array $franchises = null,
        public readonly ?array $platforms = null,
        public readonly ?array $photos = null,
        public readonly ?array $screenshots = null,
    ) {}
}
