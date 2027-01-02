<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Locking;

use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\Deprecations\PHPUnit\VerifyDeprecations;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\Query;
use Doctrine\ORM\TransactionRequiredException;
use Doctrine\Tests\Models\CMS\CmsArticle;
use Doctrine\Tests\Models\CMS\CmsUser;
use Doctrine\Tests\Models\Company\CompanyEmployee;
use Doctrine\Tests\Models\ECommerce\ECommerceCustomer;
use Doctrine\Tests\OrmFunctionalTestCase;
use Exception;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

#[Group('locking')]
class LockTest extends OrmFunctionalTestCase
{
    use VerifyDeprecations;

    protected function setUp(): void
    {
        $this->useModelSet('cms');
        $this->useModelSet('company');
        $this->useModelSet('ecommerce');

        parent::setUp();
    }

    #[Group('DDC-178')]
    #[Group('locking')]
    #[DoesNotPerformAssertions]
    public function testLockVersionedEntity(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->_em->lock($article, LockMode::OPTIMISTIC, $article->version);
    }

    #[Group('DDC-178')]
    #[Group('locking')]
    public function testLockVersionedEntityMismatchThrowsException(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->expectException(OptimisticLockException::class);
        $this->_em->lock($article, LockMode::OPTIMISTIC, $article->version + 1);
    }

    #[Group('DDC-178')]
    #[Group('locking')]
    public function testLockUnversionedEntityThrowsException(): void
    {
        $user           = new CmsUser();
        $user->name     = 'foo';
        $user->status   = 'active';
        $user->username = 'foo';

        $this->_em->persist($user);
        $this->_em->flush();

        $this->expectException(OptimisticLockException::class);

        $this->_em->lock($user, LockMode::OPTIMISTIC);
    }

    #[Group('DDC-178')]
    #[Group('locking')]
    public function testLockUnmanagedEntityThrowsException(): void
    {
        $article = new CmsArticle();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Entity ' . CmsArticle::class);

        $this->_em->lock($article, LockMode::OPTIMISTIC, $article->version + 1);
    }

    #[Group('locking')]
    public function testLockWithLockModeNoneDoesNotRequireTransaction(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->getQueryLog()->reset()->enable();

        $this->_em->lock($article, LockMode::NONE);

        $this->assertQueryCount(0);
    }

    #[Group('locking')]
    public function testFindWithLockModeNoneDoesNotRefreshManagedEntity(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $article->topic = 'Changed in memory';

        $this->getQueryLog()->reset()->enable();

        $found = $this->_em->find(CmsArticle::class, $article->id, LockMode::NONE);

        self::assertSame($article, $found);
        self::assertSame('Changed in memory', $found->topic);
        $this->assertQueryCount(0);
    }

    #[Group('locking')]
    #[IgnoreDeprecations]
    public function testFindWithNullLockModeIsDeprecated(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->expectDeprecationWithIdentifier('https://github.com/doctrine/orm/pull/12548');

        $this->_em->find(CmsArticle::class, $article->id, null);
    }

    #[Group('locking')]
    #[IgnoreDeprecations]
    public function testRefreshWithNullLockModeIsDeprecated(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->expectDeprecationWithIdentifier('https://github.com/doctrine/orm/pull/12548');

        $this->_em->refresh($article, null);
    }

    #[Group('locking')]
    public function testFindWithoutLockModeIsNotDeprecated(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->expectNoDeprecationWithIdentifier('https://github.com/doctrine/orm/pull/12548');

        $this->_em->find(CmsArticle::class, $article->id);
        $this->_em->refresh($article);
    }

    #[Group('DDC-178')]
    #[Group('locking')]
    public function testLockPessimisticReadNoTransactionThrowsException(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->expectException(TransactionRequiredException::class);

        $this->_em->lock($article, LockMode::PESSIMISTIC_READ);
    }

    #[Group('DDC-178')]
    #[Group('locking')]
    public function testLockPessimisticWriteNoTransactionThrowsException(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->expectException(TransactionRequiredException::class);

        $this->_em->lock($article, LockMode::PESSIMISTIC_WRITE);
    }

    #[Group('locking')]
    public function testRefreshWithLockPessimisticWriteNoTransactionThrowsException(): void
    {
        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->expectException(TransactionRequiredException::class);

        $this->_em->refresh($article, LockMode::PESSIMISTIC_WRITE);
    }

    #[Group('DDC-178')]
    #[Group('locking')]
    public function testLockPessimisticWrite(): void
    {
        if ($this->_em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Database Driver has no Write Lock support.');
        }

        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->_em->beginTransaction();
        try {
            $this->_em->lock($article, LockMode::PESSIMISTIC_WRITE);
            $this->_em->commit();
        } catch (Exception) {
            $this->_em->rollback();
        }

        $lastLoggedQuery = $this->getLastLoggedQuery()['sql'];
        // DBAL 2 logs a commit as last query.
        if ($lastLoggedQuery === '"COMMIT"') {
            $lastLoggedQuery = $this->getLastLoggedQuery(1)['sql'];
        }

        self::assertStringContainsString('FOR UPDATE', $lastLoggedQuery);
    }

    #[Group('locking')]
    public function testRefreshWithLockPessimisticWrite(): void
    {
        if ($this->_em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Database Driver has no Write Lock support.');
        }

        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->_em->beginTransaction();
        try {
            $this->_em->refresh($article, LockMode::PESSIMISTIC_WRITE);
            $this->_em->commit();
        } catch (Exception) {
            $this->_em->rollback();
        }

        $lastLoggedQuery = $this->getLastLoggedQuery()['sql'];
        // DBAL 2 logs a commit as last query.
        if ($lastLoggedQuery === '"COMMIT"') {
            $lastLoggedQuery = $this->getLastLoggedQuery(1)['sql'];
        }

        self::assertStringContainsString('FOR UPDATE', $lastLoggedQuery);
    }

    #[Group('DDC-178')]
    public function testLockPessimisticRead(): void
    {
        if ($this->_em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Database Driver has no Write Lock support.');
        }

        $article        = new CmsArticle();
        $article->text  = 'my article';
        $article->topic = 'Hello';

        $this->_em->persist($article);
        $this->_em->flush();

        $this->_em->beginTransaction();

        try {
            $this->_em->lock($article, LockMode::PESSIMISTIC_READ);
            $this->_em->commit();
        } catch (Exception) {
            $this->_em->rollback();
        }

        $lastLoggedQuery = $this->getLastLoggedQuery()['sql'];
        // DBAL 2 logs a commit as last query.
        if ($lastLoggedQuery === '"COMMIT"') {
            $lastLoggedQuery = $this->getLastLoggedQuery(1)['sql'];
        }

        self::assertThat($lastLoggedQuery, self::logicalOr(
            self::stringContains('FOR UPDATE'),
            self::stringContains('FOR SHARE'),
            self::stringContains('LOCK IN SHARE MODE'),
        ));
    }

    #[DataProvider('provideEntitiesSelectedWithAnOuterJoin')]
    #[Group('locking')]
    public function testPessimisticLockOfAnEntitySelectedWithAnOuterJoin(
        object $entity,
        LockMode|int $lockMode,
        string $postgreSQLQueryPattern,
    ): void {
        $this->_em->persist($entity);
        $this->_em->flush();
        $this->_em->clear();

        $this->_em->beginTransaction();

        try {
            $lockedEntity = $this->_em->find($entity::class, $entity->getId(), $lockMode);
            self::assertInstanceOf($entity::class, $lockedEntity);
            $this->assertLastQueryMatchesOnPostgreSQL($postgreSQLQueryPattern);

            $this->_em->refresh($lockedEntity, $lockMode);
            self::assertSame('foo', $lockedEntity->getName());
            $this->assertLastQueryMatchesOnPostgreSQL($postgreSQLQueryPattern);
        } finally {
            $this->_em->rollback();
        }
    }

    /** @return iterable<string, array{object, LockMode|int, string}> */
    public static function provideEntitiesSelectedWithAnOuterJoin(): iterable
    {
        foreach (['FOR SHARE' => LockMode::PESSIMISTIC_READ, 'FOR UPDATE' => LockMode::PESSIMISTIC_WRITE] as $lockSql => $lockMode) {
            $user           = new CmsUser();
            $user->name     = 'foo';
            $user->username = 'foo';

            yield 'inverse side of a one-to-one, ' . $lockSql => [
                $user,
                $lockMode,
                '/ FROM cms_users (\w+) LEFT JOIN .+ ' . $lockSql . ' OF \1$/',
            ];

            $customer = new ECommerceCustomer();
            $customer->setName('foo');

            yield 'nullable eager association, ' . $lockSql => [
                $customer,
                $lockMode,
                '/ FROM ecommerce_customers (\w+) LEFT JOIN .+ ' . $lockSql . ' OF \1$/',
            ];

            $employee = new CompanyEmployee();
            $employee->setName('foo');
            $employee->setDepartment('foo');
            $employee->setSalary(1000);

            yield 'class with a parent and a subclass in joined inheritance, ' . $lockSql => [
                $employee,
                $lockMode,
                '/ FROM company_employees (\w+) INNER JOIN company_persons (\w+) .+ LEFT JOIN .+ ' . $lockSql . ' OF \1, \2$/',
            ];
        }
    }

    private function assertLastQueryMatchesOnPostgreSQL(string $pattern): void
    {
        if (! $this->_em->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return;
        }

        self::assertMatchesRegularExpression($pattern, $this->getLastLoggedQuery()['sql']);
    }

    #[Group('DDC-1693')]
    public function testLockOptimisticNonVersionedThrowsExceptionInDQL(): void
    {
        $dql = 'SELECT u FROM ' . CmsUser::class . " u WHERE u.username = 'gblanco'";

        $this->expectException(OptimisticLockException::class);
        $this->expectExceptionMessage('The optimistic lock on an entity failed.');

        $this->_em->createQuery($dql)
                  ->setHint(Query::HINT_LOCK_MODE, LockMode::OPTIMISTIC)
                  ->getSQL();
    }
}
