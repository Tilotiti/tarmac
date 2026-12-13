<?php

namespace App\Service\Guide\Screenshot;

/**
 * Écrit « verified: AAAA-MM-JJ » dans l'en-tête de chaque page qui montre une capture reprise : le pied de la page dit
 * alors au lecteur quand ses écrans ont été vérifiés.
 */
final class VerifiedStamp
{
    /**
     * @param string       $directory docs/guide
     * @param list<string> $images    chemins sous $directory, par exemple entretien/images/taches-1.webp
     *
     * @return list<string> les pages mises à jour, sous $directory
     */
    public static function stamp(string $directory, array $images, \DateTimeInterface $date): array
    {
        $updated = [];
        foreach (self::pagesShowing($directory, $images) as $page) {
            $content = (string) file_get_contents($directory.'/'.$page);
            $stamped = self::withVerified($content, $date->format('Y-m-d'));
            if ($stamped !== $content) {
                file_put_contents($directory.'/'.$page, $stamped);
                $updated[] = $page;
            }
        }

        return $updated;
    }

    /**
     * @param list<string> $images chemins sous $directory
     *
     * @return list<string> les pages qui en montrent au moins une, sous $directory
     */
    public static function pagesShowing(string $directory, array $images): array
    {
        $pages = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }
            $page = substr($file->getPathname(), \strlen($directory) + 1);
            if ('md' === $file->getExtension() && 'README.md' !== $page && self::showsAny($page, (string) file_get_contents($file->getPathname()), $images)) {
                $pages[] = $page;
            }
        }
        sort($pages);

        return $pages;
    }

    /**
     * Une page lie ses images depuis son propre dossier (`images/x.webp`) ; l'index d'une catégorie aussi.
     *
     * @param list<string> $images
     */
    private static function showsAny(string $page, string $content, array $images): bool
    {
        foreach ($images as $image) {
            $relative = \dirname($image, 2) === \dirname($page) ? 'images/'.basename($image) : null;
            if (str_contains($content, '('.$image.')') || (null !== $relative && str_contains($content, '('.$relative.')'))) {
                return true;
            }
        }

        return false;
    }

    public static function withVerified(string $content, string $date): string
    {
        if (1 !== preg_match('/\A---\n(.*?)\n---\n/s', $content, $match)) {
            return $content;
        }
        $front = 1 === preg_match('/^verified:.*$/m', $match[1])
            ? (string) preg_replace('/^verified:.*$/m', 'verified: '.$date, $match[1])
            : $match[1]."\nverified: ".$date;

        return "---\n".$front."\n---\n".substr($content, \strlen($match[0]));
    }
}
