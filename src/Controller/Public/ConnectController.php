<?php

namespace App\Controller\Public;

use App\Controller\ExtendedController;
use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Repository\InvitationRepository;
use App\Security\Broker\PassCodec;
use App\Security\Broker\Starter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Le côté demandeur : le départ vers le broker, et la page où le pass revient. Ces routes existent sur tout
 * environnement qui porte la clé publique du broker. La connexion elle-même est l'affaire de BrokerAuthenticator.
 */
#[Route(host: 'www.%domain%')]
class ConnectController extends ExtendedController
{
    public function __construct(
        private readonly PassCodec $codec,
        private readonly Starter $starter,
        private readonly InvitationRepository $invitations,
    ) {
    }

    #[Route('/connect/{provider}', name: 'public_connect', requirements: ['provider' => 'google|microsoft'], methods: ['GET'])]
    public function connect(IdentityProvider $provider, Request $request): Response
    {
        if (!$this->codec->canVerify()) {
            throw $this->createNotFoundException();
        }
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('public_login', $request->query->has('invitation') ? ['invitation' => $request->query->getString('invitation')] : []);
        }

        $response = $this->starter->start($request, $provider);
        $request->getSession()->remove(Starter::INVITATION);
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
    /**
     * Le bouton Google ou Microsoft du formulaire d'inscription d'une invitation : le seul départ qui peut créer un
     * compte. Le compte créé prend l'adresse invitée ; une identité qui ouvre déjà un compte rejoint le club avec lui.
     */
    #[Route('/invitation/{token}/connect/{provider}', name: 'public_connect_invitation', requirements: ['provider' => 'google|microsoft'], methods: ['POST'])]
    public function invitation(string $token, IdentityProvider $provider, Request $request): Response
    {
        if (!$this->codec->canVerify()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('invitation_connect', $request->request->getString('_token'))) {
            return $this->redirectToRoute('public_invitation_accept', ['token' => $token]);
        }
        $invitation = $this->invitations->findValidByToken($token);
        if (null === $invitation) {
            $this->addFlash('danger', 'invitationInvalid');

            return $this->redirectToRoute('public_login');
        }
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('public_invitation_accept', ['token' => $token]);
        }

        $response = $this->starter->start($request, $provider, 'invitation');
        $request->getSession()->set(Starter::INVITATION, $invitation->getToken());
        $request->getSession()->remove(Starter::RETURN_INVITATION);

        return $response;
    }

    #[Route('/connect/consume', name: 'public_connect_consume', methods: ['GET', 'POST'])]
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
