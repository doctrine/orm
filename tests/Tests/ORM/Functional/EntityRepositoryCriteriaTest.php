<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use DateTimeImmutable;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\LazyCriteriaCollection;
use Doctrine\Tests\Models\Generic\DateTimeModel;
use Doctrine\Tests\Models\Tweet\Tweet;
use Doctrine\Tests\Models\Tweet\User;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function defined;

class EntityRepositoryCriteriaTest extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        $this->useModelSet('generic');
        $this->useModelSet('tweet');

        parent::setUp();
    }

    public function tearDown(): void
    {
        if ($this->_em) {
            $this->_em->getConfiguration()->setEntityNamespaces([]);
        }

        parent::tearDown();
    }

    public function loadFixture(): void
    {
        $today           = new DateTimeModel();
        $today->datetime =
        $today->date     =
        $today->time     =
            new DateTimeImmutable('today');
        $this->_em->persist($today);

        $tomorrow           = new DateTimeModel();
        $tomorrow->datetime =
        $tomorrow->date     =
        $tomorrow->time     =
            new DateTimeImmutable('tomorrow');
        $this->_em->persist($tomorrow);

        $yesterday           = new DateTimeModel();
        $yesterday->datetime =
        $yesterday->date     =
        $yesterday->time     =
            new DateTimeImmutable('yesterday');
        $this->_em->persist($yesterday);

        $this->_em->flush();

        unset($today, $tomorrow, $yesterday);

        $this->_em->clear();
    }

    public function testLteDateComparison(): void
    {
        $this->loadFixture();

        $repository = $this->_em->getRepository(DateTimeModel::class);
        $dates      = $repository->matching((defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create())->where(
            Criteria::expr()->lte('datetime', new DateTimeImmutable('today')),
        ));

        self::assertCount(2, $dates);
    }

    private function loadNullFieldFixtures(): void
    {
        $today           = new DateTimeModel();
        $today->datetime =
        $today->date     =
            new DateTimeImmutable('today');

        $this->_em->persist($today);

        $tomorrow           = new DateTimeModel();
        $tomorrow->datetime =
        $tomorrow->date     =
        $tomorrow->time     =
            new DateTimeImmutable('tomorrow');
        $this->_em->persist($tomorrow);

        $this->_em->flush();
        $this->_em->clear();
    }

    public function testIsNullComparison(): void
    {
        $this->loadNullFieldFixtures();
        $repository = $this->_em->getRepository(DateTimeModel::class);

        $dates = $repository->matching((defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create())->where(
            Criteria::expr()->isNull('time'),
        ));

        self::assertCount(1, $dates);
    }

    public function testEqNullComparison(): void
    {
        $this->loadNullFieldFixtures();
        $repository = $this->_em->getRepository(DateTimeModel::class);

        $dates = $repository->matching((defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create())->where(
            Criteria::expr()->eq('time', null),
        ));

        self::assertCount(1, $dates);
    }

    public function testNotEqNullComparison(): void
    {
        $this->loadNullFieldFixtures();
        $repository = $this->_em->getRepository(DateTimeModel::class);

        $dates = $repository->matching((defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create())->where(
            Criteria::expr()->neq('time', null),
        ));

        self::assertCount(1, $dates);
    }

    public function testCanCountWithoutLoadingCollection(): void
    {
        $this->loadFixture();
        $repository = $this->_em->getRepository(DateTimeModel::class);

        $dates = $repository->matching(defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create());

        self::assertFalse($dates->isInitialized());
        self::assertCount(3, $dates);
        self::assertFalse($dates->isInitialized());

        // Test it can work even with a constraint
        $dates = $repository->matching((defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create())->where(
            Criteria::expr()->lte('datetime', new DateTimeImmutable('today')),
        ));

        self::assertFalse($dates->isInitialized());
        self::assertCount(2, $dates);
        self::assertFalse($dates->isInitialized());

        // Trigger a loading, to make sure collection is initialized
        $date = $dates[0];
        self::assertTrue($dates->isInitialized());
    }

    public function testCanContainsWithoutLoadingCollection(): void
    {
        $user       = new User();
        $user->name = 'Marco';
        $this->_em->persist($user);
        $this->_em->flush();

        $tweet          = new Tweet();
        $tweet->author  = $user;
        $tweet->content = 'Criteria is awesome';
        $this->_em->persist($tweet);
        $this->_em->flush();

        $this->_em->clear();

        $criteria = defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create();
        $criteria->andWhere($criteria->expr()->contains('content', 'Criteria'));

        $user   = $this->_em->find(User::class, $user->id);
        $tweets = $user->tweets->matching($criteria);

        self::assertInstanceOf(LazyCriteriaCollection::class, $tweets);
        self::assertFalse($tweets->isInitialized());

        $tweets->contains($tweet);
        self::assertTrue($tweets->contains($tweet));

        self::assertFalse($tweets->isInitialized());
    }

    #[DataProvider('countLimitOffsetProvider')]
    public function testCountRespectsMaxResultsAndFirstResult(
        int|null $firstResult,
        int|null $maxResults,
        int $expectedCount,
        bool $expectedEmpty,
    ): void {
        $this->loadFixture();
        $repository = $this->_em->getRepository(DateTimeModel::class);

        $criteria = defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create();
        if ($firstResult !== null) {
            $criteria->setFirstResult($firstResult);
        }

        if ($maxResults !== null) {
            $criteria->setMaxResults($maxResults);
        }

        $dates = $repository->matching($criteria);
        self::assertInstanceOf(LazyCriteriaCollection::class, $dates);
        self::assertFalse($dates->isInitialized());
        self::assertCount($expectedCount, $dates);
        self::assertSame($expectedEmpty, $dates->isEmpty());
        self::assertFalse($dates->isInitialized());

        self::assertCount($expectedCount, $dates->toArray());
        self::assertTrue($dates->isInitialized());
        self::assertCount($expectedCount, $dates);
        self::assertSame($expectedEmpty, $dates->isEmpty());
    }

    /** @return array<string, array{int|null, int|null, int, bool}> */
    public static function countLimitOffsetProvider(): array
    {
        return [
            'max results lower than total' => [null, 2, 2, false],
            'max results higher than total' => [null, 5, 3, false],
            'zero max results' => [null, 0, 0, true],
            'first result within total' => [2, null, 1, false],
            'first result exceeds total' => [5, null, 0, true],
            'first result and lower max results' => [1, 1, 1, false],
            'first result and higher max results' => [2, 5, 1, false],
        ];
    }

    public function testCountRespectsMaxResultsWithWhereConstraint(): void
    {
        $this->loadFixture();
        $repository = $this->_em->getRepository(DateTimeModel::class);

        // 2 rows match <= today, capped to 1
        $criteria = (defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create())
            ->where(Criteria::expr()->lte('datetime', new DateTimeImmutable('today')))
            ->setMaxResults(1);
        $dates    = $repository->matching($criteria);

        self::assertInstanceOf(LazyCriteriaCollection::class, $dates);
        self::assertFalse($dates->isInitialized());
        self::assertCount(1, $dates);
        self::assertFalse($dates->isEmpty());
        self::assertFalse($dates->isInitialized());
        self::assertCount(1, $dates->toArray());
        self::assertTrue($dates->isInitialized());
        self::assertCount(1, $dates);
        self::assertFalse($dates->isEmpty());
    }
}
