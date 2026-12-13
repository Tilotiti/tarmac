<?php

namespace App\Form;

use App\Entity\SubTask;
use App\Repository\MembershipRepository;
use App\Service\ClubResolver;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Le temps passé par chaque membre sur une sous-tâche ouverte, une ligne par membre.
 */
class ContributionListFormType extends AbstractType
{
    public function __construct(
        private readonly ClubResolver $clubResolver,
        private readonly MembershipRepository $membershipRepository,
        private readonly Security $security,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $club = $this->clubResolver->resolve();
        $user = $this->security->getUser();

        $builder->add('contributions', CollectionType::class, [
            'entry_type' => ContributionItemType::class,
            'entry_options' => [
                'club' => $club,
                'current_membership' => $user ? $this->membershipRepository->findOneBy(['user' => $user, 'club' => $club]) : null,
            ],
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'label' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SubTask::class,
        ]);
    }
}
