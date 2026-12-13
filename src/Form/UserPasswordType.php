<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Le changement de mot de passe : l'ancien, puis le nouveau et sa confirmation (ChoosePasswordType). */
class UserPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('oldPassword', PasswordType::class, [
            'label' => 'currentPassword',
            'mapped' => false,
            'priority' => 1,
            'attr' => [
                'autocomplete' => 'current-password',
                'class' => 'form-control',
            ],
            'constraints' => [
                new NotBlank(message: 'currentPasswordRequired'),
            ],
        ]);
    }

    public function getParent(): string
    {
        return ChoosePasswordType::class;
    }
}
