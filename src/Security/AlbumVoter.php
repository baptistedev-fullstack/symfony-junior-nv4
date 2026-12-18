<?php

namespace App\Security;

use App\Entity\Album;
use App\Photo\Visibility;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Un album public est visible par tous, un album privé seulement par le photographe.
 *
 * Les contrôleurs transforment un refus en 404 (#[IsGranted(..., statusCode: 404)]) : un visiteur ne doit pas
 * apprendre qu'un album privé existe.
 *
 * @extends Voter<string, Album>
 */
final class AlbumVoter extends Voter
{
    public const string VIEW = 'ALBUM_VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Album;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if (Visibility::Public === $subject->getVisibility()) {
            return true;
        }

        if (\in_array('ROLE_PHOTOGRAPHER', $token->getRoleNames(), true)) {
            return true;
        }

        $vote?->addReason('Album privé : seul le photographe le voit.');

        return false;
    }
}
