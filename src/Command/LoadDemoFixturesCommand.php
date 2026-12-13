<?php

namespace App\Command;

use App\Service\Guide\Seed\DemoSeed;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:fixtures:demo',
    description: 'Load demo fixtures for testing (creates demo club with users, equipment, facility tasks, maintenance plan, and plan applications)',
)]
class LoadDemoFixturesCommand extends Command
{
    public function __construct(private DemoSeed $demoSeed)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->demoSeed->write(new SymfonyStyle($input, $output));

        return Command::SUCCESS;
    }
}
