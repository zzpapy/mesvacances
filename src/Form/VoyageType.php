<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Form;

use App\Entity\Voyage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;

class VoyageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom du voyage',
                'attr' => ['placeholder' => 'Ex. : Sicile en famille', 'maxlength' => 120],
            ])
            ->add('lieuNom', TextType::class, [
                'label' => 'Destination (facultatif)',
                'required' => false,
                'help' => 'Choisis un lieu dans la liste : sa carte ira sur la couverture du livre.',
                'attr' => [
                    'placeholder' => 'Ex. : Palerme',
                    'maxlength' => 160,
                    'autocomplete' => 'off',
                    'data-lieu-recherche' => '',
                ],
            ])
            ->add('lieuLat', HiddenType::class, [
                'mapped' => false,
                'required' => false,
                'attr' => ['data-lieu-lat' => ''],
            ])
            ->add('lieuLng', HiddenType::class, [
                'mapped' => false,
                'required' => false,
                'attr' => ['data-lieu-lng' => ''],
            ])
            ->add('dateDebut', DateType::class, [
                'label' => 'Départ',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('dateFin', DateType::class, [
                'label' => 'Retour',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('email', EmailType::class, [
                'label' => 'Ton e-mail',
                'mapped' => false,
                'help' => 'Tu y reçois ton lien de gestion, le lien à partager aux voyageurs et le QR code.',
                'constraints' => [
                    new NotBlank(message: 'Indique ton e-mail.'),
                    new Email(message: 'Cet e-mail ne semble pas valide.'),
                ],
                'attr' => ['placeholder' => 'Ex. : prenom.nom@gmail.com', 'maxlength' => 180, 'autocomplete' => 'email'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Voyage::class]);
    }
}
