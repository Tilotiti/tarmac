<?php

namespace App\Controller\Public;

use App\Controller\ExtendedController;
use App\Service\Guide\Folder;
use App\Service\Guide\Page;
use App\Service\Guide\Renderer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Le guide, sur www.{domaine}/guide, lisible sans session (docs/architecture/guide.md).
 */
#[Route('/guide', host: 'www.%domain%')]
class GuideController extends ExtendedController
{
    /**
     * Les ancres de l'ancien guide d'une seule page, et la page qui a repris chaque section.
     * Un lien déjà envoyé (« /guide#plans ») y mène encore : l'accueil lit l'ancre en JavaScript.
     */
    public const ANCHORS = [
        'intro' => 'prise-en-main/a-quoi-sert-tarmac',
        'creer-club' => 'prise-en-main/creer-votre-club',
        'roles' => 'prise-en-main/roles',
        'premier-pas' => 'prise-en-main/premiers-pas',
        'materiels' => 'materiel/vos-materiels',
        'plans' => 'entretien/plans',
        'application' => 'entretien/appliquer-un-plan',
        'taches' => 'entretien/taches',
        'anomalies' => 'entretien/anomalies',
        'contribuer' => 'entretien/contribuer',
        'terminer' => 'entretien/terminer',
        'inspection' => 'entretien/inspection',
        'carnet' => 'carnet',
        'achats' => 'achats',
        'membres' => 'club/membres',
        'specialisations' => 'club/specialisations',
        'faq' => 'questions-frequentes',
    ];

    public function __construct(
        private readonly Folder $folder,
        private readonly Renderer $renderer,
    ) {
    }

    #[Route('', name: 'public_guide', methods: ['GET'])]
    public function index(): Response
    {
        $tree = $this->folder->tree();

        $anchors = [];
        foreach (self::ANCHORS as $anchor => $id) {
            if (null !== $page = $this->folder->findById($id)) {
                $anchors[$anchor] = $this->generateUrl('public_guide_page', ['path' => $page->urlPath]);
            }
        }

        return $this->render('public/guide/index.html.twig', [
            'tree' => $tree,
            'page' => $tree,
            'rendered' => $this->renderer->render($tree),
            'anchors' => $anchors,
        ]);
    }

    /**
     * Une capture du guide. Déclarée avant public_guide_page, dont le chemin prend tout.
     */
    #[Route('/images/{path}', name: 'public_guide_image', requirements: ['path' => '.+\.webp'], methods: ['GET'])]
    public function image(string $path): BinaryFileResponse
    {
        $file = $this->folder->image($path) ?? throw $this->createNotFoundException();

        $response = new BinaryFileResponse($file, headers: ['Content-Type' => 'image/webp'], autoEtag: true, autoLastModified: true);
        // L'adresse porte l'empreinte du fichier (ImageListener) : une version ne change jamais.
        $response->setMaxAge(31536000);
        $response->setPublic();
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    #[Route('/{path}', name: 'public_guide_page', requirements: ['path' => '.+'], methods: ['GET'])]
    public function page(string $path): Response
    {
        // L'accueil a sa route : « /guide// » n'en est pas une seconde adresse.
        if ('' === $path = trim($path, '/')) {
            throw $this->createNotFoundException();
        }

        $page = $this->folder->find($path);
        if (null === $page) {
            // Un lien écrit avec le nom du fichier mène encore à la page, sous son slug.
            $byId = $this->folder->findById($path);
            if (null === $byId || $byId->urlPath === $path) {
                throw $this->createNotFoundException();
            }

            return $this->redirectToRoute('public_guide_page', ['path' => $byId->urlPath], Response::HTTP_MOVED_PERMANENTLY);
        }

        $tree = $this->folder->tree();
        $pages = $tree->pages();
        $position = array_find_key($pages, static fn (Page $other): bool => $other->id === $page->id);

        return $this->render('public/guide/page.html.twig', [
            'tree' => $tree,
            'page' => $page,
            'breadcrumb' => $this->folder->breadcrumb($page),
            'rendered' => $this->renderer->render($page),
            'previous' => null !== $position ? ($pages[$position - 1] ?? null) : null,
            'next' => null !== $position ? ($pages[$position + 1] ?? null) : null,
        ]);
    }
}
