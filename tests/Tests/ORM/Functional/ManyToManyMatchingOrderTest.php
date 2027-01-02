<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\Cache\Persister\CompatOrderings;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinTable;
use Doctrine\ORM\Mapping\ManyToMany;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\Tests\DbalTypes\NegativeToPositiveType;
use Doctrine\Tests\OrmFunctionalTestCase;
use SortDirection;

use function array_map;
use function defined;

class ManyToManyMatchingOrderTest extends OrmFunctionalTestCase
{
    use CompatOrderings;

    private int $playlistId;

    protected function setUp(): void
    {
        self::registerDbalType(NegativeToPositiveType::NAME, NegativeToPositiveType::class);

        parent::setUp();

        $this->setUpEntitySchema([MatchingOrderPlaylist::class, MatchingOrderSong::class, MatchingOrderArtist::class]);

        $firstArtist  = new MatchingOrderArtist();
        $secondArtist = new MatchingOrderArtist();
        $this->_em->persist($firstArtist);
        $this->_em->persist($secondArtist);
        $this->_em->flush();

        $playlist = new MatchingOrderPlaylist();
        foreach ([['d', $secondArtist, -1], ['c', $firstArtist, -3], ['a', $secondArtist, -2], ['b', $firstArtist, -4]] as [$title, $artist, $gain]) {
            $song = new MatchingOrderSong($title, $artist, $gain);
            $this->_em->persist($song);
            $playlist->songsByTitle->add($song);
            $playlist->songsByArtist->add($song);
            $playlist->songsByGain->add($song);
        }

        $this->_em->persist($playlist);
        $this->_em->flush();
        $this->_em->clear();

        $this->playlistId = $playlist->id;
    }

    public function testMatchingUsesTheOrderOfTheAssociation(): void
    {
        $criteria = $this->createCriteria()->setMaxResults(2);

        self::assertMatching(['a', 'b'], 'songsByTitle', $criteria);
        self::assertSame([], $this->getOrderings($criteria), 'The given criteria is left untouched');
    }

    public function testMatchingUsesTheOrderOfTheAssociationOnAToOneField(): void
    {
        self::assertMatching(['b', 'c', 'a', 'd'], 'songsByArtist', $this->createCriteria());
    }

    public function testMatchingUsesTheOrderOfTheAssociationOnAFieldConvertedInSQL(): void
    {
        self::assertMatching(['d', 'a', 'c', 'b'], 'songsByGain', $this->createCriteria());
        self::assertMatchingWhenLoaded(['d', 'a', 'c', 'b'], 'songsByGain', $this->createCriteria());
    }

    public function testMatchingUsesTheOrderOfTheInverseSide(): void
    {
        $song     = $this->_em->find(MatchingOrderPlaylist::class, $this->playlistId)->songsByTitle->first();
        $playlist = new MatchingOrderPlaylist();
        $playlist->songsByTitle->add($song);
        $this->_em->persist($playlist);
        $this->_em->flush();
        $this->_em->clear();

        $playlists = $this->_em->find(MatchingOrderSong::class, $song->id)->playlists->matching($this->createCriteria());

        self::assertSame(
            [$playlist->id, $this->playlistId],
            array_map(static fn (MatchingOrderPlaylist $playlist): int => $playlist->id, $playlists->getValues()),
        );
    }

    public function testMatchingPrefersTheOrderOfTheCriteria(): void
    {
        $descending = $this->isCollections31() ? SortDirection::Descending : 'DESC';

        self::assertMatching(['d', 'c', 'b', 'a'], 'songsByTitle', $this->createCriteria()->orderBy(['title' => $descending]));
    }

    public function testMatchingOrderedByAToOneFieldInTheCriteria(): void
    {
        [$ascending, $descending] = $this->isCollections31() ? [SortDirection::Ascending, SortDirection::Descending] : ['ASC', 'DESC'];

        self::assertMatching(['a', 'd', 'b', 'c'], 'songsByTitle', $this->createCriteria()->orderBy(['artist' => $descending, 'title' => $ascending]));
    }

    public function testMatchingOrderedByAFieldConvertedInSQLInTheCriteria(): void
    {
        $ascending = $this->isCollections31() ? SortDirection::Ascending : 'ASC';
        $criteria  = $this->createCriteria()->orderBy(['gain' => $ascending])->setMaxResults(2);

        self::assertMatching(['b', 'c'], 'songsByTitle', $criteria);
        self::assertMatchingWhenLoaded(['b', 'c'], 'songsByTitle', $criteria);
    }

    /** @param list<string> $expectedTitles */
    private function assertMatching(array $expectedTitles, string $property, Criteria $criteria): void
    {
        $songs = $this->_em->find(MatchingOrderPlaylist::class, $this->playlistId)->$property;
        self::assertFalse($songs->isInitialized(), 'Pre-condition: lazy collection');

        self::assertTitles($expectedTitles, $songs->matching($criteria));
        self::assertFalse($songs->isInitialized(), 'Post-condition: matching does not initialize collection');
    }

    /** @param list<string> $expectedTitles */
    private function assertMatchingWhenLoaded(array $expectedTitles, string $property, Criteria $criteria): void
    {
        $songs = $this->_em->find(MatchingOrderPlaylist::class, $this->playlistId)->$property;
        $songs->initialize();

        self::assertTitles($expectedTitles, $songs->matching($criteria));
    }

    /**
     * @param list<string>                       $expectedTitles
     * @param Collection<int, MatchingOrderSong> $songs
     */
    private static function assertTitles(array $expectedTitles, Collection $songs): void
    {
        self::assertSame($expectedTitles, array_map(static fn (MatchingOrderSong $song): string => $song->title, $songs->getValues()));
    }

    private function createCriteria(): Criteria
    {
        return defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create();
    }
}

#[Entity]
class MatchingOrderPlaylist
{
    #[Id]
    #[GeneratedValue]
    #[Column]
    public int $id;

    /** @var Collection<int, MatchingOrderSong> */
    #[ManyToMany(targetEntity: MatchingOrderSong::class)]
    #[JoinTable(name: 'matching_order_by_title')]
    #[OrderBy(['title' => SortDirection::Ascending])]
    public Collection $songsByTitle;

    /** @var Collection<int, MatchingOrderSong> */
    #[ManyToMany(targetEntity: MatchingOrderSong::class)]
    #[JoinTable(name: 'matching_order_by_artist')]
    #[OrderBy(['artist' => SortDirection::Ascending, 'title' => SortDirection::Ascending])]
    public Collection $songsByArtist;

    /** @var Collection<int, MatchingOrderSong> */
    #[ManyToMany(targetEntity: MatchingOrderSong::class)]
    #[JoinTable(name: 'matching_order_by_gain')]
    #[OrderBy(['gain' => SortDirection::Ascending])]
    public Collection $songsByGain;

    public function __construct()
    {
        $this->songsByTitle  = new ArrayCollection();
        $this->songsByArtist = new ArrayCollection();
        $this->songsByGain   = new ArrayCollection();
    }
}

#[Entity]
class MatchingOrderSong
{
    #[Id]
    #[GeneratedValue]
    #[Column]
    public int $id;

    /** @var Collection<int, MatchingOrderPlaylist> */
    #[ManyToMany(targetEntity: MatchingOrderPlaylist::class, mappedBy: 'songsByTitle')]
    #[OrderBy(['id' => SortDirection::Descending])]
    public Collection $playlists;

    public function __construct(
        #[Column]
        public string $title,
        #[ManyToOne]
        public MatchingOrderArtist $artist,
        #[Column(type: NegativeToPositiveType::NAME)]
        public int $gain,
    ) {
        $this->playlists = new ArrayCollection();
    }
}

#[Entity]
class MatchingOrderArtist
{
    #[Id]
    #[GeneratedValue]
    #[Column]
    public int $id;
}
