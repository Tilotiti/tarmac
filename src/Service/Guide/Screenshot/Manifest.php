<?php

namespace App\Service\Guide\Screenshot;

use Symfony\Component\Yaml\Yaml;

/**
 * docs/guide/screenshots.yaml : quelles pages capturer, sous quel compte, dans quel fichier WebP (chemin sous docs/guide).
 */
final class Manifest
{
    /**
     * @param array<string, array{email: string, password: string}>                                                                                                                       $users
     * @param list<array{file: string, url: string, user: ?string, selector: ?string, highlight: ?string, wait: ?string, steps: list<array{click?: string, wait?: string, pause?: string}>}> $shots
     */
    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly array $users,
        private readonly array $shots,
    ) {
    }

    public static function load(string $file): self
    {
        $data = Yaml::parseFile($file);
        if (!\is_array($data)) {
            throw new \RuntimeException(sprintf('%s n\'est pas un tableau YAML.', $file));
        }

        $users = [];
        foreach ((array) ($data['users'] ?? []) as $name => $user) {
            if (!\is_array($user) || !isset($user['email'], $user['password'])) {
                throw new \RuntimeException(sprintf('Le compte « %s » demande un email et un mot de passe.', $name));
            }
            $users[(string) $name] = ['email' => self::text($user['email']), 'password' => self::text($user['password'])];
        }

        $shots = [];
        foreach ((array) ($data['shots'] ?? []) as $index => $shot) {
            if (!\is_array($shot) || !isset($shot['file'], $shot['url'])) {
                throw new \RuntimeException(sprintf('La capture n°%d demande un fichier et une adresse.', $index));
            }
            $file = self::text($shot['file']);
            if (1 !== preg_match('#^([a-z0-9-]+/)*images/[a-z0-9-]+\.webp$#', $file)) {
                throw new \RuntimeException(sprintf('Le fichier « %s » doit être un WebP d\'un dossier images/.', $file));
            }
            $user = isset($shot['user']) ? self::text($shot['user']) : null;
            if (null !== $user && !isset($users[$user])) {
                throw new \RuntimeException(sprintf('La capture « %s » nomme un compte inconnu : « %s ».', $file, $user));
            }
            $shots[] = [
                'file' => $file,
                'url' => self::text($shot['url']),
                'user' => $user,
                'selector' => isset($shot['selector']) ? self::text($shot['selector']) : null,
                'highlight' => isset($shot['highlight']) ? self::text($shot['highlight']) : null,
                'wait' => isset($shot['wait']) ? self::text($shot['wait']) : null,
                'steps' => self::steps($shot['steps'] ?? [], $file),
            ];
        }

        $viewport = \is_array($data['viewport'] ?? null) ? $data['viewport'] : [];

        return new self(
            \is_int($viewport['width'] ?? null) ? $viewport['width'] : 1440,
            \is_int($viewport['height'] ?? null) ? $viewport['height'] : 900,
            $users,
            $shots,
        );
    }

    /**
     * @return list<array{file: string, url: string, user: ?string, selector: ?string, highlight: ?string, wait: ?string, steps: list<array{click?: string, wait?: string, pause?: string}>}>
     */
    public function shots(?string $only = null): array
    {
        return array_values(array_filter(
            $this->shots,
            static fn (array $shot) => null === $only || '' === $only || str_contains($shot['file'], $only),
        ));
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : throw new \RuntimeException('screenshots.yaml porte une liste ou un tableau là où il attend une valeur.');
    }

    /**
     * Les gestes joués avant la capture : `click` un sélecteur CSS, `wait` un sélecteur, `pause` des secondes.
     *
     * @return list<array{click?: string, wait?: string, pause?: string}>
     */
    private static function steps(mixed $steps, string $file): array
    {
        $result = [];
        foreach ((array) $steps as $index => $step) {
            if (!\is_array($step) || 1 !== \count($step) || !\in_array(array_key_first($step), ['click', 'wait', 'pause'], true)) {
                throw new \RuntimeException(sprintf('Capture « %s » : le geste n°%d doit être {click: sélecteur}, {wait: sélecteur} ou {pause: secondes}.', $file, $index));
            }
            $result[] = [array_key_first($step) => self::text(reset($step))];
        }

        return $result;
    }
}
