<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Doctrine\Tests\OrmFunctionalTestCase;

use function assert;

/** Tests PersistentCollection::get() on extra lazy collections that are indexed by the identifier. */
class ExtraLazyCollectionGetTest extends OrmFunctionalTestCase
{
    private int $ownerId;
    private int $otherOwnerId;
    private int $childId;
    private int $deletedChildId;
    private int $itemId;
    private int $specialItemId;
    private int $deletedItemId;
    private int $plainItemId;
    private int $deletedPlainItemId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(
            ExtraLazyGetOwner::class,
            ExtraLazyGetChild::class,
            ExtraLazyGetItem::class,
            ExtraLazyGetSpecialItem::class,
            ExtraLazyGetPlainItem::class,
        );

        $owner = new ExtraLazyGetOwner();
        $other = new ExtraLazyGetOwner();
        $child = new ExtraLazyGetChild($owner);

        $deadChild          = new ExtraLazyGetChild($owner);
        $deadChild->deleted = true;
        $item               = new ExtraLazyGetItem();
        $dead               = new ExtraLazyGetItem();
        $spec               = new ExtraLazyGetSpecialItem();

        $item->label   = 'item';
        $dead->label   = 'dead';
        $dead->deleted = true;
        $spec->label   = 'special';

        $plain              = new ExtraLazyGetPlainItem();
        $plainDead          = new ExtraLazyGetPlainItem();
        $plainDead->deleted = true;
        $owner->plainItems->add($plain);
        $owner->plainItems->add($plainDead);
        $this->_em->persist($plain);
        $this->_em->persist($plainDead);

        $owner->children->add($child);
        $owner->children->add($deadChild);
        $owner->items->add($item);
        $owner->items->add($dead);
        $owner->items->add($spec);

        foreach ([$owner, $other, $child, $deadChild, $item, $dead, $spec] as $entity) {
            $this->_em->persist($entity);
        }

        $this->_em->flush();

        $this->ownerId            = $owner->id;
        $this->otherOwnerId       = $other->id;
        $this->childId            = $child->id;
        $this->deletedChildId     = $deadChild->id;
        $this->itemId             = $item->id;
        $this->deletedItemId      = $dead->id;
        $this->plainItemId        = $plain->id;
        $this->deletedPlainItemId = $plainDead->id;
        $this->specialItemId      = $spec->id;

        $this->_em->clear();
    }

    public function testOneToManyUninitializedReferenceOfTheOwner(): void
    {
        $owner = $this->_em->find(ExtraLazyGetOwner::class, $this->ownerId);
        assert($owner instanceof ExtraLazyGetOwner);

        $reference = $this->_em->getReference(ExtraLazyGetChild::class, $this->childId);

        $child = $owner->children->get($this->childId);

        self::assertNotNull($child);
        self::assertSame($this->childId, $child->id);
        self::assertSame($reference, $child);
    }

    public function testOneToManyUninitializedReferenceOfAnotherOwner(): void
    {
        $other = $this->_em->find(ExtraLazyGetOwner::class, $this->otherOwnerId);
        assert($other instanceof ExtraLazyGetOwner);

        $this->_em->getReference(ExtraLazyGetChild::class, $this->childId);

        self::assertNull($other->children->get($this->childId));
    }

    public function testOneToManyAppliesSqlFilters(): void
    {
        $this->_em->getConfiguration()->addFilter('not_deleted', ExtraLazyGetNotDeletedFilter::class);
        $this->_em->getFilters()->enable('not_deleted');

        $owner = $this->_em->find(ExtraLazyGetOwner::class, $this->ownerId);
        assert($owner instanceof ExtraLazyGetOwner);

        self::assertNull($owner->children->get($this->deletedChildId));
        self::assertNotNull($owner->children->get($this->childId));
        self::assertFalse($owner->children->isInitialized());
    }

    public function testManyToManyUnidirectionalWithJoinedInheritance(): void
    {
        $owner = $this->_em->find(ExtraLazyGetOwner::class, $this->ownerId);
        assert($owner instanceof ExtraLazyGetOwner);

        $special = $owner->items->get($this->specialItemId);

        self::assertInstanceOf(ExtraLazyGetSpecialItem::class, $special);
        self::assertSame($this->specialItemId, $special->id);
        self::assertSame('extra', $special->extra);
        self::assertFalse($owner->items->isInitialized());

        $item = $owner->items->get($this->itemId);
        self::assertInstanceOf(ExtraLazyGetItem::class, $item);
        self::assertSame($this->itemId, $item->id);
    }

    public function testManyToManyUnidirectionalAppliesSqlFilters(): void
    {
        $this->_em->getConfiguration()->addFilter('not_deleted', ExtraLazyGetNotDeletedFilter::class);
        $this->_em->getFilters()->enable('not_deleted');

        $owner = $this->_em->find(ExtraLazyGetOwner::class, $this->ownerId);
        assert($owner instanceof ExtraLazyGetOwner);

        self::assertNull($owner->items->get($this->deletedItemId));
        self::assertNotNull($owner->items->get($this->itemId));
        self::assertNotNull($owner->items->get($this->specialItemId));
    }

    public function testManyToManyUnidirectionalWithoutInheritanceAppliesSqlFilters(): void
    {
        $this->_em->getConfiguration()->addFilter('not_deleted', ExtraLazyGetNotDeletedFilter::class);
        $this->_em->getFilters()->enable('not_deleted');

        $owner = $this->_em->find(ExtraLazyGetOwner::class, $this->ownerId);
        assert($owner instanceof ExtraLazyGetOwner);

        self::assertNull($owner->plainItems->get($this->deletedPlainItemId));
        self::assertNotNull($owner->plainItems->get($this->plainItemId));
    }

    public function testManyToManyUnidirectionalOfAnotherOwner(): void
    {
        $other = $this->_em->find(ExtraLazyGetOwner::class, $this->otherOwnerId);
        assert($other instanceof ExtraLazyGetOwner);

        self::assertNull($other->items->get($this->itemId));
        self::assertNull($other->items->get($this->specialItemId));
    }

    public function testManyToManyUnidirectionalIndexedByNonIdentifierFieldInitializesTheCollection(): void
    {
        $this->_em->getClassMetadata(ExtraLazyGetOwner::class)->associationMappings['items']->indexBy = 'label';
        $this->_em->getConfiguration()->addFilter('not_deleted', ExtraLazyGetNotDeletedFilter::class);
        $this->_em->getFilters()->enable('not_deleted');

        $owner = $this->_em->find(ExtraLazyGetOwner::class, $this->ownerId);
        assert($owner instanceof ExtraLazyGetOwner);

        $special = $owner->items->get('special');
        self::assertInstanceOf(ExtraLazyGetSpecialItem::class, $special);
        self::assertNull($owner->items->get('dead'));
    }
}

#[ORM\Entity]
class ExtraLazyGetOwner
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public int|null $id = null;

    /** @var Collection<int, ExtraLazyGetChild> */
    #[ORM\OneToMany(targetEntity: ExtraLazyGetChild::class, mappedBy: 'owner', fetch: 'EXTRA_LAZY', indexBy: 'id')]
    public Collection $children;

    /** @var Collection<int, ExtraLazyGetItem> */
    #[ORM\ManyToMany(targetEntity: ExtraLazyGetItem::class, fetch: 'EXTRA_LAZY', indexBy: 'id')]
    public Collection $items;

    /** @var Collection<int, ExtraLazyGetPlainItem> */
    #[ORM\ManyToMany(targetEntity: ExtraLazyGetPlainItem::class, fetch: 'EXTRA_LAZY', indexBy: 'id')]
    public Collection $plainItems;

    public function __construct()
    {
        $this->plainItems = new ArrayCollection();
        $this->children   = new ArrayCollection();
        $this->items      = new ArrayCollection();
    }
}

#[ORM\Entity]
class ExtraLazyGetChild
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public int|null $id = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $deleted = false;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: ExtraLazyGetOwner::class, inversedBy: 'children')]
        public ExtraLazyGetOwner $owner,
    ) {
    }
}

#[ORM\Entity]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string')]
#[ORM\DiscriminatorMap(['item' => ExtraLazyGetItem::class, 'special' => ExtraLazyGetSpecialItem::class])]
class ExtraLazyGetItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public int|null $id = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $deleted = false;

    #[ORM\Column(nullable: true)]
    public string|null $label = null;

    public function __construct()
    {
    }
}

#[ORM\Entity]
class ExtraLazyGetSpecialItem extends ExtraLazyGetItem
{
    #[ORM\Column]
    public string $extra = 'extra';
}

#[ORM\Entity]
class ExtraLazyGetPlainItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public int|null $id = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $deleted = false;
}

class ExtraLazyGetNotDeletedFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        if ($targetEntity->name !== ExtraLazyGetItem::class && $targetEntity->name !== ExtraLazyGetChild::class && $targetEntity->name !== ExtraLazyGetPlainItem::class) {
            return '';
        }

        return $targetTableAlias . '.deleted = ' . $this->getConnection()->quote('0');
    }
}
