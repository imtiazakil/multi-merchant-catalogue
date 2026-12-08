<?php

namespace App\Repository;

use App\Entity\Merchant;
use App\Entity\MerchantProduct;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The only entry point for merchant-facing reads. Every method takes the
 * Merchant as a required argument, so code cannot accidentally read another
 * merchant's assortment or prices.
 *
 * @extends ServiceEntityRepository<MerchantProduct>
 */
class MerchantProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MerchantProduct::class);
    }

    /**
     * One query for the whole page: the merchant's listings, joined to the master
     * product and its master stock, summed per product. No N+1, and products
     * with no stock rows still appear with totalStock = 0.
     *
     * @return list<array{sku: string, name: string, regularPrice: int, memberPrice: int, totalStock: int}>
     */
    public function findPageForMerchant(Merchant $merchant, int $page, int $limit): array
    {
        $rows = $this->getEntityManager()->createQuery(
            'SELECT p.sku AS sku, p.name AS name, mp.regularPrice AS regularPrice, mp.memberPrice AS memberPrice,
                    COALESCE(SUM(s.quantity), 0) AS totalStock
             FROM App\Entity\MerchantProduct mp
             JOIN mp.product p
             LEFT JOIN p.stocks s
             WHERE mp.merchant = :merchant
             GROUP BY mp.id, p.id
             ORDER BY p.sku ASC'
        )
            ->setParameter('merchant', $merchant)
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'sku' => (string) $row['sku'],
            'name' => (string) $row['name'],
            'regularPrice' => (int) $row['regularPrice'],
            'memberPrice' => (int) $row['memberPrice'],
            'totalStock' => (int) $row['totalStock'],
        ], $rows);
    }

    public function countForMerchant(Merchant $merchant): int
    {
        return (int) $this->createQueryBuilder('mp')
            ->select('COUNT(mp.id)')
            ->where('mp.merchant = :merchant')
            ->setParameter('merchant', $merchant)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Returns the listing only if THIS merchant sells the SKU; otherwise null. */
    public function findOneForMerchantBySku(Merchant $merchant, string $sku): ?MerchantProduct
    {
        return $this->createQueryBuilder('mp')
            ->addSelect('p')
            ->join('mp.product', 'p')
            ->where('mp.merchant = :merchant')
            ->andWhere('p.sku = :sku')
            ->setParameter('merchant', $merchant)
            ->setParameter('sku', $sku)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
