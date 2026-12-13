<?php

namespace App\Tests\Functional;

use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Security\Broker\Identity;
use App\Security\Broker\PassCodec;

class ProfileIdentityTest extends FunctionalTestCase
{
    public function testLinkWritesTheSubject(): void
    {
        $user = $this->createUser('pilote@example.test');
        $this->client->loginUser($user);

        $this->link('google', new Identity(IdentityProvider::Google, 'google-sub', 'autre@gmail.example', true));

        self::assertResponseRedirects($this->www('/profile'));
        self::assertSame('google-sub', $this->reload($user)->getSubject(IdentityProvider::Google));
    }

    public function testIdentityLinkedElsewhereIsRefused(): void
    {
        $other = $this->createUser('autre@example.test');
        $other->setSubject(IdentityProvider::Microsoft, 'ms-sub');
        $user = $this->createUser('pilote@example.test');
        $this->entityManager()->flush();
        $this->client->loginUser($user);

        $this->link('microsoft', new Identity(IdentityProvider::Microsoft, 'ms-sub', 'autre@example.test', true));

        self::assertResponseRedirects($this->www('/profile'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'déjà relié à un autre compte');
        self::assertNull($this->reload($user)->getSubject(IdentityProvider::Microsoft));
        self::assertSame('ms-sub', $this->reload($other)->getSubject(IdentityProvider::Microsoft));
    }

    public function testUnlinkClearsTheSubject(): void
    {
        $user = $this->createUser('pilote@example.test');
        $user->setSubject(IdentityProvider::Google, 'google-sub');
        $this->entityManager()->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', $this->www('/profile'));
        $this->client->submit($crawler->filter('form[action$="/profile/disconnect/google"]')->form());

        self::assertResponseRedirects($this->www('/profile'));
        self::assertNull($this->reload($user)->getSubject(IdentityProvider::Google));
    }

    public function testAccountWithoutPasswordChoosesOne(): void
    {
        $user = $this->createUser('pilote@example.test');
        $user->setPassword(null);
        $this->entityManager()->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', $this->www('/profile'));
        self::assertSelectorNotExists('input[name$="[oldPassword]"]');
        $this->client->submit($crawler->selectButton('Choisir mon mot de passe')->form(), [
            'choose_password[plainPassword][first]' => 'Planeur-Beauce-2026',
            'choose_password[plainPassword][second]' => 'Planeur-Beauce-2026',
        ]);
        self::assertResponseRedirects($this->www('/profile'));

        $this->client->request('GET', $this->www('/logout'));
        $crawler = $this->client->request('GET', $this->www('/login'));
        $this->client->submit($crawler->selectButton('Se connecter')->form(), [
            '_username' => 'pilote@example.test',
            '_password' => 'Planeur-Beauce-2026',
        ]);
        self::assertResponseRedirects($this->www('/clubs'));
    }

    public function testImpersonationNeitherLinksNorUnlinks(): void
    {
        $admin = $this->createUser('admin@example.test', admin: true);
        $user = $this->createUser('pilote@example.test');
        $user->setSubject(IdentityProvider::Google, 'google-sub');
        $this->entityManager()->flush();
        $this->client->loginUser($admin);
        $this->client->request('GET', $this->www('/clubs?_switch_user=pilote@example.test'));

        $crawler = $this->client->request('GET', $this->www('/profile'));
        self::assertSelectorNotExists('form[action$="/profile/disconnect/google"]');
        $this->client->request('POST', $this->www('/profile/connect/microsoft'));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->www('/profile/disconnect/google'));
        self::assertResponseStatusCodeSame(403);
        self::assertSame('google-sub', $this->reload($user)->getSubject(IdentityProvider::Google));
    }

    private function link(string $provider, Identity $identity): void
    {
        $crawler = $this->client->request('GET', $this->www('/profile'));
        $this->client->submit($crawler->filter('form[action$="/profile/connect/'.$provider.'"]')->form());
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $parameters);
        $pass = static::getContainer()->get(PassCodec::class)->issue($identity, 'https://www.tarmac.test', $parameters['nonce']);
        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $pass]);
    }

    private function reload(User $user): User
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(User::class)->find($user->getId());
    }
}
