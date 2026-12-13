<?php

namespace App\Controller\Public;

use App\Controller\ExtendedController;
use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Repository\InvitationRepository;
use App\Repository\UserRepository;
use App\Security\Broker\InvalidPassException;
use App\Security\Broker\Origins;
use App\Security\Broker\PassCodec;
use App\Security\Broker\Starter;
use App\Service\User\UserManager;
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
        private readonly UserRepository $users,
        private readonly UserManager $userManager,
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

    /** « Relier » dans le profil : le retour passe par consume(), en mode link, sans changer de session. */
    #[Route('/profile/connect/{provider}', name: 'public_connect_link', requirements: ['provider' => 'google|microsoft'], methods: ['POST'])]
    public function link(IdentityProvider $provider, Request $request): Response
    {
        $this->denyDuringImpersonation();
        if (!$this->codec->canVerify()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('profile_link', $request->request->getString('_token'))) {
            return $this->redirectToRoute('public_profile_edit');
        }

        return $this->starter->start($request, $provider, 'link');
    }

    #[Route('/profile/disconnect/{provider}', name: 'public_connect_unlink', requirements: ['provider' => 'google|microsoft'], methods: ['POST'])]
    public function unlink(IdentityProvider $provider, Request $request): Response
    {
        $this->denyDuringImpersonation();
        if ($this->isCsrfTokenValid('profile_unlink', $request->request->getString('_token'))) {
            $this->userManager->unlink($this->getUser(), $provider);
            $this->addFlash('success', 'accountUnlinked');
        }

        return $this->redirectToRoute('public_profile_edit');
    }

    /**
     * La page d'arrivée : le pass est dans le fragment, que seul le navigateur lit. Le contrôleur Stimulus le poste
     * ici même. Un POST en mode login ou invitation n'atteint pas cette méthode : BrokerAuthenticator répond.
     */
    #[Route('/connect/consume', name: 'public_connect_consume', methods: ['GET', 'POST'])]
    public function consume(Request $request): Response
    {
        $session = $request->getSession();
        $linking = 'link' === $session->get(Starter::MODE) && $this->getUser() instanceof User;

        if ('provider' === $request->query->get('error')) {
            $session->remove(Starter::NONCE);
            $session->remove(Starter::MODE);
            $this->addFlash('danger', 'socialLoginFailed');

            return $this->redirectToRoute($linking ? 'public_profile_edit' : 'public_login');
        }

        if ($request->isMethod('POST')) {
            if ($linking) {
                return $this->linkWithPass($request);
            }
            $this->addFlash('danger', 'socialPassExpired');

            return $this->redirectToRoute('public_login');
        }

        return $this->render('public/security/consume.html.twig');
    }

    /** Le retour d'un « Relier » : même contrôle du pass que la connexion, puis le lien, si le compte n'a pas déjà ce fournisseur et si aucun autre compte ne porte cette identité. */
    private function linkWithPass(Request $request): Response
    {
        $session = $request->getSession();
        $nonce = $session->remove(Starter::NONCE);
        $session->remove(Starter::MODE);
        $this->denyDuringImpersonation();

        try {
            $pass = $this->codec->verify($request->request->getString('pass'), Origins::of($request));
        } catch (InvalidPassException) {
            $pass = null;
        }
        if (null === $pass || !\is_string($nonce) || !hash_equals($nonce, $pass->nonce)) {
            $this->addFlash('danger', 'socialPassExpired');

            return $this->redirectToRoute('public_profile_edit');
        }

        $user = $this->getUser();
        $identity = $pass->identity;
        // Un lien par fournisseur : un nouveau ne remplace jamais l'ancien sans « Retirer »
        if (null !== $user->getSubject($identity->provider)) {
            $this->addFlash('danger', 'socialAccountAlreadyLinked');

            return $this->redirectToRoute('public_profile_edit');
        }
        $holder = $this->users->findOneBy([$identity->provider->value.'Subject' => $identity->subject]);
        if (null !== $holder && $holder !== $user) {
            $this->addFlash('danger', 'socialAccountLinkedElsewhere');

            return $this->redirectToRoute('public_profile_edit');
        }

        $this->userManager->link($user, $identity->provider, $identity->subject);
        $this->addFlash('success', 'accountLinked');

        return $this->redirectToRoute('public_profile_edit');
    }

    /** Pendant « Se connecter comme », l'administrateur ne touche pas aux comptes reliés du membre. */
    private function denyDuringImpersonation(): void
    {
        if ($this->isGranted('IS_IMPERSONATOR')) {
            throw $this->createAccessDeniedException();
        }
    }
}
