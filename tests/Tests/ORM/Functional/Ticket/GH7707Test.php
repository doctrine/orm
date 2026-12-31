<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\OrmFunctionalTestCase;

final class GH7707Test extends OrmFunctionalTestCase
{
    public function testJoinedSubclassUsesNewOwnerIdentifierOnFirstFlush(): void
    {
        $this->createSchemaForModels(GH7707Owner::class, GH7707Detail::class, GH7707Special::class);

        $owner                = new GH7707Owner();
        $owner->detail        = new GH7707Special();
        $owner->detail->owner = $owner;

        $this->_em->persist($owner);
        $this->_em->flush();
        $this->_em->clear();

        self::assertNotNull($owner->id);
        $saved = $this->_em->find(GH7707Owner::class, $owner->id);
        self::assertNotNull($saved);
        self::assertInstanceOf(GH7707Special::class, $saved->detail);
        self::assertSame('custom', $saved->detail->extra);
        self::assertSame($saved, $saved->detail->owner);
    }
}

#[ORM\Entity]
class GH7707Owner
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    #[ORM\OneToOne(mappedBy: 'owner', targetEntity: GH7707Detail::class, cascade: ['persist'])]
    public GH7707Detail $detail;
}

#[ORM\Entity]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'dtype', type: 'string')]
#[ORM\DiscriminatorMap(['special' => GH7707Special::class])]
abstract class GH7707Detail
{
    #[ORM\Id]
    #[ORM\OneToOne(inversedBy: 'detail', targetEntity: GH7707Owner::class)]
    #[ORM\JoinColumn(name: 'id', referencedColumnName: 'id')]
    public GH7707Owner $owner;

    #[ORM\Column]
    public string $common = 'shared';
}

#[ORM\Entity]
class GH7707Special extends GH7707Detail
{
    #[ORM\Column]
    public string $extra = 'custom';
}
