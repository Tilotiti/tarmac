<?php

namespace App\Controller\Public;

use App\Controller\ExtendedController;
use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Security\Broker\PassCodec;
use App\Security\Broker\Starter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Le côté demandeur : le départ vers le broker, et la page où le pass revient. Ces routes existent sur tout
 * environnement qui porte la clé publique du broker. La connexion elle-même est l'affaire de BrokerAuthenticator.
 */
#[Route('/connect', host: 'www.%domain%')]
class ConnectController extends ExtendedController
{
    public function __construct(
        private readonly PassCodec $codec,
        private readonly Starter $starter,
    ) {
    }

    #[Route('/{provider}', name: 'public_connect', requirements: ['provider' => 'google|microsoft'], methods: ['GET'])]
    public function connect(IdentityProvider $provider, Request $request): Response
    {
        if (!$this->codec->canVerify()) {
            throw $this->createNotFoundException();
        }
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('public_login', $request->query->has('invitation') ? ['invitation' => $request->query->getString('invitation')] : []);
        }

        $response = $this->starter->start($request, $provider);
        $invitation = $request->query->getString('invitation');
        if ('' !== $invitation && ctype_xdigit($invitation)) {
            $request->getSession()->set(Starter::RETURN_INVITATION, $invitation);
        } else {
            $request->getSession()->remove(Starter::RETURN_INVITATION);
        }

        return $response;
    }

    /**
     * La page d'arrivée : le pass est dans le fragment, que seul le navigateur lit. Le contrôleur Stimulus le poste
     * ici même. Un POST en mode login ou invitation n'atteint pas cette méthode : BrokerAuthenticator répond.
     */
    #[Route('/consume', name: 'public_connect_consume', methods: ['GET', 'POST'])]
    public function consume(Request $request): Response
    {
        if ('provider' === $request->query->get('error')) {
            $request->getSession()->remove(Starter::NONCE);
            $this->addFlash('danger', 'socialLoginFailed');

            return $this->redirectToRoute('public_login');
        }

        if ($request->isMethod('POST')) {
            $this->addFlash('danger', 'socialPassExpired');

            return $this->redirectToRoute('public_login');
        }

        return $this->render('public/security/consume.html.twig');
    }
}
