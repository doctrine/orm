<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Tools\Pagination;

use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\CollectionJoinWalker;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class CollectionJoinWalkerTest extends PaginationTestCase
{
    #[DataProvider('exampleQueries')]
    public function testDetectsCollectionJoins(string $dqlQuery, bool $joinsCollection): void
    {
        $query = $this->entityManager->createQuery($dqlQuery);
        $query->setHint(Query::HINT_CUSTOM_OUTPUT_WALKER, CollectionJoinWalker::class);

        self::assertSame($joinsCollection ? '1' : '0', $query->getSQL());
    }

    /** @return Generator<string, array{string, bool}> */
    public static function exampleQueries(): Generator
    {
        yield 'No join' => [
            'SELECT u FROM Doctrine\Tests\ORM\Tools\Pagination\User u',
            false,
        ];

        yield 'To-one join, fetched' => [
            'SELECT p, c FROM Doctrine\Tests\ORM\Tools\Pagination\BlogPost p JOIN p.category c',
            false,
        ];

        yield 'Two to-one joins, one fetched' => [
            'SELECT p, c FROM Doctrine\Tests\ORM\Tools\Pagination\BlogPost p JOIN p.category c JOIN p.author a WHERE a.name = :name',
            false,
        ];

        yield 'To-one join on an inverse one-to-one' => [
            'SELECT u, a FROM Doctrine\Tests\ORM\Tools\Pagination\User u LEFT JOIN u.avatar a',
            false,
        ];

        yield 'Many-to-many join, fetched' => [
            'SELECT u, g FROM Doctrine\Tests\ORM\Tools\Pagination\User u JOIN u.groups g',
            true,
        ];

        yield 'Many-to-many join, not fetched' => [
            'SELECT u FROM Doctrine\Tests\ORM\Tools\Pagination\User u JOIN u.groups g WHERE g.id = 1',
            true,
        ];

        yield 'One-to-many join, fetched' => [
            'SELECT u, a FROM Doctrine\Tests\Models\CMS\CmsUser u LEFT JOIN u.articles a',
            true,
        ];

        yield 'To-many join behind a to-one join' => [
            'SELECT a FROM Doctrine\Tests\Models\CMS\CmsArticle a JOIN a.user u JOIN u.phonenumbers p',
            true,
        ];

        yield 'Join by class instead of association' => [
            'SELECT p FROM Doctrine\Tests\ORM\Tools\Pagination\BlogPost p JOIN Doctrine\Tests\ORM\Tools\Pagination\Author a ON a.name = :name',
            true,
        ];

        yield 'Two root entities' => [
            'SELECT p, a FROM Doctrine\Tests\ORM\Tools\Pagination\BlogPost p, Doctrine\Tests\ORM\Tools\Pagination\Author a',
            true,
        ];

        yield 'To-many join inside a subquery only' => [
            'SELECT u FROM Doctrine\Tests\ORM\Tools\Pagination\User u WHERE u.id IN (SELECT u2.id FROM Doctrine\Tests\ORM\Tools\Pagination\User u2 JOIN u2.groups g WHERE g.id = 1)',
            false,
        ];

        yield 'Scalar subquery in the select clause' => [
            'SELECT u, (SELECT COUNT(g.id) FROM Doctrine\Tests\ORM\Tools\Pagination\Group g) AS HIDDEN groups FROM Doctrine\Tests\ORM\Tools\Pagination\User u',
            false,
        ];
    }
}
