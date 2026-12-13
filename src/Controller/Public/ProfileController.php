<?php

namespace App\Controller\Public;

use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Form\ChoosePasswordType;
use App\Form\ProfileType;
use App\Form\UserPasswordType;
use App\Service\User\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile', host: 'www.%domain%')]
#[IsGranted('ROLE_USER')]
class ProfileController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserManager $userManager,
    ) {
    }

    #[Route('', name: 'public_profile_edit')]
    public function edit(Request $request, UserPasswordHasherInterface $passwordHasher): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Vous devez être connecté pour accéder à cette page.');
        }

        $profileForm = $this->createForm(ProfileType::class, $user);
        // Un compte né d'une connexion Google ou Microsoft n'a pas d'ancien mot de passe à saisir
        $hasPassword = $user->hasPassword();
        $passwordForm = $this->createForm($hasPassword ? UserPasswordType::class : ChoosePasswordType::class);

        $profileForm->handleRequest($request);
        $passwordForm->handleRequest($request);

        // Handle profile form submission
        if ($profileForm->isSubmitted() && $profileForm->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'profileUpdated');
            return $this->redirectToRoute('public_profile_edit');
        }

        // Handle password form submission
        if ($passwordForm->isSubmitted() && $passwordForm->isValid()) {
            if ($hasPassword && !$passwordHasher->isPasswordValid($user, $passwordForm->get('oldPassword')->getData())) {
                $this->addFlash('danger', 'passwordIncorrect');
                return $this->redirectToRoute('public_profile_edit');
            }

            $plainPassword = $passwordForm->get('plainPassword')->getData();
            $this->userManager->choosePassword($user, $passwordHasher->hashPassword($user, $plainPassword));
            $this->addFlash('success', $hasPassword ? 'passwordChanged' : 'passwordChosen');
            return $this->redirectToRoute('public_profile_edit');
        }

        return $this->render('public/profile/edit.html.twig', [
            'profileForm' => $profileForm,
            'passwordForm' => $passwordForm,
            'hasPassword' => $hasPassword,
            'linkedProviders' => array_combine(
                array_map(static fn (IdentityProvider $provider): string => $provider->value, IdentityProvider::cases()),
                array_map(static fn (IdentityProvider $provider): bool => null !== $user->getSubject($provider), IdentityProvider::cases()),
            ),
        ]);
    }
}
