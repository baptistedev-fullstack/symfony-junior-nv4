<?php

namespace App\Tests\Security;

use App\Entity\Album;
use App\Photo\Visibility;
use App\Security\AlbumVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class AlbumVoterTest extends TestCase
{
    #[DataProvider('matrix')]
    public function testMatrix(Visibility $visibility, ?string $role, bool $granted): void
    {
        $vote = new AlbumVoter()->vote($this->token($role), $this->album($visibility), [AlbumVoter::VIEW]);

        $this->assertSame($granted ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @return iterable<string, array{Visibility, ?string, bool}>
     */
    public static function matrix(): iterable
    {
        yield 'public, visiteur' => [Visibility::Public, null, true];
        yield 'public, photographe' => [Visibility::Public, 'ROLE_PHOTOGRAPHER', true];
        yield 'privé, visiteur' => [Visibility::Private, null, false];
        yield 'privé, photographe' => [Visibility::Private, 'ROLE_PHOTOGRAPHER', true];
        yield 'privé, autre rôle' => [Visibility::Private, 'ROLE_USER', false];
    }

    public function testOtherAttributesAndSubjectsAreIgnored(): void
    {
        $voter = new AlbumVoter();
        $token = $this->token('ROLE_PHOTOGRAPHER');

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $this->album(Visibility::Public), ['ALBUM_EDIT']));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, null, [AlbumVoter::VIEW]));
    }

    private function token(?string $role): TokenInterface
    {
        if (null === $role) {
            return new NullToken();
        }

        return new UsernamePasswordToken(new InMemoryUser('photographe', null, [$role]), 'main', [$role]);
    }

    private function album(Visibility $visibility): Album
    {
        return new Album('Famille', 'famille', $visibility, new DatePoint('2027-01-04 10:00 UTC'));
    }
}
