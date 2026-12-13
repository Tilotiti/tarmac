<?php

namespace App\EventListener\Membership;

use App\Entity\User;
use App\Service\ClubResolver;
use App\Service\Membership\MembershipManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Une page servie sur le sous-domaine d'un club note la visite du membre connecté. Pour un membre, le voteur du club
 * a déjà chargé les adhésions du club : trouver la sienne ne coûte pas de requête. Pour un administrateur, le voteur
 * répond sans les charger : la recherche coûte une requête par page.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
class VisitListener
{
    public function __construct(
        private readonly ClubResolver $clubResolver,
        private readonly Security $security,
        private readonly MembershipManager $membershipManager,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || $event->getResponse()->getStatusCode() >= 400) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        // Le club déjà résolu par la page : une page qui ne l'a pas demandé ne déclenche aucune recherche.
        $club = $this->clubResolver->getClub();
        $membership = $club?->getMembership($user);
        if (null === $membership) {
            return;
        }

        $this->membershipManager->markVisit($membership);
    }
}
