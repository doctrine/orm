<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Tools\SchemaValidator;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class GH6153Test extends OrmFunctionalTestCase
{
    /** @param class-string $entity */
    #[DataProvider('overlappingAssociations')]
    public function testSharedJoinColumnIsReported(string $entity, string $column, string $first, string $second): void
    {
        $metadata = $this->_em->getClassMetadata($entity);

        self::assertSame([
            "The join column '" . $column . "' is shared by associations '" . $entity . '#' . $first . "' and '" . $entity . '#' . $second . "'.",
        ], (new SchemaValidator($this->_em))->validateClass($metadata));
    }

    /** @return iterable<string, array{class-string, string, string, string}> */
    public static function overlappingAssociations(): iterable
    {
        yield 'composite foreign key' => [GH6153Person::class, 'region_id', 'region', 'city'];
        yield 'many-to-one and one-to-one' => [GH6153ToOne::class, 'region_id', 'first', 'second'];
        yield 'inherited association in the same table' => [GH6153SingleDuplicate::class, 'base_region_id', 'region', 'duplicateRegion'];
    }

    /** @param class-string $entity */
    #[DataProvider('validAssociations')]
    public function testJoinColumnNamesCanBeReusedInSeparateTablesOrSiblingClasses(string $entity): void
    {
        $metadata = $this->_em->getClassMetadata($entity);

        self::assertSame([], (new SchemaValidator($this->_em))->validateClass($metadata));
    }

    /** @return iterable<string, array{class-string}> */
    public static function validAssociations(): iterable
    {
        yield 'joined inheritance' => [GH6153JoinedChild::class];
        yield 'first single table sibling' => [GH6153SingleFirst::class];
        yield 'second single table sibling' => [GH6153SingleSecond::class];
        yield 'separate join tables and local columns' => [GH6153Collections::class];
    }

    public function testSeparateJoinColumnsPreserveANonNullAssociation(): void
    {
        $this->setUpEntitySchema([GH6153Region::class, GH6153City::class, GH6153ValidPerson::class]);

        try {
            $region         = new GH6153Region();
            $region->id     = 1;
            $person         = new GH6153ValidPerson();
            $person->id     = 1;
            $person->region = $region;

            $this->_em->persist($region);
            $this->_em->persist($person);
            $this->_em->flush();
            $this->_em->clear();

            $metadata = $this->_em->getClassMetadata(GH6153ValidPerson::class);
            self::assertSame([], (new SchemaValidator($this->_em))->validateClass($metadata));

            $loaded = $this->_em->find(GH6153ValidPerson::class, 1);
            self::assertNotNull($loaded);
            self::assertSame(1, $loaded->region->id);
            self::assertNull($loaded->city);
        } finally {
            $this->_em->getConnection()->executeStatement('DELETE FROM GH6153ValidPerson');
            $this->_em->getConnection()->executeStatement('DELETE FROM GH6153Region');
        }
    }
}

#[ORM\Entity]
class GH6153Region
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;
}

#[ORM\Entity]
class GH6153City
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $region;

    #[ORM\Id]
    #[ORM\Column]
    public int $sequence;
}

#[ORM\Entity]
class GH6153Person
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $region;

    #[ORM\ManyToOne(targetEntity: GH6153City::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'region_id')]
    #[ORM\JoinColumn(name: 'city_sequence', referencedColumnName: 'sequence')]
    public GH6153City|null $city = null;
}

#[ORM\Entity]
class GH6153ValidPerson
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $region;

    #[ORM\ManyToOne(targetEntity: GH6153City::class)]
    #[ORM\JoinColumn(name: 'city_region_id', referencedColumnName: 'region_id')]
    #[ORM\JoinColumn(name: 'city_sequence', referencedColumnName: 'sequence')]
    public GH6153City|null $city = null;
}

#[ORM\Entity]
class GH6153ToOne
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $first;

    #[ORM\OneToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $second;
}

#[ORM\Entity]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorMap(['child' => GH6153JoinedChild::class])]
abstract class GH6153JoinedParent
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $first;
}

#[ORM\Entity]
class GH6153JoinedChild extends GH6153JoinedParent
{
    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $second;
}

#[ORM\Entity]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorMap([
    'first'     => GH6153SingleFirst::class,
    'second'    => GH6153SingleSecond::class,
    'duplicate' => GH6153SingleDuplicate::class,
])]
abstract class GH6153SingleParent
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'base_region_id', referencedColumnName: 'id')]
    public GH6153Region $region;
}

#[ORM\Entity]
class GH6153SingleFirst extends GH6153SingleParent
{
    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $branchRegion;
}

#[ORM\Entity]
class GH6153SingleSecond extends GH6153SingleParent
{
    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $branchRegion;
}

#[ORM\Entity]
class GH6153SingleDuplicate extends GH6153SingleParent
{
    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'base_region_id', referencedColumnName: 'id')]
    public GH6153Region $duplicateRegion;
}

#[ORM\Entity]
class GH6153Collections
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    public GH6153Region $region;

    #[ORM\OneToOne(targetEntity: GH6153Region::class)]
    #[ORM\JoinColumn(name: 'other_region_id', referencedColumnName: 'id')]
    public GH6153Region $otherRegion;

    /** @var Collection<int, GH6153Region> */
    #[ORM\ManyToMany(targetEntity: GH6153Region::class)]
    #[ORM\JoinTable(name: 'gh6153_first_regions')]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    #[ORM\InverseJoinColumn(name: 'target_id', referencedColumnName: 'id')]
    public Collection $firstRegions;

    /** @var Collection<int, GH6153Region> */
    #[ORM\ManyToMany(targetEntity: GH6153Region::class)]
    #[ORM\JoinTable(name: 'gh6153_second_regions')]
    #[ORM\JoinColumn(name: 'region_id', referencedColumnName: 'id')]
    #[ORM\InverseJoinColumn(name: 'target_id', referencedColumnName: 'id')]
    public Collection $secondRegions;
}
