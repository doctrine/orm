<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\Deprecations\PHPUnit\VerifyDeprecations;
use Doctrine\ORM\Query;
use Doctrine\Tests\Models\CMS\CmsAddress;
use Doctrine\Tests\Models\CMS\CmsArticle;
use Doctrine\Tests\Models\CMS\CmsGroup;
use Doctrine\Tests\Models\CMS\CmsUser;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

use function array_key_exists;
use function array_keys;

class PartialObjectsTest extends OrmFunctionalTestCase
{
    use VerifyDeprecations;

    protected function setUp(): void
    {
        $this->useModelSet('cms');

        parent::setUp();
    }

    public function testPartialObjectProxyLoadedChangeset(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $user           = new CmsUser();
        $user->name     = 'Alice';
        $user->username = 'alice';
        $user->status   = 'developer';

        $address          = new CmsAddress();
        $address->country = 'Germany';
        $address->city    = 'Berlin';
        $address->zip     = '12345';

        $user->address = $address; // inverse side
        $address->user = $user; // owning side!

        $this->_em->persist($user);
        $this->_em->flush();
        $this->_em->clear();

        $dql  = 'SELECT PARTIAL u.{id, name} FROM ' . CmsUser::class . ' u WHERE u.username = ?1';
        $user = $this->_em->createQuery($dql)->setParameter(1, 'alice')->getSingleResult();

        $partialKeys = array_keys($this->_em->getUnitOfWork()->getOriginalEntityData($user));
        $this->assertContains('id', $partialKeys);
        $this->assertContains('name', $partialKeys);
        $this->assertNotContains('username', $partialKeys);
        $this->assertNotContains('status', $partialKeys);

        // Modify the partially-loaded field before triggering full initialization.
        $user->name = 'Bob';
        // Accessing an uninitialized field triggers the lazy ghost initializer.
        // The previously set 'name' must NOT be overwritten by the full DB load.
        $user->username = 'bob';

        $this->assertEquals('Bob', $user->name);

        // After full initialization originalEntityData must include all fields.
        $fullKeys = array_keys($this->_em->getUnitOfWork()->getOriginalEntityData($user));
        $this->assertContains('username', $fullKeys);
        $this->assertContains('status', $fullKeys);
        // The snapshot for 'name' must still reflect the original DB value ('Alice'),
        // not the user-modified value, so the changeset is computed correctly.
        $originalData = $this->_em->getUnitOfWork()->getOriginalEntityData($user);
        $this->assertTrue(array_key_exists('name', $originalData));
        $this->assertEquals('Alice', $originalData['name']);
    }

    public function testPartialObjectLazyInitDoesNotOverwriteChangedProperty(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $user           = new CmsUser();
        $user->name     = 'Alice';
        $user->username = 'alice';
        $user->status   = 'developer';

        $this->_em->persist($user);
        $this->_em->flush();
        $this->_em->clear();

        $dql  = 'SELECT PARTIAL u.{id, name} FROM ' . CmsUser::class . ' u WHERE u.username = ?1';
        $user = $this->_em->createQuery($dql)->setParameter(1, 'alice')->getSingleResult();

        // Change the partially-loaded property before lazy init fires.
        $user->name = 'Bob';

        // Writing to a loaded property must NOT trigger lazy init —
        // 'name' was already loaded by the partial query, so the ghost
        // should remain uninitialized at this point.
        self::assertTrue($this->_em->getUnitOfWork()->isUninitializedObject($user));

        // Reading a non-loaded property triggers the lazy ghost initializer.
        // The full DB load must NOT overwrite the in-memory change to 'name'.
        $username = $user->username;

        self::assertEquals('Bob', $user->name);
        self::assertEquals('alice', $username);
    }

    public function testChangeToLoadedFieldOfUninitializedPartialObjectIsFlushed(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $userId = $this->createUser();

        $user = $this->loadPartialUser($userId);
        self::assertTrue($this->_em->getUnitOfWork()->isUninitializedObject($user));

        $user->name = 'Bob';
        $this->_em->flush();

        self::assertTrue($this->_em->getUnitOfWork()->isUninitializedObject($user));

        // Nothing changed since the last flush.
        $this->getQueryLog()->reset()->enable();
        $this->_em->flush();
        $this->assertQueryCount(0);

        // Lazy initialization must keep the flushed value.
        self::assertSame('alice', $user->username);
        self::assertSame('Bob', $user->name);

        $this->_em->clear();

        $user = $this->_em->find(CmsUser::class, $userId);
        self::assertSame('Bob', $user->name);
        self::assertSame('alice', $user->username);
    }

    public function testPartialQueryKeepsReferenceProxyLazy(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $userId = $this->createUser();

        $reference = $this->_em->getReference(CmsUser::class, $userId);
        $user      = $this->loadPartialUser($userId);

        self::assertSame($reference, $user);
        self::assertTrue($this->_em->getUnitOfWork()->isUninitializedObject($user));
        self::assertSame('Alice', $user->name);

        $user->name = 'Bob';

        // Accessing a field that was not selected loads it.
        self::assertSame('alice', $user->username);
        self::assertSame('Bob', $user->name);

        $user->username = 'bob';
        $this->_em->flush();
        $this->_em->clear();

        $user = $this->_em->find(CmsUser::class, $userId);
        self::assertSame('Bob', $user->name);
        self::assertSame('bob', $user->username);
    }

    public function testPartialQueryDoesNotOverwriteChangesOfPartialObject(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $userId = $this->createUser();

        $user       = $this->loadPartialUser($userId);
        $user->name = 'Bob';

        $dql = 'SELECT PARTIAL u.{id, name, status} FROM ' . CmsUser::class . ' u WHERE u.id = ?1';
        self::assertSame($user, $this->_em->createQuery($dql)->setParameter(1, $userId)->getSingleResult());

        self::assertTrue($this->_em->getUnitOfWork()->isUninitializedObject($user));
        self::assertSame('Bob', $user->name);
        self::assertSame('developer', $user->status);

        $user->status = 'manager';
        $this->_em->flush();
        $this->_em->clear();

        $user = $this->_em->find(CmsUser::class, $userId);
        self::assertSame('Bob', $user->name);
        self::assertSame('manager', $user->status);
    }

    public function testRefreshWithPartialQueryKeepsTrackingFieldsThatWereNotSelected(): void
    {
        $userId = $this->createUser();

        $user       = $this->_em->find(CmsUser::class, $userId);
        $user->name = 'Bob';

        $dql = 'SELECT PARTIAL u.{id, name} FROM ' . CmsUser::class . ' u WHERE u.id = ?1';
        $this->_em->createQuery($dql)
            ->setParameter(1, $userId)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        // The selected field is refreshed.
        self::assertSame('Alice', $user->name);

        $user->username = 'bob';
        $this->_em->flush();
        $this->_em->clear();

        $user = $this->_em->find(CmsUser::class, $userId);
        self::assertSame('Alice', $user->name);
        self::assertSame('bob', $user->username);
    }

    public function testPartialQueryThatLoadsAllPropertiesDoesNotScheduleUpdates(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $group       = new CmsGroup();
        $group->name = 'Developers';
        $this->_em->persist($group);
        $this->_em->flush();
        $this->_em->clear();

        // Selecting all fields and hydrating the collection sets every property,
        // so PHP marks the lazy object as initialized.
        $dql   = 'SELECT PARTIAL g.{id, name} FROM ' . CmsGroup::class . ' g WHERE g.id = ?1';
        $group = $this->_em->createQuery($dql)->setParameter(1, $group->id)->getSingleResult();

        self::assertFalse($this->_em->getUnitOfWork()->isUninitializedObject($group));

        $this->getQueryLog()->reset()->enable();
        $this->_em->flush();
        $this->assertQueryCount(0);

        $group->name = 'Admins';
        $this->_em->flush();
        $this->_em->clear();

        self::assertSame('Admins', $this->_em->find(CmsGroup::class, $group->id)->name);
    }

    #[IgnoreDeprecations]
    public function testPartialQueryWithoutVersionSelectsVersion(): void
    {
        $articleId = $this->createArticle();

        $this->expectDeprecationWithIdentifier('https://github.com/doctrine/orm/pull/12833');

        $dql     = 'SELECT PARTIAL a.{id, topic} FROM ' . CmsArticle::class . ' a WHERE a.id = ?1';
        $article = $this->_em->createQuery($dql)->setParameter(1, $articleId)->getSingleResult();

        self::assertSame(1, $this->_em->getUnitOfWork()->getOriginalEntityData($article)['version']);

        $article->topic = 'Changed';
        $this->_em->flush();
        $this->_em->clear();

        $article = $this->_em->find(CmsArticle::class, $articleId);
        self::assertSame('Changed', $article->topic);
        self::assertSame('Text', $article->text);
        self::assertSame(2, $article->version);
    }

    public function testPartialQueryWithVersionDoesNotTriggerDeprecation(): void
    {
        $articleId = $this->createArticle();

        $this->expectNoDeprecationWithIdentifier('https://github.com/doctrine/orm/pull/12833');

        $dql     = 'SELECT PARTIAL a.{id, topic, version} FROM ' . CmsArticle::class . ' a WHERE a.id = ?1';
        $article = $this->_em->createQuery($dql)->setParameter(1, $articleId)->getSingleResult();

        $article->topic = 'Changed';
        $this->_em->flush();
        $this->_em->clear();

        self::assertSame('Changed', $this->_em->find(CmsArticle::class, $articleId)->topic);
    }

    private function createArticle(): int
    {
        $user           = new CmsUser();
        $user->name     = 'Alice';
        $user->username = 'alice';
        $user->status   = 'developer';

        $article        = new CmsArticle();
        $article->topic = 'Topic';
        $article->text  = 'Text';
        $article->user  = $user;

        $this->_em->persist($user);
        $this->_em->persist($article);
        $this->_em->flush();
        $this->_em->clear();

        return $article->id;
    }

    private function createUser(): int
    {
        $user           = new CmsUser();
        $user->name     = 'Alice';
        $user->username = 'alice';
        $user->status   = 'developer';

        $this->_em->persist($user);
        $this->_em->flush();
        $this->_em->clear();

        return $user->id;
    }

    private function loadPartialUser(int $userId): CmsUser
    {
        $dql = 'SELECT PARTIAL u.{id, name} FROM ' . CmsUser::class . ' u WHERE u.id = ?1';

        return $this->_em->createQuery($dql)->setParameter(1, $userId)->getSingleResult();
    }
}
