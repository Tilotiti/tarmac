<?php

namespace App\Tests\Functional;

use App\Security\Broker\PassCodec;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2ClientInterface;
use League\OAuth2\Client\Provider\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Clock\MockClock;

class BrokerTest extends FunctionalTestCase
{
    private const string NONCE = '0123456789abcdef0123456789abcdef';

    public function testStartRedirectsToGoogleWithPkce(): void
    {
        $this->client->request('GET', $this->www('/connect/google/broker?target=https://www.tarmac.wip&nonce='.self::NONCE));

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://accounts.google.com/', $location);
        self::assertStringContainsString('code_challenge=', $location);
        self::assertStringContainsString('code_challenge_method=S256', $location);
        self::assertStringContainsString(urlencode($this->www('/connect/google/check')), $location);
    }

    public function testStartRedirectsToMicrosoft(): void
    {
        $this->client->request('GET', $this->www('/connect/microsoft/broker?target=http://tarmac.localhost:8041&nonce='.self::NONCE));

        self::assertResponseRedirects();
        self::assertStringStartsWith('https://login.microsoftonline.com/common/', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testUnknownOriginAnswers404(): void
    {
        $this->client->request('GET', $this->www('/connect/google/broker?target=https://evil.example&nonce='.self::NONCE));

        self::assertResponseStatusCodeSame(404);
    }

    public function testMalformedNonceAnswers404(): void
    {
        $this->client->request('GET', $this->www('/connect/google/broker?target=https://www.tarmac.wip&nonce=abc'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testCheckWithoutStartAnswers404(): void
    {
        $this->client->request('GET', $this->www('/connect/google/check?code=x&state=y'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testWithoutPrivateKeyAnswers404(): void
    {
        $this->client->disableReboot();
        static::getContainer()->set(PassCodec::class, new PassCodec(null, ['xiicHnQrrHRb5zN'], new MockClock()));

        $this->client->request('GET', $this->www('/connect/google/broker?target=https://www.tarmac.wip&nonce='.self::NONCE));

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnexpectedProviderErrorSendsTheMemberBack(): void
    {
        // Azure sans id_token : createResourceOwner() reçoit null et lève une TypeError
        $client = $this->createStub(OAuth2ClientInterface::class);
        $client->method('redirect')->willReturn(new RedirectResponse('https://accounts.google.com/o/oauth2/auth'));
        $client->method('getOAuth2Provider')->willReturn($this->createStub(AbstractProvider::class));
        $client->method('fetchUser')->willThrowException(new \TypeError('createResourceOwner(): Argument #1 must be of type array, null given'));
        $registry = $this->createStub(ClientRegistry::class);
        $registry->method('getClient')->willReturn($client);
        $this->client->disableReboot();
        static::getContainer()->set(ClientRegistry::class, $registry);

        $this->client->request('GET', $this->www('/connect/google/broker?target=https://www.tarmac.wip&nonce='.self::NONCE));
        $this->client->request('GET', $this->www('/connect/google/check?code=x&state=y'));

        self::assertResponseRedirects('https://www.tarmac.wip/connect/consume?error=provider');
    }
}
