<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class InscriptionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'Ton e-mail',
                'constraints' => [
                    new NotBlank(message: 'Indique ton e-mail.'),
                    new Email(message: 'Cet e-mail ne semble pas valide.'),
                    new Length(max: 180),
                ],
                'attr' => ['placeholder' => 'Ex. : prenom.nom@gmail.com', 'maxlength' => 180, 'autocomplete' => 'email'],
            ])
            ->add('motDePasse', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les deux mots de passe ne sont pas identiques.',
                'first_options' => [
                    'label' => 'Mot de passe',
                    'attr' => ['placeholder' => '8 caractères minimum', 'autocomplete' => 'new-password'],
                ],
                'second_options' => [
                    'label' => 'Confirme le mot de passe',
                    'attr' => ['placeholder' => 'Le même mot de passe', 'autocomplete' => 'new-password'],
                ],
                'constraints' => [
                    new NotBlank(message: 'Choisis un mot de passe.'),
                    new Length(min: 8, minMessage: 'Le mot de passe doit faire au moins 8 caractères.', max: 4096),
                ],
            ]);
    }
}
