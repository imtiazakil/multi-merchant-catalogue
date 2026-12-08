<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Request body for PATCH /api/products/{sku}/stock.
 *
 * Laravel equivalent: a FormRequest. Symfony maps the JSON body onto this
 * object with #[MapRequestPayload] and validates it; invalid input becomes a 422.
 */
final class UpdateStockRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        #[Assert\Regex(pattern: '/^[A-Za-z0-9_-]+$/', message: 'Warehouse code may contain only letters, digits, "-" and "_".')]
        public readonly string $warehouse = '',

        #[Assert\NotNull]
        #[Assert\PositiveOrZero]
        #[Assert\LessThanOrEqual(1000000000)]
        public readonly ?int $quantity = null,
    ) {
    }
}
