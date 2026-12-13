<?php

namespace App\Tests\Functional;

use App\Entity\Enum\EquipmentType;
use App\Entity\Membership;
use App\Entity\Plan;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ClubAccessTest extends FunctionalTestCase
{
    public function testClubPagesRefuseAnAccountWithoutMembership(): void
    {
        $member = $this->createUser('membre@example.test');
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $membership = (new Membership())->setUser($member)->setClub($club);
        $club->addMembership($membership);
        $member->addMembership($membership);
        $plan = (new Plan())->setName('Visite annuelle')->setEquipmentType(EquipmentType::GLIDER)->setClub($club)->setCreatedBy($member);
        $this->entityManager()->persist($plan);
        $this->entityManager()->flush();

        $base = 'https://beauce.' . static::getContainer()->getParameter('domain');
        $paths = ['/tasks', '/tasks/new', '/anomalies', '/anomalies/new', '/plans', '/plans/' . $plan->getId(), '/plans/applications'];

        $this->client->loginUser($this->createUser('etranger@example.test'));
        foreach ($paths as $path) {
            $this->client->request('GET', $base . $path);
            $this->assertResponseStatusCodeSame(403, $path);
        }

        $this->client->loginUser($member);
        foreach (['/tasks', '/anomalies', '/plans', '/plans/' . $plan->getId(), '/plans/applications'] as $path) {
            $this->client->request('GET', $base . $path);
            $this->assertResponseIsSuccessful($path);
        }
    }

    /**
     * Un contrôleur de club sans contrôle d'adhésion sur la classe ouvre ses pages à tout compte Tarmac.
     */
    public function testEveryClubControllerRequiresMembership(): void
    {
        foreach (glob(__DIR__ . '/../../src/Controller/Club/*Controller.php') as $file) {
            $class = new \ReflectionClass('App\\Controller\\Club\\' . basename($file, '.php'));
            $granted = array_map(
                static fn (\ReflectionAttribute $attribute): mixed => $attribute->getArguments()[0] ?? null,
                $class->getAttributes(IsGranted::class),
            );

            $this->assertNotEmpty(array_intersect($granted, ['VIEW', 'MANAGE']), $class->getShortName());
        }
    }
}
