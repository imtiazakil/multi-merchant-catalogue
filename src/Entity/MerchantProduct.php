<?php

namespace App\Entity;

use App\Repository\MerchantProductRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A merchant's listing of a master product: "merchant M sells product P at these prices".
 *
 * This is the merchant-specific (private) data. Two merchants can sell the same
 * SKU at different prices, and neither may ever see the other's listing.
 *
 * Prices are integers in minor units (cents/fils) to avoid floating-point errors.
 */
#[ORM\Entity(repositoryClass: MerchantProductRepository::class)]
#[ORM\Table(name: 'merchant_product')]
#[ORM\UniqueConstraint(name: 'uniq_merchant_product', columns: ['merchant_id', 'product_id'])]
class MerchantProduct
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Merchant $merchant;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\Column]
    private int $regularPrice;

    #[ORM\Column]
    private int $memberPrice;

    public function __construct(Merchant $merchant, Product $product, int $regularPrice, int $memberPrice)
    {
        if ($regularPrice < 0 || $memberPrice < 0) {
            throw new \InvalidArgumentException('Prices cannot be negative.');
        }

        $this->merchant = $merchant;
        $this->product = $product;
        $this->regularPrice = $regularPrice;
        $this->memberPrice = $memberPrice;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMerchant(): Merchant
    {
        return $this->merchant;
    }

    public function getProduct(): Product
    {
        return $this->product;
    }

    public function getRegularPrice(): int
    {
        return $this->regularPrice;
    }

    public function getMemberPrice(): int
    {
        return $this->memberPrice;
    }
}
