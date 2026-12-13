<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Un nouveau mot de passe et sa confirmation. Seul, il sert au compte qui n'en a pas encore (né d'une connexion
 * Google ou Microsoft). UserPasswordType y ajoute l'ancien mot de passe.
 */
class ChoosePasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'options' => [
                'attr' => [
                    'autocomplete' => 'new-password',
                    'class' => 'form-control',
                ],
            ],
            'first_options' => [
                'constraints' => [
                    new NotBlank(message: 'passwordRequired'),
                    new Length(
                        min: 6,
                        minMessage: 'passwordMinLength',
                        max: 4096,
                        maxMessage: 'valueTooLong',
                    ),
                ],
                'label' => 'newPassword',
            ],
            'second_options' => [
                'label' => 'confirmNewPassword',
            ],
            'invalid_message' => 'passwordMatch',
            'mapped' => false,
        ]);
    }
}
