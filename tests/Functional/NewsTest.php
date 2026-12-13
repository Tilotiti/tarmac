<?php

namespace App\Tests\Functional;

use App\Entity\Membership;
use App\Entity\User;

/**
 * Les nouveautés lues dans tests/fixtures/news (config/services.yaml, when@test).
 */
class NewsTest extends FunctionalTestCase
{
    public function testListIsPublic(): void
    {
        $this->client->request('GET', $this->www('/news'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Un article de test');
        $this->assertSelectorTextContains('body', 'Une ligne de test.');
        $this->assertSelectorTextNotContains('body', 'Une entrée interne de test.');
    }

    public function testArticlePage(): void
    {
        $this->client->request('GET', $this->www('/news/2026-09-03-article'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Un article de test');
        $this->assertSelectorExists('.tarmac-news-body strong');
    }

    public function testUnknownOrNonArticleIs404(): void
    {
        foreach (['2026-01-01-ligne', '2026-10-01-interne', '2026-01-01-inconnu'] as $name) {
            $this->client->request('GET', $this->www('/news/'.$name));
            $this->assertResponseStatusCodeSame(404, $name);
        }
    }

    public function testVisitClearsDot(): void
    {
        $member = $this->memberOfClub();
        $member->setNewsReadAt(new \DateTimeImmutable('2026-09-01'));
        $this->entityManager()->flush();
        $this->client->loginUser($member);

        $this->client->request('GET', $this->club('/'));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.tarmac-news-dot');

        $this->client->request('GET', $this->www('/news'));
        $this->assertSelectorTextContains('.badge', 'Nouveau');

        $this->client->request('GET', $this->club('/'));
        $this->assertSelectorNotExists('.tarmac-news-dot');
    }

    public function testNeverReadLightsDot(): void
    {
        $member = $this->memberOfClub();
        $member->setNewsReadAt(null);
        $this->entityManager()->flush();
        $this->client->loginUser($member);

        $this->client->request('GET', $this->club('/'));
        $this->assertSelectorExists('.tarmac-news-dot');
    }

    public function testNoHeadwayLeft(): void
    {
        $this->client->loginUser($this->memberOfClub());

        $this->client->request('GET', $this->club('/'));
        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString('headwayapp', $this->client->getResponse()->getContent());
        $this->assertSelectorExists('a[href$="/news"]');
    }

    private function memberOfClub(): User
    {
        $member = $this->createUser('membre@example.test');
        $club = $this->createClub('Beauce', 'beauce');
        $membership = new Membership();
        $club->addMembership($membership);
        $member->addMembership($membership);
        $this->entityManager()->flush();

        return $member;
    }

    private function club(string $path): string
    {
        return 'https://beauce.'.static::getContainer()->getParameter('domain').$path;
    }
}
