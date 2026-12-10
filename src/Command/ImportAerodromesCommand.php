<?php

namespace App\Command;

use App\Entity\Aerodrome;
use App\Repository\AerodromeRepository;
use App\Service\Aerodrome\AerodromeCsvParser;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(name: 'app:aerodromes:import', description: 'Charge les aérodromes européens (UE, EEE, Suisse, Royaume-Uni) depuis le CSV OurAirports (domaine public)')]
final class ImportAerodromesCommand extends Command
{
    private const SOURCE_URL = 'https://davidmegginson.github.io/ourairports-data/airports.csv';
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly AerodromeCsvParser $parser,
        private readonly AerodromeRepository $aerodromeRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly HttpClientInterface $httpClient,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::OPTIONAL, 'Chemin local du CSV ; téléchargé depuis OurAirports si absent');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = $input->getArgument('path');
        $temporary = null;

        if ($path === null) {
            $temporary = tempnam(sys_get_temp_dir(), 'airports');
            file_put_contents($temporary, $this->httpClient->request('GET', self::SOURCE_URL)->getContent());
            $path = $temporary;
            $io->text('CSV téléchargé depuis ' . self::SOURCE_URL);
        }

        ini_set('memory_limit', '512M');
        if ($this->entityManager->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $this->entityManager->getConnection()->executeStatement("SET statement_timeout = '60s'");
        }

        $created = 0;
        $updated = 0;

        try {
            $rows = iterator_to_array($this->parser->parse($path), false);

            // Une requête au lieu d'une par ligne : la base de production est distante.
            $existing = [];
            foreach ($this->aerodromeRepository->findAll() as $aerodrome) {
                $existing[$aerodrome->getSourceId()] = $aerodrome;
            }

            $progress = new ProgressBar($output, count($rows));
            $progress->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s% reste %remaining:-6s% %memory:6s%');
            $progress->minSecondsBetweenRedraws(1);
            $progress->maxSecondsBetweenRedraws(5);
            $progress->start();

            foreach ($rows as $position => $row) {
                $aerodrome = $existing[$row['sourceId']] ?? null;
                if ($aerodrome === null) {
                    $aerodrome = (new Aerodrome())->setSourceId($row['sourceId']);
                    $this->entityManager->persist($aerodrome);
                    $created++;
                } else {
                    $updated++;
                }

                $aerodrome
                    ->setIcaoCode($row['icaoCode'])
                    ->setName($row['name'])
                    ->setMunicipality($row['municipality'])
                    ->setCountry($row['country'])
                    ->setLatitude($row['latitude'])
                    ->setLongitude($row['longitude'])
                    ->refreshSearchIndex();

                if (($position + 1) % self::BATCH_SIZE === 0) {
                    $this->entityManager->flush();
                }
                $progress->advance();
            }

            $this->entityManager->flush();
            $progress->finish();
            $io->newLine(2);
        } finally {
            if ($temporary !== null) {
                unlink($temporary);
            }
        }

        $io->success(sprintf('%d aérodromes créés, %d mis à jour.', $created, $updated));

        return Command::SUCCESS;
    }
}
