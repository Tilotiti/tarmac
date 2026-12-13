<?php

namespace App\Controller\Public;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * La page Confidentialité, que Google et Microsoft demandent pour publier l'application, et le fichier qui prouve
 * à Microsoft que l'application « Tarmac » appartient au domaine. Rien ici ne lit l'utilisateur ni le club.
 */
#[Route(host: 'www.%domain%')]
class PrivacyController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'default::MICROSOFT_OAUTH_CLIENT_ID')]
        private readonly ?string $microsoftClientId,
    ) {
    }

    #[Route('/confidentialite', name: 'public_privacy', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('public/privacy/index.html.twig');
    }

    /** Microsoft le lit pour vérifier le domaine de l'éditeur (Entra, « Personnalisation et propriétés »). */
    #[Route('/.well-known/microsoft-identity-association.json', name: 'public_microsoft_identity', methods: ['GET'])]
    public function microsoftIdentity(): JsonResponse
    {
        if (null === $this->microsoftClientId || '' === $this->microsoftClientId) {
            throw $this->createNotFoundException();
        }

        return new JsonResponse(['associatedApplications' => [['applicationId' => $this->microsoftClientId]]]);
    }
}
