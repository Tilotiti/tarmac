<?php

namespace App\Command\Guide;

use App\Entity\Invitation;
use App\Service\Guide\Seed\DemoSeed;
use App\Service\Guide\Seed\GuideSeed;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Remplit la base des captures du guide : le club de démo, puis ce que les captures montrent en plus.
 * app:guide:screenshot la lance dans tarmac_guide, jamais dans la base locale. Il lit le jeton de l'invitation en
 * attente sur la dernière ligne (INVITATION_LINE).
 */
#[AsCommand(name: 'app:guide:seed', description: 'Remplit la base des captures du guide (dev, tarmac_guide seulement)')]
class SeedCommand extends Command
{
    public const DATABASE = 'tarmac_guide';

    public const INVITATION_LINE = 'invitation-token=';

    public function __construct(
        private readonly Connection $connection,
        private readonly EntityManagerInterface $entityManager,
        private readonly DemoSeed $demoSeed,
        private readonly GuideSeed $guideSeed,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire(env: 'MAILER_DSN')]
        private readonly string $mailerDsn,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Un vrai transport enverrait des e-mails aux adresses de la démo.
        if (!str_starts_with($this->mailerDsn, 'null://')) {
            $io->error('app:guide:seed tourne avec MAILER_DSN=null://null seulement.');

            return Command::FAILURE;
        }
        $database = $this->connection->getDatabase();
        if ('dev' !== $this->environment || self::DATABASE !== $database) {
            $io->error(sprintf('app:guide:seed remplit la base %s, en dev seulement (ici : %s, %s).', self::DATABASE, $this->environment, $database ?? 'aucune base'));

            return Command::FAILURE;
        }

        $club = $this->demoSeed->write($io);
        $this->guideSeed->write($club);

        $invitation = $this->entityManager->getRepository(Invitation::class)->findOneBy(['email' => GuideSeed::INVITATION_EMAIL]);
        $io->success('La base des captures porte le Club de Démonstration.');
        $io->writeln(self::INVITATION_LINE.$invitation->getToken());

        return Command::SUCCESS;
    }
}
