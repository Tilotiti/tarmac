<?php

namespace App\Tests\Functional;

use App\Security\Broker\PassCodec;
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
}
