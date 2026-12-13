<?php

namespace App\Tests\Functional;

use App\Entity\Club;
use App\Entity\Contribution;
use App\Entity\Enum\EquipmentOwner;
use App\Entity\Enum\EquipmentType;
use App\Entity\Equipment;
use App\Entity\Membership;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Le temps passé sur une sous-tâche ouverte (#54) : tout membre qui peut contribuer note le temps des autres,
 * une ligne par membre, sans changer le statut de la sous-tâche.
 */
class ContributionSaveTest extends FunctionalTestCase
{
    private Club $club;
    private User $member;
    private Membership $memberMembership;
    private User $teammate;
    private Membership $teammateMembership;
    private Equipment $glider;
    private Task $task;
    private SubTask $subTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->club = $this->createClub('Planeurs de Beauce', 'beauce');
        [$this->member, $this->memberMembership] = $this->join('julien@example.test');
        [$this->teammate, $this->teammateMembership] = $this->join('marie@example.test');

        $this->glider = (new Equipment())
            ->setName('ASK 23 « CX »')
            ->setType(EquipmentType::GLIDER)
            ->setOwner(EquipmentOwner::CLUB)
            ->setClub($this->club)
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($this->glider);

        $this->task = (new Task())
            ->setClub($this->club)
            ->setEquipment($this->glider)
            ->setTitle('Aile gauche démontée')
            ->setStatus('open')
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($this->task);

        $this->subTask = (new SubTask())
            ->setTitle('Extrados - Réparations simples composite')
            ->setStatus('open')
            ->setPosition(1);
        $this->task->addSubTask($this->subTask);
        $this->entityManager()->persist($this->subTask);
        $this->entityManager()->flush();
    }

    public function testMemberSavesTimeOfSeveralMembersWithoutClosing(): void
    {
        $this->client->loginUser($this->member);

        $this->save([
            ['membership' => $this->memberMembership->getId(), 'timeSpent' => ['hours' => '3', 'minutes' => '0']],
            ['membership' => $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '2', 'minutes' => '15']],
        ]);

        self::assertResponseRedirects($this->showUrl());
        $subTask = $this->reload();
        self::assertSame('open', $subTask->getStatus());
        self::assertSame(['julien@example.test' => '3.00', 'marie@example.test' => '2.25'], $this->times($subTask));
    }

    public function testSavedTimeIsCorrectedAndRemovedRowDisappears(): void
    {
        $this->contribute($this->memberMembership, '3');
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        // Dimanche : Julien passe à 5 h, la ligne de Marie disparaît
        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->filter('form[action$="/contributions/save"]')->form();
        $values = $form->getPhpValues();
        $rows = $values[$form->getName()]['contributions'];
        foreach ($rows as $index => $row) {
            if ((string) $row['timeSpent']['hours'] === '3') {
                $rows[$index]['timeSpent'] = ['hours' => '5', 'minutes' => '0'];
            } else {
                unset($rows[$index]);
            }
        }
        $values[$form->getName()]['contributions'] = $rows;
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame(['julien@example.test' => '5.00'], $this->times($this->reload()));
    }

    public function testRemovedRowAddedBackForSameMemberKeepsOneContribution(): void
    {
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        // L'index 0 portait la ligne enregistrée : la nouvelle ligne arrive sous un index neuf, comme après « Ajouter un membre »
        $this->save([
            5 => ['membership' => $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '4', 'minutes' => '0']],
        ]);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame(['marie@example.test' => '4.00'], $this->times($this->reload()));
    }

    public function testTwoRowsForSameMemberAreRefused(): void
    {
        $this->client->loginUser($this->member);

        $this->save([
            ['membership' => $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '1', 'minutes' => '0']],
            ['membership' => $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '2', 'minutes' => '0']],
        ]);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame([], $this->times($this->reload()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Un membre apparaît deux fois dans la liste.');
    }

    public function testRowWithoutMemberIsDiscarded(): void
    {
        $this->client->loginUser($this->member);

        $this->save([
            ['membership' => '', 'timeSpent' => ['hours' => '1', 'minutes' => '0']],
            ['membership' => $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '1', 'minutes' => '30']],
        ]);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame(['marie@example.test' => '1.50'], $this->times($this->reload()));
    }

    public function testRowLeftAtZeroRecordsNothing(): void
    {
        $this->client->loginUser($this->member);

        $this->save([
            ['membership' => $this->memberMembership->getId(), 'timeSpent' => ['hours' => '0', 'minutes' => '0']],
            ['membership' => $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '0', 'minutes' => '15']],
        ]);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame(['marie@example.test' => '0.25'], $this->times($this->reload()));
    }

    public function testSavedTimeSetToZeroIsRemoved(): void
    {
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        $this->save([
            ['timeSpent' => ['hours' => '0', 'minutes' => '0']],
        ]);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame([], $this->times($this->reload()));
    }

    public function testManagerClosingWithoutNotedTimeRecordsNone(): void
    {
        $this->memberMembership->setIsManager(true)->setIsPilote(true);
        $this->teammateMembership->setIsPilote(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        // Le Gestionnaire clôture pour Marie sans toucher à sa propre ligne
        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        $values = $form->getPhpValues();
        $values[$form->getName()]['doneBy'] = (string) $this->teammate->getId();
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $subTask = $this->reload();
        self::assertTrue($subTask->isDone());
        self::assertSame($this->teammate->getId(), $subTask->getDoneBy()->getId());
        self::assertSame([], $this->times($subTask));
    }

    public function testClosingWithoutTimeIsRefusedWhenInspectionIsRequired(): void
    {
        $this->memberMembership->setIsPilote(true);
        $this->subTask->setRequiresInspection(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());
        $this->client->submit($crawler->selectButton('Clôturer la sous-tâche')->form());

        self::assertResponseRedirects($this->showUrl());
        $subTask = $this->reload();
        self::assertFalse($subTask->isDone());
        self::assertSame([], $this->times($subTask));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Notez le temps passé avant de clôturer.');
    }

    public function testZeroingOneMemberKeepsTheTimeOfTheOthers(): void
    {
        $this->contribute($this->memberMembership, '3');
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->filter('form[action$="/contributions/save"]')->form();
        $this->client->request('POST', $form->getUri(), $this->zeroRowOfTwoHours($form->getPhpValues(), $form->getName()));

        self::assertResponseRedirects($this->showUrl());
        self::assertSame(['julien@example.test' => '3.00'], $this->times($this->reload()));
    }

    public function testClosingRemovesASavedTimeSetToZero(): void
    {
        $this->memberMembership->setIsPilote(true);
        $this->contribute($this->memberMembership, '3');
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        $this->client->request('POST', $form->getUri(), $this->zeroRowOfTwoHours($form->getPhpValues(), $form->getName()));

        self::assertResponseRedirects();
        $subTask = $this->reload();
        self::assertTrue($subTask->isDone());
        self::assertSame(['julien@example.test' => '3.00'], $this->times($subTask));
    }

    public function testManagerClosesWithoutTimeInTheNameOfAnInspector(): void
    {
        $this->memberMembership->setIsManager(true)->setIsPilote(true);
        $this->teammateMembership->setIsPilote(true)->setIsInspector(true);
        $this->subTask->setRequiresInspection(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        $values = $form->getPhpValues();
        $values[$form->getName()]['doneBy'] = (string) $this->teammate->getId();
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $subTask = $this->reload();
        self::assertTrue($subTask->isDone());
        self::assertSame($this->teammate->getId(), $subTask->getDoneBy()->getId());
        self::assertSame([], $this->times($subTask));
    }

    public function testAddedMemberRowStartsAtOneHour(): void
    {
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());

        $prototype = $crawler->filter('#time-spent [data-prototype]')->attr('data-prototype');
        $hours = (new Crawler($prototype))->filter('input[name$="[timeSpent][hours]"]');
        self::assertSame('1', $hours->attr('value'));
    }

    public function testClosedSubTaskRefusesTime(): void
    {
        $this->subTask->setStatus('closed');
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $this->client->request('POST', $this->saveUrl(), ['sub_task_complete_form' => ['contributions' => []]]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testPrivateEquipmentRefusesMemberWhoIsNotOwner(): void
    {
        $this->glider->setOwner(EquipmentOwner::PRIVATE);
        $this->entityManager()->flush();
        $this->client->loginUser($this->teammate);

        $this->client->request('POST', $this->saveUrl(), ['sub_task_complete_form' => ['contributions' => []]]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testMemberOfAnotherClubIsRefused(): void
    {
        $stranger = $this->createUser('etranger@example.test');
        $this->client->loginUser($stranger);

        $this->client->request('POST', $this->saveUrl(), ['sub_task_complete_form' => ['contributions' => []]]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testPageOffersARowForTheConnectedMember(): void
    {
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());

        $panel = $crawler->filter('#time-spent');
        self::assertCount(2, $panel->filter('.tarmac-time-row'));
        self::assertStringContainsString('Test Marie', $panel->text());
        // La ligne de Julien est prête, à son nom, avec 0 h
        $form = $panel->filter('form')->form();
        $rows = $form->getPhpValues()[$form->getName()]['contributions'];
        $mine = array_values(array_filter($rows, fn (array $row) => ($row['membership'] ?? null) === (string) $this->memberMembership->getId()));
        self::assertCount(1, $mine);
        self::assertSame(['hours' => '0', 'minutes' => '0'], $mine[0]['timeSpent']);
        // Elle vient en tête, avant le temps déjà noté des autres
        self::assertCount(1, $panel->filter('.tarmac-time-row')->first()->filter('select'));
    }

    public function testClosingSavesTheTimeShownOnScreen(): void
    {
        $this->memberMembership->setIsPilote(true);
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        // Le pilote corrige Marie à 3 h, laisse sa ligne à 0 h, puis clôture sans passer par « Enregistrer le temps »
        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        self::assertStringEndsWith('/complete', $form->getUri());
        $values = $form->getPhpValues();
        foreach ($values[$form->getName()]['contributions'] as $index => $row) {
            if (!isset($row['membership'])) {
                $values[$form->getName()]['contributions'][$index]['timeSpent'] = ['hours' => '3', 'minutes' => '0'];
            }
        }
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $subTask = $this->reload();
        self::assertTrue($subTask->isDone());
        self::assertSame(['marie@example.test' => '3.00'], $this->times($subTask));
    }

    public function testClosingWithARemovedRowAddedBackKeepsOneContribution(): void
    {
        $this->memberMembership->setIsPilote(true);
        $this->contribute($this->teammateMembership, '2');
        $this->client->loginUser($this->member);

        // La ligne enregistrée de Marie disparaît, une nouvelle ligne pour Marie la remplace, puis « Clôturer »
        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        $values = $form->getPhpValues();
        // L'index 0 portait la ligne enregistrée : la nouvelle ligne arrive sous un index neuf, comme après « Ajouter un membre »
        $values[$form->getName()]['contributions'] = [
            5 => ['membership' => (string) $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '4', 'minutes' => '0']],
        ];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $subTask = $this->reload();
        self::assertTrue($subTask->isDone());
        self::assertSame(['marie@example.test' => '4.00'], $this->times($subTask));
    }

    public function testClosingWithTwoRowsForSameMemberIsRefused(): void
    {
        $this->memberMembership->setIsPilote(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        $values = $form->getPhpValues();
        $values[$form->getName()]['contributions'] = [
            ['membership' => (string) $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '1', 'minutes' => '0']],
            ['membership' => (string) $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '2', 'minutes' => '0']],
        ];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects($this->showUrl());
        $subTask = $this->reload();
        self::assertSame('open', $subTask->getStatus());
        self::assertFalse($subTask->isDone());
        self::assertSame([], $this->times($subTask));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Un membre apparaît deux fois dans la liste.');
    }

    public function testMemberOfAnotherClubCannotBeForged(): void
    {
        $otherClub = $this->createClub('Vol à voile de Chartres', 'chartres');
        $outsider = $this->createUser('pierre@example.test');
        $outsiderMembership = new Membership();
        $otherClub->addMembership($outsiderMembership);
        $outsider->addMembership($outsiderMembership);
        $this->entityManager()->persist($outsiderMembership);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $this->save([
            ['membership' => $outsiderMembership->getId(), 'timeSpent' => ['hours' => '1', 'minutes' => '0']],
        ]);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame([], $this->times($this->reload()));
    }

    public function testPostWithoutCsrfTokenIsRefused(): void
    {
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->filter('form[action$="/contributions/save"]')->form();
        $values = $form->getPhpValues();
        unset($values[$form->getName()]['_token']);
        $values[$form->getName()]['contributions'] = [
            ['membership' => $this->teammateMembership->getId(), 'timeSpent' => ['hours' => '1', 'minutes' => '0']],
        ];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects($this->showUrl());
        self::assertSame([], $this->times($this->reload()));
    }

    public function testMemberOfTwoClubsCannotWriteOnTheOtherClubFromThisSubdomain(): void
    {
        $otherClub = $this->createClub('Vol à voile de Chartres', 'chartres');
        $otherMembership = new Membership();
        $otherClub->addMembership($otherMembership);
        $this->member->addMembership($otherMembership);
        $this->entityManager()->persist($otherMembership);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        // La sous-tâche appartient au club « beauce » : depuis « chartres », elle n'existe pas
        $url = 'https://chartres.' . static::getContainer()->getParameter('domain')
            . '/tasks/' . $this->task->getId() . '/subtasks/' . $this->subTask->getId() . '/contributions/save';
        $this->client->request('POST', $url, ['sub_task_complete_form' => ['contributions' => [
            ['membership' => $otherMembership->getId(), 'timeSpent' => ['hours' => '1', 'minutes' => '0']],
        ]]]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->times($this->reload()));
    }

    public function testSaveKeepsTheSubTaskOpenEvenWhenTheMemberCanClose(): void
    {
        $this->memberMembership->setIsPilote(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $this->save([
            ['membership' => $this->memberMembership->getId(), 'timeSpent' => ['hours' => '2', 'minutes' => '0']],
        ], withDoneBy: true);

        self::assertResponseRedirects($this->showUrl());
        $subTask = $this->reload();
        self::assertSame('open', $subTask->getStatus());
        self::assertFalse($subTask->isDone());
        self::assertSame(['julien@example.test' => '2.00'], $this->times($subTask));
    }

    public function testMemberWhoIsNotPilotSavesTimeButCannotCloseAGlider(): void
    {
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());

        self::assertCount(1, $crawler->filter('#time-spent button:contains("Enregistrer le temps")'));
        self::assertCount(0, $crawler->filter('#time-spent button[formaction]'));
        self::assertCount(0, $crawler->filter('#time-spent select[name$="[doneBy]"]'));
    }

    public function testManagerChoosesWhoValidates(): void
    {
        $this->memberMembership->setIsManager(true)->setIsPilote(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());

        self::assertCount(1, $crawler->filter('#time-spent .tarmac-time-close:not(.d-none) select[name$="[doneBy]"]'));
        self::assertCount(1, $crawler->filter('#time-spent button[formaction$="/complete"]'));
    }

    public function testInspectorWhoIsNotPilotClosesAGliderInTheNameOfAPilot(): void
    {
        $this->memberMembership->setIsInspector(true);
        $this->teammateMembership->setIsPilote(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', $this->showUrl());
        $choices = $crawler->filter('#time-spent .tarmac-time-close:not(.d-none) select[name$="[doneBy]"] option');
        self::assertSame([(string) $this->teammate->getId()], $choices->extract(['value']));

        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        $this->client->request('POST', $form->getUri(), $form->getPhpValues());

        self::assertResponseRedirects();
        $subTask = $this->reload();
        self::assertTrue($subTask->isDone());
        self::assertSame($this->teammate->getId(), $subTask->getDoneBy()->getId());
    }

    public function testInspectorWhoIsNotPilotChoosesWhoValidatesInBulkClose(): void
    {
        $this->memberMembership->setIsInspector(true);
        $this->teammateMembership->setIsPilote(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', 'https://beauce.' . static::getContainer()->getParameter('domain') . '/tasks/' . $this->task->getId());
        $choices = $crawler->filter('#bulkCloseForm select[name$="[doneBy]"] option');

        self::assertSame([(string) $this->teammate->getId()], $choices->extract(['value']));
        self::assertCount(0, $crawler->filter('#bulkCloseForm div[style*="display: none"] select[name$="[doneBy]"]'));
    }

    public function testInspectorWhoIsPilotValidatesInHisOwnNameOnAGlider(): void
    {
        $this->memberMembership->setIsInspector(true)->setIsPilote(true);
        $this->teammateMembership->setIsPilote(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $this->assertValidatesInOwnName();
    }

    public function testInspectorValidatesInHisOwnNameOutsideAnAircraft(): void
    {
        $this->glider->setType(EquipmentType::FACILITY);
        $this->memberMembership->setIsInspector(true);
        $this->entityManager()->flush();
        $this->client->loginUser($this->member);

        $this->assertValidatesInOwnName();
    }

    /**
     * Le valideur reste caché et ne propose que la personne connectée, sur la sous-tâche comme dans la clôture en masse.
     */
    private function assertValidatesInOwnName(): void
    {
        $crawler = $this->client->request('GET', $this->showUrl());
        self::assertCount(1, $crawler->filter('#time-spent .tarmac-time-close.d-none'));
        self::assertSame(
            [(string) $this->member->getId()],
            $crawler->filter('#time-spent select[name$="[doneBy]"] option')->extract(['value']),
        );

        $crawler = $this->client->request('GET', 'https://beauce.' . static::getContainer()->getParameter('domain') . '/tasks/' . $this->task->getId());
        self::assertCount(1, $crawler->filter('#bulkCloseForm div[style*="display: none"] select[name$="[doneBy]"]'));
        self::assertSame(
            [(string) $this->member->getId()],
            $crawler->filter('#bulkCloseForm select[name$="[doneBy]"] option')->extract(['value']),
        );
    }

    /**
     * Remet à 0 h la ligne qui porte 2 h, et laisse les autres telles quelles.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function zeroRowOfTwoHours(array $values, string $formName): array
    {
        foreach ($values[$formName]['contributions'] as $index => $row) {
            if ('2' === (string) $row['timeSpent']['hours']) {
                $values[$formName]['contributions'][$index]['timeSpent']['hours'] = '0';
            }
        }

        return $values;
    }

    /**
     * @return array{User, Membership}
     */
    private function join(string $email): array
    {
        $user = $this->createUser($email);
        $membership = new Membership();
        $this->club->addMembership($membership);
        $user->addMembership($membership);
        $this->entityManager()->persist($membership);
        $this->entityManager()->flush();

        return [$user, $membership];
    }

    private function contribute(Membership $membership, string $timeSpent): void
    {
        $this->subTask->addContribution((new Contribution())->setMembership($membership)->setTimeSpent($timeSpent));
        $this->entityManager()->flush();
    }

    /**
     * @param array<int, array{membership: int|string, timeSpent: array{hours: string, minutes: string}}> $rows
     */
    private function save(array $rows, bool $withDoneBy = false): void
    {
        $crawler = $this->client->request('GET', $this->showUrl());
        $form = $crawler->filter('form[action$="/contributions/save"]')->form();
        $values = $form->getPhpValues();
        // Le valideur part aussi avec « Enregistrer le temps » quand la personne peut clôturer
        self::assertSame($withDoneBy, isset($values[$form->getName()]['doneBy']));
        $values[$form->getName()]['contributions'] = $rows;
        $this->client->request('POST', $form->getUri(), $values);
    }

    private function reload(): SubTask
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(SubTask::class, $this->subTask->getId());
    }

    /**
     * @return array<string, string>
     */
    private function times(SubTask $subTask): array
    {
        $times = [];
        foreach ($subTask->getContributions() as $contribution) {
            $times[$contribution->getMembership()->getUser()->getEmail()] = number_format((float) $contribution->getTimeSpent(), 2, '.', '');
        }
        ksort($times);

        return $times;
    }

    private function showUrl(): string
    {
        return 'https://beauce.' . static::getContainer()->getParameter('domain')
            . '/tasks/' . $this->task->getId() . '/subtasks/' . $this->subTask->getId();
    }

    private function saveUrl(): string
    {
        return $this->showUrl() . '/contributions/save';
    }
}
