<?php

namespace App\Tests\Service\Guide;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Chaque écran de l'app a sa page dans docs/guide : une route en GET dont le nom commence par club_ ou public_ figure
 * dans le champ `routes` d'une page, et aucune page ne nomme une route disparue. docs/guide/README.md, « La règle ».
 *
 * Un rapport, pas une barrière : une PR laisse le guide de côté (phpunit.dist.xml exclut le groupe) ; /guide le lance.
 */
#[Group('guide-coverage')]
final class RouteCoverageTest extends KernelTestCase
{
    private const GUIDE = __DIR__.'/../../../docs/guide';

    /** Les routes en GET qui ne sont pas un écran, et pourquoi. */
    private const EXCLUDED = [
        'club_member_logbook_pdf' => 'le carnet en PDF, téléchargé depuis le carnet',
        'club_plan_export' => 'un fichier Excel, téléchargé depuis le plan',
        'club_plan_import_template' => 'le modèle Excel d\'import, téléchargé depuis la liste des plans',
        'club_purchase_approve' => 'un geste sur la fiche de l\'achat, qui y revient',
        'club_purchase_cancel' => 'un geste sur la fiche de l\'achat, qui y revient',
        'club_purchase_mark_delivered' => 'un geste sur la fiche de l\'achat, qui y revient',
        'club_purchase_mark_reimbursed' => 'un geste sur la fiche de l\'achat, qui y revient',
        'club_purchase_revert_status' => 'un geste sur la fiche de l\'achat, qui y revient',
        'club_purchase_delete_bill_image' => 'un geste sur la fiche de l\'achat, qui y revient',
        'club_purchase_delete_request_image' => 'un geste sur la fiche de l\'achat, qui y revient',
        'club_subtask_contribution_remove' => 'un geste sur la sous-tâche, qui y revient',
        'club_subtask_delete_documentation' => 'un geste sur la sous-tâche, qui y revient',
        'club_task_delete_documentation' => 'un geste sur la tâche, qui y revient',
        'public_landing' => 'la page de présentation du site, pour qui ne connaît pas Tarmac',
        'public_design_lab' => 'la maquette des composants, pour l\'équipe',
        'public_logout' => 'la déconnexion, qui redirige',
        'public_connect' => 'le départ vers Google ou Microsoft, qui redirige',
        'public_connect_consume' => 'l\'attente au retour de Google ou Microsoft, qui redirige',
        'public_broker_start' => 'le broker de connexion, qui redirige vers le fournisseur',
        'public_broker_check' => 'le retour du fournisseur vers le broker, qui redirige',
        'public_microsoft_identity' => 'le fichier de vérification de domaine que lit Microsoft',
        'public_onboarding_subdomain_check' => 'une réponse JSON du formulaire de création de club',
        'public_onboarding_verify_confirm' => 'le lien de l\'e-mail de vérification, qui redirige',
        'public_guide' => 'le guide lui-même',
        'public_guide_page' => 'le guide lui-même',
        'public_guide_image' => 'une capture du guide',
        'public_news' => 'les nouveautés, qui ont leur propre page (docs/architecture/news.md)',
        'public_news_article' => 'les nouveautés, qui ont leur propre page (docs/architecture/news.md)',
    ];

    public function testEveryScreenHasAPage(): void
    {
        $missing = array_values(array_diff($this->screens(), $this->routesOfPages()));
        self::assertSame([], $missing, sprintf('Écrans sans page dans docs/guide (en-tête `routes`) : %s', implode(', ', $missing)));
    }

    public function testEveryPageNamesExistingRoutes(): void
    {
        $routes = array_keys(self::router()->getRouteCollection()->all());
        $unknown = array_values(array_diff($this->routesOfPages(), $routes));
        self::assertSame([], $unknown, sprintf('docs/guide nomme des routes qui n\'existent pas : %s', implode(', ', $unknown)));
    }

    public function testEveryExclusionIsStillARoute(): void
    {
        $routes = self::router()->getRouteCollection();
        foreach (array_keys(self::EXCLUDED) as $name) {
            self::assertNotNull($routes->get($name), sprintf('EXCLUDED nomme %s, qui n\'existe plus.', $name));
        }
    }

    /** @return list<string> */
    private function screens(): array
    {
        $screens = [];
        foreach (self::router()->getRouteCollection()->all() as $name => $route) {
            $methods = $route->getMethods();
            if (1 === preg_match('/^(club|public)_/', $name) && ([] === $methods || \in_array('GET', $methods, true)) && !\array_key_exists($name, self::EXCLUDED)) {
                $screens[] = $name;
            }
        }
        sort($screens);

        return $screens;
    }

    /** @return list<string> */
    private function routesOfPages(): array
    {
        $routes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::GUIDE, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || 'md' !== $file->getExtension()) {
                continue;
            }
            if (1 !== preg_match('/\A---\n(.*?)\n---\n/s', (string) file_get_contents($file->getPathname()), $match)) {
                continue;
            }
            $front = Yaml::parse($match[1]);
            foreach (\is_array($front) && \is_array($front['routes'] ?? null) ? $front['routes'] : [] as $route) {
                $routes[] = \is_string($route) ? $route : '';
            }
        }

        return array_values(array_unique($routes));
    }

    private static function router(): RouterInterface
    {
        self::bootKernel();

        return self::getContainer()->get(RouterInterface::class);
    }
}
