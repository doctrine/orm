<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\Models\Enums\Suit;
use Doctrine\Tests\OrmFunctionalTestCase;

use function array_keys;
use function sort;

final class GH4693Test extends OrmFunctionalTestCase
{
    private int $ownerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(
            GH4693Owner::class,
            GH4693Item::class,
            GH4693Tag::class,
            GH4693Event::class,
        );

        $owner = new GH4693Owner();

        foreach (['a', 'b', 'c'] as $code) {
            $item = new GH4693Item($code, $owner, label: $code === 'c' ? 'x' : null, suit: ['a' => Suit::Hearts, 'b' => Suit::Spades, 'c' => Suit::Clubs][$code]);
            $tag  = new GH4693Tag($code);
            $owner->items->set($code, $item);
            $owner->lazyItems->set($code, new GH4693Item($code, $owner, true));
            $owner->tags->set($code, $tag);
        }

        $owner->events->set('2025-01-02', new GH4693Event($owner, new DateTimeImmutable('2025-01-02')));

        $this->_em->persist($owner);
        $this->_em->flush();
        $this->_em->clear();

        $this->ownerId = $owner->id;
    }

    /** @return list<array-key> */
    private static function sortedKeys(Collection $collection): array
    {
        $keys = array_keys($collection->toArray());
        sort($keys);

        return $keys;
    }

    public function testIndexByUsesTheDatabaseValueOfAnObjectField(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);

        $matched = $owner->events->matching(Criteria::create());

        self::assertSame(['2025-01-02'], self::sortedKeys($matched));
        self::assertFalse($owner->events->isInitialized());
        self::assertSame(self::sortedKeys($owner->events), self::sortedKeys($matched));
    }

    public function testNullIndexValuesDoNotDropElements(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);

        $matched = $owner->itemsByLabel->matching(Criteria::create());

        self::assertCount(3, $matched);
        self::assertContains('x', $matched->getKeys());
    }

    public function testAnAssociationIndexKeepsTheKeysOfTheLoadedCollection(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);

        $matched = $owner->eventsByOwner->matching(Criteria::create());

        self::assertFalse($owner->eventsByOwner->isInitialized());
        self::assertSame(self::sortedKeys($owner->eventsByOwner), self::sortedKeys($matched));
    }

    public function testIndexByAnEnumUsesItsValue(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);

        $matched = $owner->itemsBySuit->matching(Criteria::create());

        self::assertSame(['C', 'H', 'S'], self::sortedKeys($matched));
        self::assertSame(self::sortedKeys($owner->itemsBySuit), self::sortedKeys($matched));
    }

    public function testOneToManyKeepsTheIndexOfMatchedElements(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);

        $criteria = Criteria::create()->where(Criteria::expr()->neq('code', 'b'));
        $matched  = $owner->items->matching($criteria);

        self::assertFalse($owner->items->isInitialized());
        self::assertSame(['a', 'c'], self::sortedKeys($matched));

        $owner->items->initialize();

        self::assertSame(['a', 'c'], self::sortedKeys($owner->items->matching($criteria)));
    }

    public function testUnflushedChangesDoNotChangeTheIndex(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);
        $item  = $this->_em->getRepository(GH4693Item::class)->findOneBy(['code' => 'b', 'owner' => $owner]);

        $item->code = 'a';

        $matched = $owner->items->matching(Criteria::create());

        self::assertFalse($owner->items->isInitialized());
        self::assertSame(['a', 'b', 'c'], self::sortedKeys($matched));
        self::assertSame($item, $matched['b']);
        self::assertSame(self::sortedKeys($owner->items), self::sortedKeys($matched));
    }

    public function testExtraLazyOneToManyKeepsTheIndexOfMatchedElements(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);

        $matched = $owner->lazyItems->matching(Criteria::create()->where(Criteria::expr()->neq('code', 'b')));

        self::assertSame(2, $matched->count());
        self::assertSame(['a', 'c'], self::sortedKeys($matched));
        self::assertFalse($owner->lazyItems->isInitialized());
    }

    public function testManyToManyKeepsTheIndexOfMatchedElements(): void
    {
        $owner = $this->_em->find(GH4693Owner::class, $this->ownerId);

        $criteria = Criteria::create()->where(Criteria::expr()->neq('code', 'b'));
        $matched  = $owner->tags->matching($criteria);

        self::assertFalse($owner->tags->isInitialized());
        self::assertSame(['a', 'c'], self::sortedKeys($matched));

        $owner->tags->initialize();

        self::assertSame(['a', 'c'], self::sortedKeys($owner->tags->matching($criteria)));
    }
}

#[ORM\Entity]
class GH4693Owner
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    /** @var Collection<string, GH4693Item> */
    #[ORM\OneToMany(targetEntity: GH4693Item::class, mappedBy: 'owner', indexBy: 'code', cascade: ['persist'])]
    public Collection $items;

    /** @var Collection<array-key, GH4693Item> */
    #[ORM\OneToMany(targetEntity: GH4693Item::class, mappedBy: 'owner', indexBy: 'label')]
    public Collection $itemsByLabel;

    /** @var Collection<string, GH4693Item> */
    #[ORM\OneToMany(targetEntity: GH4693Item::class, mappedBy: 'owner', indexBy: 'suit')]
    public Collection $itemsBySuit;

    /** @var Collection<int, GH4693Event> */
    #[ORM\OneToMany(targetEntity: GH4693Event::class, mappedBy: 'owner', indexBy: 'owner')]
    public Collection $eventsByOwner;

    /** @var Collection<string, GH4693Item> */
    #[ORM\OneToMany(targetEntity: GH4693Item::class, mappedBy: 'lazyOwner', indexBy: 'code', fetch: 'EXTRA_LAZY', cascade: ['persist'])]
    public Collection $lazyItems;

    /** @var Collection<string, GH4693Tag> */
    #[ORM\ManyToMany(targetEntity: GH4693Tag::class, indexBy: 'code', cascade: ['persist'])]
    public Collection $tags;

    /** @var Collection<string, GH4693Event> */
    #[ORM\OneToMany(targetEntity: GH4693Event::class, mappedBy: 'owner', indexBy: 'day', cascade: ['persist'])]
    public Collection $events;

    public function __construct()
    {
        $this->events        = new ArrayCollection();
        $this->eventsByOwner = new ArrayCollection();
        $this->items         = new ArrayCollection();
        $this->itemsByLabel  = new ArrayCollection();
        $this->itemsBySuit   = new ArrayCollection();
        $this->lazyItems     = new ArrayCollection();
        $this->tags          = new ArrayCollection();
    }
}

#[ORM\Entity]
class GH4693Item
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    public GH4693Owner|null $owner = null;

    #[ORM\ManyToOne(inversedBy: 'lazyItems')]
    public GH4693Owner|null $lazyOwner = null;

    public function __construct(
        #[ORM\Column]
        public string $code,
        GH4693Owner $owner,
        bool $lazy = false,
        #[ORM\Column(nullable: true)]
        public string|null $label = null,
        #[ORM\Column(nullable: true, enumType: Suit::class)]
        public Suit|null $suit = null,
    ) {
        if ($lazy) {
            $this->lazyOwner = $owner;
        } else {
            $this->owner = $owner;
        }
    }
}

#[ORM\Entity]
class GH4693Tag
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    public function __construct(
        #[ORM\Column]
        public string $code,
    ) {
    }
}

#[ORM\Entity]
class GH4693Event
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'events')]
        public GH4693Owner $owner,
        #[ORM\Column(type: 'date_immutable')]
        public DateTimeImmutable $day,
    ) {
    }
}
