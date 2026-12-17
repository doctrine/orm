<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\OrmFunctionalTestCase;

class OneToManyOrphanRemovalSingleTableInheritanceTest extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(
            OrphanRemovalSttHolder::class,
            OrphanRemovalSttAnimal::class,
            OrphanRemovalSttMammal::class,
            OrphanRemovalSttDog::class,
            OrphanRemovalSttBird::class,
            OrphanRemovalSttNumberedBase::class,
            OrphanRemovalSttNumberedZero::class,
            OrphanRemovalSttNumberedOne::class,
        );
    }

    public function testReplacingTheCollectionRemovesSubclassInstancesOfTheTargetEntity(): void
    {
        $holder = new OrphanRemovalSttHolder();
        $mammal = new OrphanRemovalSttMammal();
        $dog    = new OrphanRemovalSttDog();
        $bird   = new OrphanRemovalSttBird();

        $mammal->holder = $holder;
        $dog->holder    = $holder;
        $bird->holder   = $holder;
        $holder->mammals->add($mammal);
        $holder->mammals->add($dog);
        $holder->birds->add($bird);

        $this->_em->persist($holder);
        $this->_em->persist($mammal);
        $this->_em->persist($dog);
        $this->_em->persist($bird);
        $this->_em->flush();
        $this->_em->clear();

        $holder = $this->_em->find(OrphanRemovalSttHolder::class, $holder->id);
        $holder->mammals->initialize();
        $holder->mammals = new ArrayCollection();
        $this->_em->flush();
        $this->_em->clear();

        self::assertSame(0, $this->countRows(OrphanRemovalSttMammal::class));
        self::assertSame(1, $this->countRows(OrphanRemovalSttBird::class));
    }

    public function testReplacingTheCollectionOfADiscriminatorValueZeroOnlyRemovesItsOwnInstances(): void
    {
        $holder = new OrphanRemovalSttHolder();
        $zero   = new OrphanRemovalSttNumberedZero();
        $one    = new OrphanRemovalSttNumberedOne();

        $zero->holder = $holder;
        $one->holder  = $holder;
        $holder->zeros->add($zero);
        $holder->ones->add($one);

        $this->_em->persist($holder);
        $this->_em->persist($zero);
        $this->_em->persist($one);
        $this->_em->flush();
        $this->_em->clear();

        $holder = $this->_em->find(OrphanRemovalSttHolder::class, $holder->id);
        $holder->zeros->initialize();
        $holder->zeros = new ArrayCollection();
        $this->_em->flush();
        $this->_em->clear();

        self::assertSame(0, $this->countRows(OrphanRemovalSttNumberedZero::class));
        self::assertSame(1, $this->countRows(OrphanRemovalSttNumberedOne::class));
    }

    /** @param class-string $class */
    private function countRows(string $class): int
    {
        return (int) $this->_em->createQuery('SELECT COUNT(e) FROM ' . $class . ' e')->getSingleScalarResult();
    }
}

#[ORM\Entity]
class OrphanRemovalSttHolder
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    /** @var Collection<int, OrphanRemovalSttMammal> */
    #[ORM\OneToMany(targetEntity: OrphanRemovalSttMammal::class, mappedBy: 'holder', orphanRemoval: true)]
    public Collection $mammals;

    /** @var Collection<int, OrphanRemovalSttBird> */
    #[ORM\OneToMany(targetEntity: OrphanRemovalSttBird::class, mappedBy: 'holder', orphanRemoval: true)]
    public Collection $birds;

    /** @var Collection<int, OrphanRemovalSttNumberedZero> */
    #[ORM\OneToMany(targetEntity: OrphanRemovalSttNumberedZero::class, mappedBy: 'holder', orphanRemoval: true)]
    public Collection $zeros;

    /** @var Collection<int, OrphanRemovalSttNumberedOne> */
    #[ORM\OneToMany(targetEntity: OrphanRemovalSttNumberedOne::class, mappedBy: 'holder', orphanRemoval: true)]
    public Collection $ones;

    public function __construct()
    {
        $this->mammals = new ArrayCollection();
        $this->birds   = new ArrayCollection();
        $this->zeros   = new ArrayCollection();
        $this->ones    = new ArrayCollection();
    }
}

#[ORM\Entity]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'type', type: 'string')]
#[ORM\DiscriminatorMap([
    'mammal' => OrphanRemovalSttMammal::class,
    'dog' => OrphanRemovalSttDog::class,
    'bird' => OrphanRemovalSttBird::class,
])]
abstract class OrphanRemovalSttAnimal
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;
}

#[ORM\Entity]
class OrphanRemovalSttMammal extends OrphanRemovalSttAnimal
{
    #[ORM\ManyToOne(inversedBy: 'mammals')]
    #[ORM\JoinColumn(name: 'holder_id')]
    public OrphanRemovalSttHolder|null $holder = null;
}

#[ORM\Entity]
class OrphanRemovalSttDog extends OrphanRemovalSttMammal
{
}

#[ORM\Entity]
class OrphanRemovalSttBird extends OrphanRemovalSttAnimal
{
    #[ORM\ManyToOne(inversedBy: 'birds')]
    #[ORM\JoinColumn(name: 'holder_id')]
    public OrphanRemovalSttHolder|null $holder = null;
}

#[ORM\Entity]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'type', type: Types::INTEGER)]
#[ORM\DiscriminatorMap([
    0 => OrphanRemovalSttNumberedZero::class,
    1 => OrphanRemovalSttNumberedOne::class,
])]
abstract class OrphanRemovalSttNumberedBase
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;
}

#[ORM\Entity]
class OrphanRemovalSttNumberedZero extends OrphanRemovalSttNumberedBase
{
    #[ORM\ManyToOne(inversedBy: 'zeros')]
    #[ORM\JoinColumn(name: 'holder_id')]
    public OrphanRemovalSttHolder|null $holder = null;
}

#[ORM\Entity]
class OrphanRemovalSttNumberedOne extends OrphanRemovalSttNumberedBase
{
    #[ORM\ManyToOne(inversedBy: 'ones')]
    #[ORM\JoinColumn(name: 'holder_id')]
    public OrphanRemovalSttHolder|null $holder = null;
}
