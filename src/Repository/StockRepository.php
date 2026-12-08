<?php

namespace App\Repository;

use App\Entity\Product;
use App\Entity\Stock;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Stock>
 */
class StockRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Stock::class);
    }

    /**
     * Sets the absolute quantity for one product in one warehouse.
     *
     * A single PostgreSQL "INSERT ... ON CONFLICT DO UPDATE" statement is atomic,
     * so two concurrent requests for a new warehouse cannot both insert a row
     * (the unique constraint on product_id + warehouse makes one of them update).
     * Setting an absolute value (not a delta) also makes the PATCH idempotent:
     * retrying the same request gives the same result.
     */
    public function upsertQuantity(Product $product, string $warehouse, int $quantity): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO stock (product_id, warehouse, quantity, updated_at)
             VALUES (:productId, :warehouse, :quantity, NOW())
             ON CONFLICT (product_id, warehouse)
             DO UPDATE SET quantity = EXCLUDED.quantity, updated_at = EXCLUDED.updated_at',
            [
                'productId' => $product->getId(),
                'warehouse' => $warehouse,
                'quantity' => $quantity,
            ]
        );
    }

    public function totalForProduct(Product $product): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COALESCE(SUM(quantity), 0) FROM stock WHERE product_id = :productId',
            ['productId' => $product->getId()]
        );
    }
}
