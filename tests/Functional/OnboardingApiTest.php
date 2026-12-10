<?php

namespace App\Tests\Functional;

use App\Entity\Aerodrome;

class OnboardingApiTest extends FunctionalTestCase
{
    public function testAerodromeSearchIsAccentInsensitive(): void
    {
        $aerodrome = (new Aerodrome())->setSourceId(1)->setName('Megève Altiport')->setMunicipality('Megève')->setIcaoCode('LFHM')->setLatitude(45.8)->setLongitude(6.6)->refreshSearchIndex();
        $this->entityManager()->persist($aerodrome);
        $this->entityManager()->flush();
        $this->client->loginUser($this->createUser('membre@example.test'));

        $this->client->request('GET', $this->www('/api/aerodromes?q=megeve'));

        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertCount(1, $data);
        $this->assertSame('Megève Altiport · LFHM', $data[0]['label']);
    }

    public function testSubdomainCheck(): void
    {
        $this->createClub('Existant', 'existant');

        $this->client->request('GET', $this->www('/creer-mon-club/sous-domaine?value=existant'));
        $this->assertFalse(json_decode((string) $this->client->getResponse()->getContent(), true)['available']);

        $this->client->request('GET', $this->www('/creer-mon-club/sous-domaine?value=admin'));
        $this->assertFalse(json_decode((string) $this->client->getResponse()->getContent(), true)['available']);

        $this->client->request('GET', $this->www('/creer-mon-club/sous-domaine?value=nouveau-club'));
        $this->assertTrue(json_decode((string) $this->client->getResponse()->getContent(), true)['available']);
    }

    public function testAerodromeSearchListsFrenchAerodromesFirstAndNamesForeignCountries(): void
    {
        $annemasse = (new Aerodrome())->setSourceId(3)->setName('Annemasse Montricher')->setMunicipality('Annemasse')->setIcaoCode('LFLI')->setLatitude(46.1)->setLongitude(6.2)->refreshSearchIndex();
        $montricher = (new Aerodrome())->setSourceId(4)->setName('Aaa Montricher Airfield')->setMunicipality('Montricher')->setCountry('CH')->setIcaoCode('LSTR')->setLatitude(46.5)->setLongitude(6.4)->refreshSearchIndex();
        $this->entityManager()->persist($annemasse);
        $this->entityManager()->persist($montricher);
        $this->entityManager()->flush();
        $this->client->loginUser($this->createUser('membre@example.test'));

        $this->client->request('GET', $this->www('/api/aerodromes?q=montricher'));

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(['LFLI', 'LSTR'], array_column($data, 'icaoCode'));
        $this->assertSame([null, 'Suisse'], array_column($data, 'country'));
    }

    public function testAerodromeSearchIgnoresHyphens(): void
    {
        $aerodrome = (new Aerodrome())->setSourceId(2)->setName('Bailleau-Armenonville')->setMunicipality('Bailleau-Armenonville')->setIcaoCode('LFFL')->setLatitude(48.5)->setLongitude(1.6)->refreshSearchIndex();
        $this->entityManager()->persist($aerodrome);
        $this->entityManager()->flush();
        $this->client->loginUser($this->createUser('membre2@example.test'));

        $this->client->request('GET', $this->www('/api/aerodromes?q=bailleau armenonville'));

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertCount(1, $data);
        $this->assertSame('Bailleau-Armenonville', $data[0]['name']);
        $this->assertSame('LFFL', $data[0]['icaoCode']);
    }

    public function testSubdomainCheckOffersJoinLinkWhenTakenByActiveClub(): void
    {
        $club = $this->createClub('Existant', 'existant');

        $this->client->request('GET', $this->www('/creer-mon-club/sous-domaine?value=existant'));

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertFalse($data['available']);
        $this->assertSame('/creer-mon-club/rejoindre/' . $club->getId(), $data['joinUrl']);
        $this->assertSame('Existant', $data['clubName']);
    }
}
