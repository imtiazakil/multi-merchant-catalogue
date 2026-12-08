<?php

namespace App\Entity;

use App\Repository\MerchantRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The tenant. Every request is authenticated as exactly one Merchant.
 *
 * We store only a SHA-256 hash of the API key, never the key itself, so a
 * database leak does not leak usable credentials. A fast hash is fine here
 * (unlike passwords) because keys are 32 random bytes, so brute force is not
 * feasible, and a deterministic hash lets us look the merchant up by index.
 */
#[ORM\Entity(repositoryClass: MerchantRepository::class)]
#[ORM\Table(name: 'merchant')]
class Merchant implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 64, unique: true)]
    private string $apiKeyHash;

    public function __construct(string $name, string $plainApiKey)
    {
        $this->name = $name;
        $this->apiKeyHash = self::hashApiKey($plainApiKey);
    }

    public static function hashApiKey(string $plainApiKey): string
    {
        return hash('sha256', $plainApiKey);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getApiKeyHash(): string
    {
        return $this->apiKeyHash;
    }

    public function getRoles(): array
    {
        return ['ROLE_MERCHANT'];
    }

    public function getUserIdentifier(): string
    {
        return $this->apiKeyHash;
    }

    public function eraseCredentials(): void
    {
        // Nothing sensitive is held in memory: only the hash is stored.
    }
}
