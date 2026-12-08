<?php

namespace App\Entity;

use App\Repository\StockRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Master stock, owned by the hub: quantity of one product in one warehouse.
 * One row per (product, warehouse). It is shared by every merchant selling the product.
 * The database also enforces quantity >= 0 with a CHECK constraint (see migration).
 */
#[ORM\Entity(repositoryClass: StockRepository::class)]
#[ORM\Table(name: 'stock')]
#[ORM\UniqueConstraint(name: 'uniq_stock_product_warehouse', columns: ['product_id', 'warehouse'])]
class Stock
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stocks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\Column(length: 64)]
    private string $warehouse;

    #[ORM\Column]
    private int $quantity;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Product $product, string $warehouse, int $quantity)
    {
        if ($quantity < 0) {
            throw new \InvalidArgumentException('Quantity cannot be negative.');
        }

        $this->product = $product;
        $this->warehouse = $warehouse;
        $this->quantity = $quantity;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduct(): Product
    {
        return $this->product;
    }

    public function getWarehouse(): string
    {
        return $this->warehouse;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
