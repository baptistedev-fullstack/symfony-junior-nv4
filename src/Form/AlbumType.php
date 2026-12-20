<?php

namespace App\Form;

use App\Photo\Visibility;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Sans classe de données : le slug et la date sont donnés par le contrôleur, au constructeur d'Album.
 *
 * @extends AbstractType<array{title: ?string, visibility: ?Visibility}>
 */
class AlbumType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre',
                'attr' => ['maxlength' => 120],
                'constraints' => [
                    new NotBlank(message: 'Donnez un titre à l\'album.'),
                    new Length(max: 120, maxMessage: 'Le titre compte 120 caractères au plus.'),
                ],
            ])
            ->add('visibility', EnumType::class, [
                'label' => 'Visibilité',
                'class' => Visibility::class,
                'choice_label' => static fn (Visibility $visibility): string => $visibility->label(),
                'expanded' => true,
                'help' => 'Un album privé n\'est visible que par vous.',
                'constraints' => [new NotBlank(message: 'Choisissez la visibilité de l\'album.')],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Le formulaire a expiré, réessayez.',
            'extra_fields_message' => 'Le formulaire est invalide.',
            'invalid_message' => 'Le formulaire est invalide.',
        ]);
    }
}
