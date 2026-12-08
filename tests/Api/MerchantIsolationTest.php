<?php

namespace App\Tests\Api;

use App\Entity\Merchant;
use App\Entity\MerchantProduct;
use App\Entity\Product;
use App\Entity\Stock;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Integration tests against a REAL PostgreSQL database (catalogue_test).
 * No mocks: the HTTP stack, security firewall, Doctrine and database constraints
 * are all exercised.
 *
 * Fixture (hub model):
 *   Master catalogue: WATER-500 (stock DXB-1=10, SHJ-1=5), JUICE-1L (no stock), BETA-ONLY (AUH-1=42)
 *   Merchant A sells WATER-500 at 150/120 and JUICE-1L at 650/590
 *   Merchant B sells WATER-500 at 200/175 and BETA-ONLY at 999/899
 * A must never see B's prices or B's assortment, and vice versa.
 */
final class MerchantIsolationTest extends WebTestCase
{
    private const KEY_A = 'test-key-merchant-a';
    private const KEY_B = 'test-key-merchant-b';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->db()->executeStatement('TRUNCATE merchant_product, stock, product, merchant RESTART IDENTITY CASCADE');

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine')->getManager();

        $a = new Merchant('Merchant A', self::KEY_A);
        $b = new Merchant('Merchant B', self::KEY_B);
        $water = new Product('WATER-500', 'Mineral Water 500ml');
        $juice = new Product('JUICE-1L', 'Orange Juice 1L');
        $betaOnly = new Product('BETA-ONLY', 'Beta Exclusive Product');

        foreach ([$a, $b, $water, $juice, $betaOnly] as $entity) {
            $em->persist($entity);
        }

        $em->persist(new Stock($water, 'DXB-1', 10));
        $em->persist(new Stock($water, 'SHJ-1', 5));
        $em->persist(new Stock($betaOnly, 'AUH-1', 42));

        $em->persist(new MerchantProduct($a, $water, 150, 120));
        $em->persist(new MerchantProduct($a, $juice, 650, 590));
        $em->persist(new MerchantProduct($b, $water, 200, 175));
        $em->persist(new MerchantProduct($b, $betaOnly, 999, 899));

        $em->flush();
        $em->clear();
    }

    public function testMerchantSeesOnlyOwnAssortmentAndOwnPrices(): void
    {
        $body = $this->getJson('/api/products', self::KEY_A);

        self::assertResponseIsSuccessful();
        self::assertSame(2, $body['meta']['total']);
        self::assertSame(
            [
                ['sku' => 'JUICE-1L', 'name' => 'Orange Juice 1L', 'regularPrice' => 650, 'memberPrice' => 590, 'totalStock' => 0],
                ['sku' => 'WATER-500', 'name' => 'Mineral Water 500ml', 'regularPrice' => 150, 'memberPrice' => 120, 'totalStock' => 15],
            ],
            $body['data'],
        );
        self::assertStringNotContainsString('BETA-ONLY', (string) $this->client->getResponse()->getContent());
    }

    public function testTheSameSkuShowsEachMerchantItsOwnPrice(): void
    {
        $body = $this->getJson('/api/products', self::KEY_B);

        self::assertResponseIsSuccessful();
        self::assertSame(['BETA-ONLY', 'WATER-500'], array_column($body['data'], 'sku'));
        $water = $body['data'][1];
        self::assertSame([200, 175], [$water['regularPrice'], $water['memberPrice']], 'B must see its own price, never A\'s');
        self::assertStringNotContainsString('JUICE-1L', (string) $this->client->getResponse()->getContent());
    }

    public function testMerchantCannotUpdateStockOfAProductItDoesNotSell(): void
    {
        $this->patchStock('BETA-ONLY', self::KEY_A, ['warehouse' => 'AUH-1', 'quantity' => 0]);

        // 404, not 403: A cannot even learn that the SKU exists in the hub or for another merchant.
        self::assertResponseStatusCodeSame(404);
        self::assertSame(42, $this->stockInDb('BETA-ONLY', 'AUH-1'));
    }

    public function testUpdatingStockOfASharedSkuUpdatesMasterStockButNotOtherMerchantsData(): void
    {
        $body = $this->patchStock('WATER-500', self::KEY_A, ['warehouse' => 'DXB-1', 'quantity' => 77]);

        self::assertResponseIsSuccessful();
        self::assertSame(['sku' => 'WATER-500', 'warehouse' => 'DXB-1', 'quantity' => 77, 'totalStock' => 82], $body['data']);
        self::assertSame(77, $this->stockInDb('WATER-500', 'DXB-1'));

        // Stock is hub-owned master data, so B sees the new total, but still with B's own prices.
        $bView = $this->getJson('/api/products', self::KEY_B);
        self::assertSame(
            ['sku' => 'WATER-500', 'name' => 'Mineral Water 500ml', 'regularPrice' => 200, 'memberPrice' => 175, 'totalStock' => 82],
            $bView['data'][1],
        );
    }

    public function testPatchCreatesStockForANewWarehouseAndIsIdempotent(): void
    {
        $this->patchStock('JUICE-1L', self::KEY_A, ['warehouse' => 'AUH-9', 'quantity' => 12]);
        $body = $this->patchStock('JUICE-1L', self::KEY_A, ['warehouse' => 'AUH-9', 'quantity' => 12]);

        self::assertResponseIsSuccessful();
        self::assertSame(12, $body['data']['totalStock']);
        self::assertSame(1, (int) $this->db()->fetchOne("SELECT COUNT(*) FROM stock WHERE warehouse = 'AUH-9'"));
    }

    public function testRequestsWithoutAValidApiKeyAreRejected(): void
    {
        $this->client->request('GET', '/api/products');
        self::assertResponseStatusCodeSame(401);

        $this->getJson('/api/products', 'not-a-real-key');
        self::assertResponseStatusCodeSame(401);

        $this->patchStock('WATER-500', 'not-a-real-key', ['warehouse' => 'DXB-1', 'quantity' => 1]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame(10, $this->stockInDb('WATER-500', 'DXB-1'));
    }

    public function testInvalidStockPayloadIsRejected(): void
    {
        $body = $this->patchStock('WATER-500', self::KEY_A, ['warehouse' => 'DXB-1', 'quantity' => -5]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('quantity', $body['error']['violations'][0]['field']);
        self::assertSame(10, $this->stockInDb('WATER-500', 'DXB-1'));
    }

    public function testPagination(): void
    {
        $body = $this->getJson('/api/products?page=2&limit=1', self::KEY_A);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $body['data']);
        self::assertSame('WATER-500', $body['data'][0]['sku']);
        self::assertSame(['page' => 2, 'limit' => 1, 'total' => 2, 'totalPages' => 2, 'currencyMinorUnits' => true], $body['meta']);

        $this->getJson('/api/products?page=0', self::KEY_A);
        self::assertResponseStatusCodeSame(400);
    }

    // ---------------------------------------------------------------- helpers

    /** @return array<string, mixed> */
    private function getJson(string $uri, string $apiKey): array
    {
        $this->client->request('GET', $uri, server: ['HTTP_X_API_KEY' => $apiKey, 'HTTP_ACCEPT' => 'application/json']);

        return $this->decode();
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function patchStock(string $sku, string $apiKey, array $payload): array
    {
        $this->client->request(
            'PATCH',
            '/api/products/'.rawurlencode($sku).'/stock',
            server: ['HTTP_X_API_KEY' => $apiKey, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );

        return $this->decode();
    }

    /** @return array<string, mixed> */
    private function decode(): array
    {
        $content = (string) $this->client->getResponse()->getContent();

        return '' === $content ? [] : json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
    }

    /** Reads master stock straight from PostgreSQL, bypassing the API and Doctrine. */
    private function stockInDb(string $sku, string $warehouse): ?int
    {
        $value = $this->db()->fetchOne(
            'SELECT s.quantity FROM stock s JOIN product p ON p.id = s.product_id WHERE p.sku = :sku AND s.warehouse = :warehouse',
            ['sku' => $sku, 'warehouse' => $warehouse],
        );

        return false === $value ? null : (int) $value;
    }

    private function db(): Connection
    {
        // The public "doctrine" registry service is always available in tests.
        return static::getContainer()->get('doctrine')->getConnection();
    }
}
