<?php

namespace App\Controller;

use App\Dto\UpdateStockRequest;
use App\Entity\Merchant;
use App\Repository\MerchantProductRepository;
use App\Repository\StockRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/products', format: 'json')]
final class ProductController extends AbstractController
{
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 100;

    public function __construct(
        private readonly MerchantProductRepository $listings,
        private readonly StockRepository $stocks,
    ) {
    }

    /**
     * GET /api/products?page=1&limit=20
     * Lists the products THIS merchant sells, with this merchant's prices and the
     * hub's total master stock across warehouses.
     */
    #[Route('', name: 'api_products_list', methods: ['GET'])]
    public function list(#[CurrentUser] Merchant $merchant, Request $request): JsonResponse
    {
        $page = $this->positiveIntQuery($request, 'page', 1);
        $limit = min($this->positiveIntQuery($request, 'limit', self::DEFAULT_LIMIT), self::MAX_LIMIT);

        $total = $this->listings->countForMerchant($merchant);

        return $this->json([
            'data' => $this->listings->findPageForMerchant($merchant, $page, $limit),
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'totalPages' => (int) ceil($total / $limit),
                'currencyMinorUnits' => true,
            ],
        ]);
    }

    /**
     * PATCH /api/products/{sku}/stock   body: {"warehouse": "DXB-1", "quantity": 25}
     * Sets the absolute master-stock quantity of one product in one warehouse.
     * A merchant may only touch a SKU that is in its own assortment.
     */
    #[Route('/{sku}/stock', name: 'api_products_update_stock', methods: ['PATCH'], requirements: ['sku' => '[^/]{1,64}'])]
    public function updateStock(
        #[CurrentUser] Merchant $merchant,
        string $sku,
        #[MapRequestPayload] UpdateStockRequest $payload,
    ): JsonResponse {
        // Scoped lookup: a SKU this merchant does not sell is indistinguishable
        // from a non-existent one (404, not 403), so we never leak the assortment
        // of other merchants or the rest of the master catalogue.
        $listing = $this->listings->findOneForMerchantBySku($merchant, $sku)
            ?? throw new NotFoundHttpException(sprintf('Product "%s" not found.', $sku));
        $product = $listing->getProduct();

        $this->stocks->upsertQuantity($product, $payload->warehouse, (int) $payload->quantity);

        return $this->json([
            'data' => [
                'sku' => $product->getSku(),
                'warehouse' => $payload->warehouse,
                'quantity' => $payload->quantity,
                'totalStock' => $this->stocks->totalForProduct($product),
            ],
        ]);
    }

    private function positiveIntQuery(Request $request, string $name, int $default): int
    {
        $raw = $request->query->get($name);

        if (null === $raw || '' === $raw) {
            return $default;
        }

        if (!ctype_digit((string) $raw) || (int) $raw < 1) {
            throw new BadRequestHttpException(sprintf('Query parameter "%s" must be a positive integer.', $name));
        }

        return (int) $raw;
    }
}
