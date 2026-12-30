<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\ORM\Query;
use Doctrine\Tests\Models\CMS\CmsUser;
use Doctrine\Tests\Models\CMS\CmsUserDTO;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class GH8394Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        $this->useModelSet('cms');

        parent::setUp();

        $user           = new CmsUser();
        $user->name     = 'Test 1';
        $user->username = '1test';
        $user->status   = 'developer';
        $this->_em->persist($user);
        $this->_em->flush();
        $this->_em->clear();
    }

    /** @return list<array{int}> */
    public static function provideDataForHydrationMode(): array
    {
        return [[Query::HYDRATE_ARRAY], [Query::HYDRATE_OBJECT]];
    }

    #[DataProvider('provideDataForHydrationMode')]
    public function testEntityAlongsideDtoAndScalarAliases(int $hydrationMode): void
    {
        $query = $this->getEntityManager()->createQuery(
            'SELECT u, UPPER(u.status), NEW CmsUserDTO(u.name), NEW CmsUserDTO(u.username) AS login
             FROM Doctrine\Tests\Models\CMS\CmsUser u',
        );

        $rows = $query->getResult($hydrationMode);
        self::assertCount(4, $rows[0]);
        self::assertSame('DEVELOPER', $rows[0][1]);
        self::assertSame('Test 1', $rows[0][2]->name);
        self::assertSame('1test', $rows[0]['login']->name);
    }

    #[DataProvider('provideDataForHydrationMode')]
    public function testEntityAlongsideDto(int $hydrationMode): void
    {
        $query = $this->getEntityManager()->createQuery(
            'SELECT u, NEW CmsUserDTO(u.name) FROM Doctrine\Tests\Models\CMS\CmsUser u',
        );

        $rows = $query->getResult($hydrationMode);
        self::assertCount(1, $rows);
        self::assertIsArray($rows[0]);
        self::assertCount(2, $rows[0]);
        self::assertSame('Test 1', $hydrationMode === Query::HYDRATE_ARRAY ? $rows[0][0]['name'] : $rows[0][0]->name);
        self::assertInstanceOf(CmsUserDTO::class, $rows[0][1]);
        self::assertSame('Test 1', $rows[0][1]->name);
    }
}
