<?php

namespace App\Command;

use App\Entity\Merchant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates a merchant with a random API key. The plain key is shown once and
 * never stored, the same way GitHub or Stripe show a new token only once.
 */
#[AsCommand(name: 'app:merchant:create', description: 'Create a merchant and print its API key once')]
final class CreateMerchantCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Merchant name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $apiKey = 'mk_'.bin2hex(random_bytes(32));
        $merchant = new Merchant((string) $input->getArgument('name'), $apiKey);

        $this->em->persist($merchant);
        $this->em->flush();

        $io = new SymfonyStyle($input, $output);
        $io->success(sprintf('Merchant #%d created.', $merchant->getId()));
        $io->writeln('API key (store it now, it will not be shown again):');
        $io->writeln($apiKey);

        return Command::SUCCESS;
    }
}
