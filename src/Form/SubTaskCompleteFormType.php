<?php

namespace App\Form;

use App\Entity\SubTask;
use App\Entity\User;
use App\Repository\MembershipRepository;
use App\Repository\UserRepository;
use App\Service\ClubResolver;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

class SubTaskCompleteFormType extends AbstractType
{
    public function __construct(
        private readonly ClubResolver $clubResolver,
        private readonly MembershipRepository $membershipRepository,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $club = $this->clubResolver->resolve();
        $user = $this->security->getUser();
        $currentMembership = $user && $club
            ? $this->membershipRepository->findOneBy(['user' => $user, 'club' => $club])
            : null;
        /** @var SubTask|null $subTask */
        $subTask = $options['subtask'];
        $requiresPilot = $subTask && $subTask->getTask()->getEquipment()->getType()->isAircraft();
        $choosesDoneBy = $this->choosesDoneBy($subTask);

        if ($options['with_done_by']) {
            $builder->add('doneBy', EntityType::class, [
                'class' => User::class,
                'data' => $options['initial_done_by'],
                'query_builder' => function (UserRepository $er) use ($club, $currentMembership, $choosesDoneBy, $requiresPilot, $user) {
                    $qb = $er->createQueryBuilder('u')
                        ->join('u.memberships', 'm')
                        ->where('m.club = :club')
                        ->setParameter('club', $club);

                    if ($choosesDoneBy && $user instanceof User) {
                        $qb->orderBy('CASE WHEN u.id = :doneBySortCurrentUser THEN 0 ELSE 1 END', 'ASC')
                            ->setParameter('doneBySortCurrentUser', $user->getId())
                            ->addOrderBy('u.lastname', 'ASC')
                            ->addOrderBy('u.firstname', 'ASC');
                    } else {
                        $qb->orderBy('u.lastname', 'ASC')
                            ->addOrderBy('u.firstname', 'ASC');
                    }

                    if ($requiresPilot) {
                        $qb->andWhere('m.isPilote = :true')
                            ->setParameter('true', true);
                    }

                    if (!$choosesDoneBy && $currentMembership) {
                        $qb->andWhere('u.id = :userId')
                            ->setParameter('userId', $currentMembership->getUser()->getId());
                    }

                    return $qb;
                },
                'choice_label' => fn (User $user) => $user->getMemberChoiceLabel(),
                'label' => 'whoDidTask',
                'required' => true,
                'attr' => [
                    'class' => 'member-select form-select',
                    'data-controller' => 'member-select',
                    'data-member-select-placeholder-value' => $this->translator->trans('searchMember'),
                ],
            ]);
        }

        $builder
            ->add('contributions', CollectionType::class, [
                'entry_type' => ContributionItemType::class,
                'entry_options' => [
                    'club' => $club,
                    'current_membership' => $currentMembership,
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'label' => 'contributions',
                'by_reference' => false,
                'prototype' => true,
                'prototype_name' => '__name__',
            ])
        ;
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['chooses_done_by'] = $this->choosesDoneBy($options['subtask']);
    }

    /**
     * Le Gestionnaire choisit le valideur. Le Qualifié le choisit seulement quand il ne peut pas valider lui-même :
     * sur un aéronef, s'il n'est pas pilote, il clôture au nom d'un pilote (SubTaskVoter::DO).
     * Les autres valident en leur propre nom. Décision de Thibault du 13/12/2026.
     */
    private function choosesDoneBy(?SubTask $subTask): bool
    {
        if ($this->security->isGranted('MANAGE')) {
            return true;
        }

        $isAircraft = $subTask && $subTask->getTask()->getEquipment()->getType()->isAircraft();

        return $isAircraft && $this->security->isGranted('INSPECT') && !$this->security->isGranted('PILOT');
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SubTask::class,
            'subtask' => null,
            'initial_done_by' => null,
            // Sans valideur : le même formulaire enregistre le temps sans clôturer la sous-tâche
            'with_done_by' => true,
        ]);
        $resolver->setAllowedTypes('with_done_by', 'bool');
        $resolver->setAllowedTypes('subtask', [SubTask::class, 'null']);
        $resolver->setAllowedTypes('initial_done_by', [User::class, 'null']);
    }
}
