<?php

namespace App\Command;

use App\Entity\Merchant;
use App\Entity\MerchantProduct;
use App\Entity\Product;
use App\Entity\Stock;
use App\Repository\MerchantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Loads a small hub master catalogue with master stock, plus two demo merchants
 * with FIXED, PUBLIC demo keys so reviewers can try the API immediately.
 * Both merchants sell WATER-500, at different prices, on purpose.
 * Refuses to run in the prod environment.
 */
#[AsCommand(name: 'app:demo:seed', description: 'Load demo merchants, products and stock (dev only)')]
final class SeedDemoDataCommand extends Command
{
    public const KEY_ALPHA = 'demo-key-alpha';
    public const KEY_BETA = 'demo-key-beta';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MerchantRepository $merchants,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ('prod' === $this->environment) {
            $io->error('Demo data must never be loaded in production.');

            return Command::FAILURE;
        }

        if (null !== $this->merchants->findOneBy(['apiKeyHash' => Merchant::hashApiKey(self::KEY_ALPHA)])) {
            $io->note('Demo data already loaded.');

            return Command::SUCCESS;
        }

        $alpha = new Merchant('Alpha Store', self::KEY_ALPHA);
        $beta = new Merchant('Beta Mart', self::KEY_BETA);
        $this->em->persist($alpha);
        $this->em->persist($beta);

        // Hub master catalogue + master stock per warehouse.
        $masterCatalogue = [
            'WATER-500' => ['Mineral Water 500ml', ['DXB-1' => 40, 'SHJ-1' => 25]],
            'JUICE-1L' => ['Orange Juice 1L', ['DXB-1' => 12]],
            'CHIPS-150' => ['Potato Chips 150g', []],
            'COFFEE-250' => ['Arabica Coffee 250g', ['AUH-1' => 8, 'DXB-2' => 4]],
        ];

        $products = [];
        foreach ($masterCatalogue as $sku => [$name, $stock]) {
            $products[$sku] = new Product($sku, $name);
            $this->em->persist($products[$sku]);
            foreach ($stock as $warehouse => $quantity) {
                $this->em->persist(new Stock($products[$sku], $warehouse, $quantity));
            }
        }

        // Private assortments and prices (minor units: 150 = 1.50).
        $listings = [
            [$alpha, 'WATER-500', 150, 120],
            [$alpha, 'JUICE-1L', 650, 590],
            [$alpha, 'CHIPS-150', 450, 400],
            [$beta, 'WATER-500', 200, 175],
            [$beta, 'COFFEE-250', 3500, 3150],
        ];

        foreach ($listings as [$merchant, $sku, $regular, $member]) {
            $this->em->persist(new MerchantProduct($merchant, $products[$sku], $regular, $member));
        }

        $this->em->flush();

        $io->success('Demo data loaded.');
        $io->listing([
            sprintf('Alpha Store  X-API-Key: %s', self::KEY_ALPHA),
            sprintf('Beta Mart    X-API-Key: %s', self::KEY_BETA),
        ]);

        return Command::SUCCESS;
    }
}
