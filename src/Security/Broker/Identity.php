<?php

namespace App\Security\Broker;

use App\Entity\Enum\IdentityProvider;

/**
 * L'identité qu'un fournisseur garantit : son identifiant fixe (le `sub` d'OpenID Connect), l'adresse et le nom.
 * emailVerified dit si le fournisseur garantit que la personne détient l'adresse.
 */
final readonly class Identity
{
    /** Le tenant des comptes personnels Microsoft (Outlook, Hotmail) : Microsoft vérifie leur adresse. */
    public const string MICROSOFT_CONSUMER_TENANT = '9188040d-6c67-4c5b-b112-36a304b66dad';

    public function __construct(
        public IdentityProvider $provider,
        public string $subject,
        public ?string $email,
        public bool $emailVerified,
        public ?string $firstname = null,
        public ?string $lastname = null,
    ) {
        if ('' === $subject) {
            throw new \UnexpectedValueException('An identity needs a subject.');
        }
    }

    /** @param array<string, mixed> $claims the userinfo of Google */
    public static function fromGoogle(array $claims): self
    {
        return new self(
            IdentityProvider::Google,
            (string) ($claims['sub'] ?? ''),
            self::email($claims['email'] ?? null),
            true === ($claims['email_verified'] ?? false),
            self::text($claims['given_name'] ?? null),
            self::text($claims['family_name'] ?? null),
        );
    }

    /**
     * Microsoft garantit l'adresse d'un compte personnel, et celle d'un compte professionnel quand xms_edov est vrai.
     *
     * @param array<string, mixed> $claims the ID token claims of Microsoft
     */
    public static function fromMicrosoft(array $claims): self
    {
        $verified = true === ($claims['xms_edov'] ?? false) || 'true' === ($claims['xms_edov'] ?? null)
            || self::MICROSOFT_CONSUMER_TENANT === ($claims['tid'] ?? null);

        return new self(
            IdentityProvider::Microsoft,
            (string) ($claims['sub'] ?? ''),
            self::email($claims['email'] ?? null),
            $verified,
            self::text($claims['given_name'] ?? null),
            self::text($claims['family_name'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider->value,
            'subject' => $this->subject,
            'email' => $this->email,
            'emailVerified' => $this->emailVerified,
            'firstname' => $this->firstname,
            'lastname' => $this->lastname,
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \UnexpectedValueException
     */
    public static function fromArray(array $data): self
    {
        $provider = IdentityProvider::tryFrom((string) ($data['provider'] ?? ''));
        if (null === $provider || !\is_string($data['subject'] ?? null) || !\is_bool($data['emailVerified'] ?? null)) {
            throw new \UnexpectedValueException('The identity lacks a field.');
        }

        return new self($provider, $data['subject'], self::email($data['email'] ?? null), $data['emailVerified'], self::text($data['firstname'] ?? null), self::text($data['lastname'] ?? null));
    }

    private static function email(mixed $value): ?string
    {
        return \is_string($value) && '' !== $value ? mb_strtolower($value) : null;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && '' !== trim($value) ? trim($value) : null;
    }
}
