<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\DbalTypes\Rot13Type;
use Doctrine\Tests\OrmFunctionalTestCase;

class OneToManyOrphanRemovalJoinedInheritanceCustomTypeTest extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::registerDbalType('rot13', Rot13Type::class);

        $this->createSchemaForModels(
            JoinedKidOwner::class,
            JoinedKid::class,
            JoinedBigKid::class,
        );
    }

    public function testReplacingTheCollectionConvertsTheOwnerIdentifierToItsDatabaseValue(): void
    {
        $owner = new JoinedKidOwner('abc');
        $kid   = new JoinedKid();
        $big   = new JoinedBigKid();

        $kid->owner = $owner;
        $big->owner = $owner;
        $owner->kids->add($kid);
        $owner->kids->add($big);

        $this->_em->persist($owner);
        $this->_em->flush();
        $this->_em->clear();

        $owner = $this->_em->find(JoinedKidOwner::class, 'abc');
        $owner->kids->initialize();
        $owner->kids = new ArrayCollection();
        $this->_em->flush();
        $this->_em->clear();

        self::assertSame(0, (int) $this->_em->createQuery('SELECT COUNT(k) FROM ' . JoinedKid::class . ' k')->getSingleScalarResult());
    }
}

#[ORM\Entity]
class JoinedKidOwner
{
    /** @var Collection<int, JoinedKid> */
    #[ORM\OneToMany(targetEntity: JoinedKid::class, mappedBy: 'owner', orphanRemoval: true, cascade: ['persist'])]
    public Collection $kids;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'rot13', length: 255)]
        public string $id,
    ) {
        $this->kids = new ArrayCollection();
    }
}

#[ORM\Entity]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'type', type: 'string')]
#[ORM\DiscriminatorMap(['kid' => JoinedKid::class, 'big' => JoinedBigKid::class])]
class JoinedKid
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    #[ORM\ManyToOne(inversedBy: 'kids')]
    #[ORM\JoinColumn(name: 'owner_id')]
    public JoinedKidOwner|null $owner = null;
}

#[ORM\Entity]
class JoinedBigKid extends JoinedKid
{
}
