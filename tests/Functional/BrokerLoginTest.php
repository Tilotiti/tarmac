<?php

namespace App\Tests\Functional;

use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Security\Broker\Identity;
use App\Security\Broker\PassCodec;
use App\Security\Broker\Starter;
use App\Service\InvitationService;
use Symfony\Component\Clock\MockClock;

class BrokerLoginTest extends FunctionalTestCase
{
    private const string NONCE = '0123456789abcdef0123456789abcdef';

    public function testStartSendsTheBrowserToTheBroker(): void
    {
        $this->client->request('GET', $this->www('/connect/google'));

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://www.tarmac.test/connect/google/broker?', $location);
        self::assertStringContainsString('target='.urlencode('https://www.tarmac.test'), $location);
    }

    public function testLoginPageShowsBothButtons(): void
    {
        $this->client->request('GET', $this->www('/login'));

        self::assertSelectorTextContains('a[href="/connect/google"]', 'Continuer avec Google');
        self::assertSelectorTextContains('a[href="/connect/microsoft"]', 'Continuer avec Microsoft');
    }

    public function testLoginPageWithoutPublicKeyHidesTheButtons(): void
    {
        $this->client->disableReboot();
        static::getContainer()->set(PassCodec::class, new PassCodec(null, null, new MockClock()));

        $this->client->request('GET', $this->www('/login'));

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href^="/connect/"]');
    }

    public function testLoginButtonsKeepTheInvitation(): void
    {
        $this->client->request('GET', $this->www('/login?invitation=abc'));

        self::assertSelectorExists('a[href="/connect/google?invitation=abc"]');
        self::assertSelectorExists('a[href="/connect/microsoft?invitation=abc"]');
    }

    public function testConsumePageServesTheStimulusController(): void
    {
        $this->client->request('GET', $this->www('/connect/consume'));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[data-controller="broker-pass"] input[name="pass"]');
    }

    public function testPassLogsTheMemberIn(): void
    {
        $this->createUser('pilote@example.test');

        $this->consume($this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@example.test', true)));

        self::assertResponseRedirects($this->www('/clubs'));
        $this->client->request('GET', $this->www('/profile'));
        self::assertResponseIsSuccessful();
    }

    public function testReplayedPassIsRefused(): void
    {
        $this->createUser('pilote@example.test');
        $this->client->request('GET', $this->www('/connect/google'));
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $parameters);
        $pass = $this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@example.test', true))($parameters['nonce']);
        // Le même pass, deux fois de suite, dans la même session : le nonce sert une fois
        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $pass]);
        self::assertResponseRedirects($this->www('/clubs'));

        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $pass]);

        self::assertResponseRedirects($this->www('/login'));
    }

    public function testPassSignedForAnotherSessionIsRefused(): void
    {
        $this->createUser('pilote@example.test');
        $issue = $this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@example.test', true));

        // Un pass bien signé, pour la bonne origine, mais avec le nonce d'une autre session
        $this->consume(fn (string $nonce): string => $issue(bin2hex(random_bytes(16))));

        self::assertResponseRedirects($this->www('/login'));
        $this->assertLoggedOut();
    }

    public function testExpiredPassIsRefused(): void
    {
        $this->createUser('pilote@example.test');
        $this->client->disableReboot();
        $clock = new MockClock('-2 minutes');
        $codec = new PassCodec($_ENV['OAUTH_BROKER_PRIVATE_KEY'] ?? $_SERVER['OAUTH_BROKER_PRIVATE_KEY'], [$_ENV['OAUTH_BROKER_PUBLIC_KEYS'] ?? $_SERVER['OAUTH_BROKER_PUBLIC_KEYS']], $clock);

        $this->consume($this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@example.test', true), $codec));

        self::assertResponseRedirects($this->www('/login'));
        $this->assertLoggedOut();
    }

    public function testDisabledAccountIsRefused(): void
    {
        $user = $this->createUser('pilote@example.test');
        $user->setActive(false);
        $this->entityManager()->flush();

        $this->consume($this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@example.test', true)));

        self::assertResponseRedirects($this->www('/login'));
        $this->assertLoggedOut();
    }

    public function testUnknownAddressShowsTheMessage(): void
    {
        $this->consume($this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'inconnu@example.test', true)));

        self::assertResponseRedirects($this->www('/login'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Aucun compte Tarmac ne porte cette adresse');
    }

    public function testLoginFromAnInvitationReturnsToTheInvitation(): void
    {
        $this->createUser('pilote@example.test');
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $invitation = static::getContainer()->get(InvitationService::class)->createInvitation($club, ['email' => 'pilote@example.test']);
        $token = $invitation->getToken();

        $this->consume($this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@example.test', true)), '?invitation='.$token);

        self::assertResponseRedirects($this->www('/invitation/'.$token));
    }

    public function testPassDuringImpersonationLogsNobodyIn(): void
    {
        $admin = $this->createUser('admin@example.test', admin: true);
        $this->createUser('pilote@example.test');
        $this->createUser('autre@example.test');
        $this->client->disableReboot();
        $this->client->loginUser($admin);
        $this->client->request('GET', $this->www('/clubs?_switch_user=pilote@example.test'));
        // Un départ ouvert dans la session empruntée : /connect/google refuse un visiteur connecté
        $session = $this->client->getRequest()->getSession();
        $session->set(Starter::NONCE, self::NONCE);
        $session->set(Starter::MODE, 'login');
        $session->save();

        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $this->pass(new Identity(IdentityProvider::Google, 'google-sub', 'autre@example.test', true))(self::NONCE)]);

        $this->client->request('GET', $this->www('/profile'));
        self::assertSelectorNotExists('input[value="autre@example.test"]');
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'autre@example.test'])->getSubject(IdentityProvider::Google));
    }

    /** Démarre une connexion (le nonce va en session), puis poste le pass sur la page d'arrivée. */
    private function consume(string|\Closure $pass, string $query = ''): string
    {
        $this->client->request('GET', $this->www('/connect/google'.$query));
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $parameters);
        $pass = $pass instanceof \Closure ? $pass($parameters['nonce']) : $pass;
        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $pass]);

        return $pass;
    }

    private function pass(Identity $identity, ?PassCodec $codec = null): \Closure
    {
        return fn (string $nonce): string => ($codec ?? static::getContainer()->get(PassCodec::class))->issue($identity, 'https://www.tarmac.test', $nonce);
    }

    private function assertLoggedOut(): void
    {
        $this->client->request('GET', $this->www('/profile'));
        self::assertResponseRedirects();
    }
}
