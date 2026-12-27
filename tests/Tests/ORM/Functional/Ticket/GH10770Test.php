<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Tools\SchemaValidator;
use Doctrine\Tests\OrmTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('GH10770')]
final class GH10770Test extends OrmTestCase
{
    public function testInvalidReferencedColumnIdentifiesEachAssociation(): void
    {
        $em        = $this->getTestEntityManager();
        $validator = new SchemaValidator($em);

        self::assertSame(
            [
                "[friends] The referenced column name 'user_id' has to be a primary key column on the target entity class '" . GH10770User::class . "'.",
                "[followers] The referenced column name 'user_id' has to be a primary key column on the target entity class '" . GH10770User::class . "'.",
            ],
            $validator->validateClass($em->getClassMetadata(GH10770User::class)),
        );
    }
}

#[ORM\Entity]
class GH10770User
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToMany(targetEntity: self::class)]
    #[ORM\JoinTable(name: 'friends')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'user_id')]
    #[ORM\InverseJoinColumn(name: 'friend_id', referencedColumnName: 'id')]
    public Collection $friends;

    #[ORM\ManyToMany(targetEntity: self::class)]
    #[ORM\JoinTable(name: 'followers')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id')]
    #[ORM\InverseJoinColumn(name: 'follower_id', referencedColumnName: 'user_id')]
    public Collection $followers;
}
