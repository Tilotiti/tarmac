<?php

namespace App\Tests\Command;

use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;

class LoadDemoFixturesCommandTest extends FunctionalTestCase
{
    /** La suite tourne en env test : la commande y refuse, comme en production. */
    public function testRefusesToRunOutsideDev(): void
    {
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);

        $exitCode = $tester->run(['command' => 'app:fixtures:demo']);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('en dev seulement (ici : test)', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(0, $this->entityManager()->getRepository(User::class)->count());
    }
}
