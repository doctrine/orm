<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Closure;
use DateTimeImmutable;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Expr\Expression;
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

    /** @param Closure(): Expression $expression */
    #[DataProvider('listComparisonsWithNullOrEmptyLists')]
    public function testListComparisonsWithNullOrEmptyListsOnRepository(Closure $expression, int $expectedCount): void
    {
        $this->loadNullFieldFixtures();
        $repository = $this->_em->getRepository(DateTimeModel::class);

        self::assertCount($expectedCount, $repository->matching(Criteria::create()->where($expression())));
    }

    /** @param Closure(): Expression $expression */
    #[DataProvider('listComparisonsWithNullOrEmptyLists')]
    public function testListComparisonsWithNullOrEmptyListsOnQueryBuilder(Closure $expression, int $expectedCount): void
    {
        $this->loadNullFieldFixtures();

        $result = $this->_em->createQueryBuilder()
            ->select('d')
            ->from(DateTimeModel::class, 'd')
            ->addCriteria(Criteria::create()->where($expression()))
            ->getQuery()
            ->getResult();

        self::assertCount($expectedCount, $result);
    }

    /** @return iterable<string, array{Closure(): Expression, int}> */
    public static function listComparisonsWithNullOrEmptyLists(): iterable
    {
        // one row has a NULL time, the other one has a time
        yield 'IN empty list' => [static fn () => Criteria::expr()->in('time', []), 0];
        yield 'negated IN empty list' => [static fn () => Criteria::expr()->not(Criteria::expr()->in('time', [])), 2];
        yield 'IN only NULL' => [static fn () => Criteria::expr()->in('time', [null]), 1];
        yield 'NOT IN empty list' => [static fn () => Criteria::expr()->notIn('time', []), 2];
        yield 'NOT IN only NULL' => [static fn () => Criteria::expr()->notIn('time', [null]), 1];
        yield 'IN NULL and a time' => [static fn () => Criteria::expr()->in('time', [null, '01:00:00']), 1];
        yield 'IN NULL and the stored time' => [static fn () => Criteria::expr()->in('time', [null, '00:00:00']), 2];
        yield 'NOT IN NULL and a time' => [static fn () => Criteria::expr()->notIn('time', [null, '01:00:00']), 1];
        yield 'NOT IN NULL and the stored time' => [static fn () => Criteria::expr()->notIn('time', [null, '00:00:00']), 0];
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
}
