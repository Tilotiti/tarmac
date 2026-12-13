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

    public function testSecondIdentityOfTheSameProviderIsRefused(): void
    {
        $user = $this->createUser('pilote@example.test');
        $this->client->loginUser($user);

        // L'écran n'offre pas ce cas : le lien se pose pendant le voyage vers le broker (autre onglet, POST
        // direct), puis un pass valide arrive pour un autre compte Google
        $this->link('google', new Identity(IdentityProvider::Google, 'autre-google-sub', 'autre@gmail.example', true), function () use ($user): void {
            $this->reload($user)->setSubject(IdentityProvider::Google, 'google-sub');
            $this->entityManager()->flush();
        });

        self::assertResponseRedirects($this->www('/profile'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Retirez ce lien');
        self::assertSame('google-sub', $this->reload($user)->getSubject(IdentityProvider::Google));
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
        // Mot de passe tiré au hasard : aucun secret écrit en dur dans le dépôt
        $password = 'Planeur-'.bin2hex(random_bytes(6));

        $crawler = $this->client->request('GET', $this->www('/profile'));
        self::assertSelectorNotExists('input[name$="[oldPassword]"]');
        $this->client->submit($crawler->selectButton('Choisir mon mot de passe')->form(), [
            'choose_password[plainPassword][first]' => $password,
            'choose_password[plainPassword][second]' => $password,
        ]);
        self::assertResponseRedirects($this->www('/profile'));

        $this->client->request('GET', $this->www('/logout'));
        $crawler = $this->client->request('GET', $this->www('/login'));
        $this->client->submit($crawler->selectButton('Se connecter')->form(), [
            '_username' => 'pilote@example.test',
            '_password' => $password,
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

    /** @param (\Closure(): void)|null $meanwhile ce qui se passe pendant le voyage vers le broker */
    private function link(string $provider, Identity $identity, ?\Closure $meanwhile = null): void
    {
        $crawler = $this->client->request('GET', $this->www('/profile'));
        $this->client->submit($crawler->filter('form[action$="/profile/connect/'.$provider.'"]')->form());
        if (null !== $meanwhile) {
            $meanwhile();
        }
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
