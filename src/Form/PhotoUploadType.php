<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ClearableErrorsInterface;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Le formulaire contrôle seulement l'envoi entier (nombre de fichiers, légende). Chaque fichier est contrôlé
 * par PhotoImporter, et non par une contrainte All : un fichier refusé n'empêche pas d'enregistrer les autres.
 *
 * @extends AbstractType<array{photos: list<\Symfony\Component\HttpFoundation\File\UploadedFile>, caption: ?string}>
 */
class PhotoUploadType extends AbstractType
{
    public const int MAX_FILES = 10;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('photos', FileType::class, [
                'label' => 'Photos',
                'help' => 'JPEG, PNG ou WebP, 10 Mo au plus par photo, 10 photos au plus à la fois.',
                'multiple' => true,
                'mapped' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'constraints' => [
                    new Count(
                        min: 1,
                        max: self::MAX_FILES,
                        minMessage: 'Choisissez au moins une photo.',
                        maxMessage: 'Envoyez 10 photos au plus à la fois.',
                    ),
                ],
            ])
            ->add('caption', TextType::class, [
                'label' => 'Légende',
                'help' => 'Facultative, la même pour toutes les photos de cet envoi.',
                'required' => false,
                'attr' => ['maxlength' => 200],
                'constraints' => [new Length(max: 200, maxMessage: 'La légende compte 200 caractères au plus.')],
            ])
        ;

        // FileType note une erreur d'envoi de PHP (fichier partiel, dossier temporaire absent…) sur tout le champ,
        // et l'envoi entier serait refusé. On l'efface : PhotoImporter refuse ce fichier seul, avec son numéro.
        $builder->get('photos')->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            if ($form instanceof ClearableErrorsInterface) {
                $form->clearErrors();
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Le formulaire a expiré, réessayez.',
            'extra_fields_message' => 'Le formulaire est invalide.',
            'invalid_message' => 'Le formulaire est invalide.',
            // PHP jette tout le corps d'un envoi qui dépasse post_max_size : le formulaire arrive vide.
            'post_max_size_message' => 'L\'envoi dépasse la taille permise par le serveur ({{ max }}). Envoyez moins de photos à la fois.',
        ]);
    }
}
