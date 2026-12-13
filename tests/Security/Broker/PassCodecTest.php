<?php

namespace App\Tests\Security\Broker;

use App\Entity\Enum\IdentityProvider;
use App\Security\Broker\Identity;
use App\Security\Broker\InvalidPassException;
use App\Security\Broker\PassCodec;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class PassCodecTest extends TestCase
{
    private const string ORIGIN = 'https://www.tarmac.wip';
    private const string NONCE = '0123456789abcdef0123456789abcdef';

    private MockClock $clock;
    private string $privateKey;
    private string $publicKey;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-13 12:00:00');
        $pair = sodium_crypto_sign_keypair();
        $this->privateKey = base64_encode(sodium_crypto_sign_secretkey($pair));
        $this->publicKey = base64_encode(sodium_crypto_sign_publickey($pair));
    }

    public function testIssuedPassVerifies(): void
    {
        $codec = $this->codec();

        $pass = $codec->verify($codec->issue($this->identity(), self::ORIGIN, self::NONCE), self::ORIGIN);

        self::assertSame(self::NONCE, $pass->nonce);
        self::assertSame('sub-1', $pass->identity->subject);
        self::assertSame(IdentityProvider::Google, $pass->identity->provider);
        self::assertTrue($pass->identity->emailVerified);
    }

    public function testPassForAnotherOriginIsRefused(): void
    {
        $codec = $this->codec();
        $pass = $codec->issue($this->identity(), self::ORIGIN, self::NONCE);

        $this->expectException(InvalidPassException::class);
        $codec->verify($pass, 'https://www.tarmac.center');
    }

    public function testExpiredPassIsRefused(): void
    {
        $codec = $this->codec();
        $pass = $codec->issue($this->identity(), self::ORIGIN, self::NONCE);
        $this->clock->sleep(PassCodec::LIFETIME + 1);

        $this->expectException(InvalidPassException::class);
        $codec->verify($pass, self::ORIGIN);
    }

    public function testTamperedPassIsRefused(): void
    {
        $codec = $this->codec();
        [$payload, $signature] = explode('.', $codec->issue($this->identity(), self::ORIGIN, self::NONCE));
        $forged = str_replace('sub-1', 'sub-2', sodium_base642bin($payload, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING));

        $this->expectException(InvalidPassException::class);
        $codec->verify(sodium_bin2base64($forged, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING).'.'.$signature, self::ORIGIN);
    }

    public function testUnknownKeyIsRefused(): void
    {
        $pass = $this->codec()->issue($this->identity(), self::ORIGIN, self::NONCE);
        $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));

        $this->expectException(InvalidPassException::class);
        (new PassCodec(null, [$other], $this->clock))->verify($pass, self::ORIGIN);
    }

    public function testMalformedPassIsRefused(): void
    {
        $this->expectException(InvalidPassException::class);
        $this->codec()->verify('not-a-pass', self::ORIGIN);
    }

    public function testOnlyTheBrokerIssues(): void
    {
        $codec = new PassCodec(null, [$this->publicKey], $this->clock);
        self::assertFalse($codec->isBroker());
        self::assertTrue($codec->canVerify());

        $this->expectException(\LogicException::class);
        $codec->issue($this->identity(), self::ORIGIN, self::NONCE);
    }

    private function codec(): PassCodec
    {
        return new PassCodec($this->privateKey, [$this->publicKey], $this->clock);
    }

    private function identity(): Identity
    {
        return new Identity(IdentityProvider::Google, 'sub-1', 'pilote@example.test', true, 'Paul', 'Pilote');
    }
}
