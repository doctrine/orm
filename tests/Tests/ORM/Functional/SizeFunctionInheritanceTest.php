<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\OrmFunctionalTestCase;

final class SizeFunctionInheritanceTest extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpEntitySchema([
            SizeInheritanceOwner::class,
            SizeStiPet::class,
            SizeStiDog::class,
            SizeStiCat::class,
            SizeStiPuppy::class,
            SizeJtiPet::class,
            SizeJtiDog::class,
            SizeJtiCat::class,
            SizeJtiPuppy::class,
            SizeIntPet::class,
            SizeIntDog::class,
            SizeIntCat::class,
        ]);
    }

    public function testSizeOfOneToManyToSingleTableSubclassCountsOnlyThatSubclass(): void
    {
        $owner = new SizeInheritanceOwner();
        $this->_em->persist($owner);

        foreach ([new SizeStiDog(), new SizeStiCat(), new SizeStiCat()] as $pet) {
            $pet->owner = $owner;
            $this->_em->persist($pet);
        }

        $this->_em->flush();
        $this->_em->clear();

        $row = $this->_em->createQuery(
            'SELECT SIZE(o.stiDogs) AS dogs, SIZE(o.stiCats) AS cats FROM ' . SizeInheritanceOwner::class . ' o WHERE o.id = :id',
        )->setParameter('id', $owner->id)->getSingleResult();

        self::assertSame(1, (int) $row['dogs']);
        self::assertSame(2, (int) $row['cats']);
    }

    public function testSizeOfOneToManyToJoinedSubclassCountsOnlyThatSubclass(): void
    {
        $owner = new SizeInheritanceOwner();
        $this->_em->persist($owner);

        foreach ([new SizeJtiDog(), new SizeJtiCat(), new SizeJtiCat()] as $pet) {
            $pet->owner = $owner;
            $this->_em->persist($pet);
        }

        $this->_em->flush();
        $this->_em->clear();

        $row = $this->_em->createQuery(
            'SELECT SIZE(o.jtiDogs) AS dogs, SIZE(o.jtiCats) AS cats FROM ' . SizeInheritanceOwner::class . ' o WHERE o.id = :id',
        )->setParameter('id', $owner->id)->getSingleResult();

        self::assertSame(1, (int) $row['dogs']);
        self::assertSame(2, (int) $row['cats']);
    }

    public function testSizeOfOneToManyToJoinedSubclassQuotesIdentifierColumns(): void
    {
        $quotedColumn = $this->_em->getConnection()->getDatabasePlatform()->quoteSingleIdentifier('PetId');

        $sql = $this->_em->createQuery(
            'SELECT SIZE(o.quotedJtiDogs) FROM ' . SizeInheritanceOwner::class . ' o',
        )->getSQL();

        self::assertIsString($sql);
        self::assertStringContainsString('.' . $quotedColumn . ' = s0_.' . $quotedColumn, $sql);
    }

    public function testSizeOfOneToManyToSingleTableIntermediateClassCountsItAndItsSubclasses(): void
    {
        $owner = new SizeInheritanceOwner();
        $this->_em->persist($owner);

        foreach ([new SizeStiDog(), new SizeStiPuppy(), new SizeStiPuppy(), new SizeStiCat()] as $pet) {
            $pet->owner = $owner;
            $this->_em->persist($pet);
        }

        $this->_em->flush();
        $this->_em->clear();

        $row = $this->_em->createQuery(
            'SELECT SIZE(o.stiDogs) AS dogs, SIZE(o.stiPuppies) AS puppies, SIZE(o.stiCats) AS cats FROM ' . SizeInheritanceOwner::class . ' o WHERE o.id = :id',
        )->setParameter('id', $owner->id)->getSingleResult();

        self::assertSame(3, (int) $row['dogs']);
        self::assertSame(2, (int) $row['puppies']);
        self::assertSame(1, (int) $row['cats']);
    }

    public function testSizeOfOneToManyToJoinedIntermediateClassCountsItAndItsSubclasses(): void
    {
        $owner = new SizeInheritanceOwner();
        $this->_em->persist($owner);

        foreach ([new SizeJtiDog(), new SizeJtiPuppy(), new SizeJtiPuppy(), new SizeJtiCat()] as $pet) {
            $pet->owner = $owner;
            $this->_em->persist($pet);
        }

        $this->_em->flush();
        $this->_em->clear();

        $row = $this->_em->createQuery(
            'SELECT SIZE(o.jtiDogs) AS dogs, SIZE(o.jtiPuppies) AS puppies, SIZE(o.jtiCats) AS cats FROM ' . SizeInheritanceOwner::class . ' o WHERE o.id = :id',
        )->setParameter('id', $owner->id)->getSingleResult();

        self::assertSame(3, (int) $row['dogs']);
        self::assertSame(2, (int) $row['puppies']);
        self::assertSame(1, (int) $row['cats']);
    }

    public function testSizeOfOneToManyToSingleTableSubclassWithIntegerDiscriminator(): void
    {
        $owner = new SizeInheritanceOwner();
        $this->_em->persist($owner);

        foreach ([new SizeIntDog(), new SizeIntCat(), new SizeIntCat()] as $pet) {
            $pet->owner = $owner;
            $this->_em->persist($pet);
        }

        $this->_em->flush();
        $this->_em->clear();

        $row = $this->_em->createQuery(
            'SELECT SIZE(o.intDogs) AS dogs, SIZE(o.intCats) AS cats FROM ' . SizeInheritanceOwner::class . ' o WHERE o.id = :id',
        )->setParameter('id', $owner->id)->getSingleResult();

        self::assertSame(1, (int) $row['dogs']);
        self::assertSame(2, (int) $row['cats']);
    }
}

#[ORM\Entity]
class SizeInheritanceOwner
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    /** @var Collection<int, SizeStiDog> */
    #[ORM\OneToMany(targetEntity: SizeStiDog::class, mappedBy: 'owner')]
    public Collection $stiDogs;

    /** @var Collection<int, SizeStiCat> */
    #[ORM\OneToMany(targetEntity: SizeStiCat::class, mappedBy: 'owner')]
    public Collection $stiCats;

    /** @var Collection<int, SizeStiPuppy> */
    #[ORM\OneToMany(targetEntity: SizeStiPuppy::class, mappedBy: 'owner')]
    public Collection $stiPuppies;

    /** @var Collection<int, SizeJtiDog> */
    #[ORM\OneToMany(targetEntity: SizeJtiDog::class, mappedBy: 'owner')]
    public Collection $jtiDogs;

    /** @var Collection<int, SizeJtiCat> */
    #[ORM\OneToMany(targetEntity: SizeJtiCat::class, mappedBy: 'owner')]
    public Collection $jtiCats;

    /** @var Collection<int, SizeJtiPuppy> */
    #[ORM\OneToMany(targetEntity: SizeJtiPuppy::class, mappedBy: 'owner')]
    public Collection $jtiPuppies;

    /** @var Collection<int, SizeQuotedJtiDog> */
    #[ORM\OneToMany(targetEntity: SizeQuotedJtiDog::class, mappedBy: 'owner')]
    public Collection $quotedJtiDogs;

    /** @var Collection<int, SizeIntDog> */
    #[ORM\OneToMany(targetEntity: SizeIntDog::class, mappedBy: 'owner')]
    public Collection $intDogs;

    /** @var Collection<int, SizeIntCat> */
    #[ORM\OneToMany(targetEntity: SizeIntCat::class, mappedBy: 'owner')]
    public Collection $intCats;

    public function __construct()
    {
        $this->stiDogs       = new ArrayCollection();
        $this->stiCats       = new ArrayCollection();
        $this->stiPuppies    = new ArrayCollection();
        $this->jtiDogs       = new ArrayCollection();
        $this->jtiCats       = new ArrayCollection();
        $this->jtiPuppies    = new ArrayCollection();
        $this->quotedJtiDogs = new ArrayCollection();
        $this->intDogs       = new ArrayCollection();
        $this->intCats       = new ArrayCollection();
    }
}

#[ORM\Entity]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string')]
#[ORM\DiscriminatorMap(['dog' => SizeStiDog::class, 'puppy' => SizeStiPuppy::class, 'cat' => SizeStiCat::class])]
abstract class SizeStiPet
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    #[ORM\ManyToOne]
    public SizeInheritanceOwner|null $owner = null;
}

#[ORM\Entity]
class SizeStiDog extends SizeStiPet
{
}

#[ORM\Entity]
class SizeStiCat extends SizeStiPet
{
}

#[ORM\Entity]
class SizeStiPuppy extends SizeStiDog
{
}

#[ORM\Entity]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string')]
#[ORM\DiscriminatorMap(['dog' => SizeJtiDog::class, 'puppy' => SizeJtiPuppy::class, 'cat' => SizeJtiCat::class])]
abstract class SizeJtiPet
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    #[ORM\ManyToOne]
    public SizeInheritanceOwner|null $owner = null;
}

#[ORM\Entity]
class SizeJtiDog extends SizeJtiPet
{
}

#[ORM\Entity]
class SizeJtiCat extends SizeJtiPet
{
}

#[ORM\Entity]
class SizeJtiPuppy extends SizeJtiDog
{
}

#[ORM\Entity]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'integer')]
#[ORM\DiscriminatorMap([1 => SizeIntDog::class, 2 => SizeIntCat::class])]
abstract class SizeIntPet
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    #[ORM\ManyToOne]
    public SizeInheritanceOwner|null $owner = null;
}

#[ORM\Entity]
class SizeIntDog extends SizeIntPet
{
}

#[ORM\Entity]
class SizeIntCat extends SizeIntPet
{
}

#[ORM\Entity]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string')]
#[ORM\DiscriminatorMap(['dog' => SizeQuotedJtiDog::class])]
abstract class SizeQuotedJtiPet
{
    #[ORM\Id]
    #[ORM\Column(name: '`PetId`')]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    #[ORM\ManyToOne(inversedBy: 'quotedJtiDogs')]
    public SizeInheritanceOwner|null $owner = null;
}

#[ORM\Entity]
class SizeQuotedJtiDog extends SizeQuotedJtiPet
{
}
