<?php

namespace App\Security\Broker;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le pass que le broker remet à l'origine qui a demandé une connexion : base64url(JSON).base64url(signature Ed25519).
 * Seul le broker détient la clé privée. Chaque environnement vérifie avec les clés publiques : aucun autre ne peut
 * signer une identité. Le JSON lie l'identité à une origine, à un nonce de session et à 60 secondes.
 *
 * Les clés sont en base64 standard. La vérification accepte toute clé publique de la liste : une rotation publie
 * la nouvelle clé publique, puis la nouvelle clé privée, puis retire l'ancienne clé publique.
 */
final class PassCodec
{
    public const int LIFETIME = 60;

    private readonly string $privateKey;

    /** @var list<string> */
    private readonly array $publicKeys;

    /** @param list<string>|null $publicKeys */
    public function __construct(
        #[Autowire(env: 'default::OAUTH_BROKER_PRIVATE_KEY')]
        #[\SensitiveParameter]
        ?string $privateKey,
        #[Autowire(env: 'csv:default::OAUTH_BROKER_PUBLIC_KEYS')]
        ?array $publicKeys,
        private readonly ClockInterface $clock,
    ) {
        $this->privateKey = $privateKey ?? '';
        $this->publicKeys = array_values(array_filter(array_map('trim', $publicKeys ?? []), static fn (string $key): bool => '' !== $key));
    }

    /** Cet environnement signe des pass : ses routes de broker répondent. */
    public function isBroker(): bool
    {
        return '' !== $this->privateKey;
    }

    /** Cet environnement sait vérifier un pass : la page de connexion montre les boutons. */
    public function canVerify(): bool
    {
        return [] !== $this->publicKeys;
    }

    public function issue(Identity $identity, string $origin, string $nonce): string
    {
        if (!$this->isBroker()) {
            throw new \LogicException('Only the broker, which holds OAUTH_BROKER_PRIVATE_KEY, issues passes.');
        }
        $payload = json_encode([
            'aud' => $origin,
            'nonce' => $nonce,
            'exp' => $this->clock->now()->getTimestamp() + self::LIFETIME,
            'identity' => $identity->toArray(),
        ], \JSON_THROW_ON_ERROR);
        $signature = sodium_crypto_sign_detached($payload, self::key($this->privateKey, \SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, 'OAUTH_BROKER_PRIVATE_KEY'));

        return self::encode($payload).'.'.self::encode($signature);
    }

    /** @throws InvalidPassException */
    public function verify(string $pass, string $origin): Pass
    {
        $parts = explode('.', $pass);
        if (2 !== \count($parts)) {
            throw new InvalidPassException('A pass has two segments.');
        }
        try {
            $payload = sodium_base642bin($parts[0], \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $signature = sodium_base642bin($parts[1], \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException $exception) {
            throw new InvalidPassException('A pass segment is not base64url.', previous: $exception);
        }
        if (\SODIUM_CRYPTO_SIGN_BYTES !== \strlen($signature) || !$this->signed($payload, $signature)) {
            throw new InvalidPassException('No listed public key signed this pass.');
        }

        try {
            $data = json_decode($payload, true, flags: \JSON_THROW_ON_ERROR);
            if (!\is_array($data) || !\is_string($data['aud'] ?? null) || !\is_string($data['nonce'] ?? null) || !\is_int($data['exp'] ?? null) || !\is_array($data['identity'] ?? null)) {
                throw new \UnexpectedValueException('The pass lacks a field.');
            }
            $identity = Identity::fromArray($data['identity']);
        } catch (\JsonException|\UnexpectedValueException $exception) {
            throw new InvalidPassException('The pass payload is malformed.', previous: $exception);
        }
        if ($data['aud'] !== $origin) {
            throw new InvalidPassException('The pass is meant for another origin.');
        }
        if ($this->clock->now()->getTimestamp() >= $data['exp']) {
            throw new InvalidPassException('The pass has expired.');
        }

        return new Pass($identity, $origin, $data['nonce']);
    }

    private function signed(string $payload, string $signature): bool
    {
        foreach ($this->publicKeys as $publicKey) {
            if (sodium_crypto_sign_verify_detached($signature, $payload, self::key($publicKey, \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, 'OAUTH_BROKER_PUBLIC_KEYS'))) {
                return true;
            }
        }

        return false;
    }

    /** @throws \LogicException pour une clé mal configurée : l'alerte d'erreur nomme la variable */
    private static function key(string $base64, int $length, string $variable): string
    {
        try {
            $key = sodium_base642bin(trim($base64), \SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (\SodiumException) {
            $key = '';
        }
        if ($length !== \strlen($key)) {
            throw new \LogicException(\sprintf('%s holds a key that is not %d bytes of standard base64.', $variable, $length));
        }

        return $key;
    }

    private static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
