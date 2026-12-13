<?php

namespace App\Tests\Service;

use App\Entity\Club;
use App\Repository\ClubRepository;
use App\Service\ClubResolver;
use App\Service\SubdomainService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * ClubResolver::assertCurrent() : un objet d'un club n'existe que sur le sous-domaine de ce club (#71).
 */
class ClubResolverTest extends TestCase
{
    public function testOtherClubIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->resolverOn($this->club(1, 'beauce'))->assertCurrent($this->club(2, 'chartres'));
    }

    public function testSameClubPasses(): void
    {
        $this->resolverOn($this->club(1, 'beauce'))->assertCurrent($this->club(1, 'beauce'));

        $this->addToAssertionCount(1);
    }

    public function testWwwChecksNothing(): void
    {
        $subdomains = $this->createStub(SubdomainService::class);
        $subdomains->method('getCurrentRequest')->willReturn(new Request());
        $subdomains->method('isClubSubdomain')->willReturn(false);

        (new ClubResolver($this->createStub(ClubRepository::class), $subdomains))->assertCurrent($this->club(2, 'chartres'));

        $this->addToAssertionCount(1);
    }

    public function testConsoleWithoutRequestChecksNothing(): void
    {
        $subdomains = $this->createStub(SubdomainService::class);
        $subdomains->method('getCurrentRequest')->willReturn(null);

        (new ClubResolver($this->createStub(ClubRepository::class), $subdomains))->assertCurrent($this->club(2, 'chartres'));

        $this->addToAssertionCount(1);
    }

    private function resolverOn(Club $club): ClubResolver
    {
        $request = new Request();
        $request->attributes->set('_club', $club);
        $subdomains = $this->createStub(SubdomainService::class);
        $subdomains->method('getCurrentRequest')->willReturn($request);

        return new ClubResolver($this->createStub(ClubRepository::class), $subdomains);
    }

    private function club(int $id, string $subdomain): Club
    {
        $club = (new Club())->setSubdomain($subdomain);
        (new \ReflectionProperty(Club::class, 'id'))->setValue($club, $id);

        return $club;
    }
}
