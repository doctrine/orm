<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

use function method_exists;

#[Group('GH-12840')]
class GH12840Test extends OrmFunctionalTestCase
{
    /** @return iterable<string, array{bool}> */
    public static function provideSchemaEditorApiUsage(): iterable
    {
        yield 'schema editor' => [true];
        yield 'legacy schema API' => [false];
    }

    #[After]
    public function cleanUpSchema(): void
    {
        $deployedSchema = $this->createSchemaManager()->introspectSchema();
        if (! $deployedSchema->hasTable('gh12840_author') && ! $deployedSchema->hasTable('gh12840_book')) {
            return;
        }

        $schemaTool = new SchemaTool($this->_em);
        $schemaTool->dropSchema([
            $this->_em->getClassMetadata(GH12840Author::class),
            $this->_em->getClassMetadata(GH12840Book::class),
        ]);
    }

    #[IgnoreDeprecations]
    #[DataProvider('provideSchemaEditorApiUsage')]
    public function testGetDropSchemaSqlDropsMutuallyReferencingTables(bool $useSchemaEditorApi): void
    {
        if ($useSchemaEditorApi && ! method_exists(Schema::class, 'edit')) {
            self::markTestSkipped('Requires the schema editor API.');
        }

        $this->_em->getConfiguration()->setUseSchemaEditorApi($useSchemaEditorApi);

        $classes    = [
            $this->_em->getClassMetadata(GH12840Author::class),
            $this->_em->getClassMetadata(GH12840Book::class),
        ];
        $schemaTool = new SchemaTool($this->_em);
        $schemaTool->createSchema($classes);

        $deployedSchema = $this->createSchemaManager()->introspectSchema();
        self::assertTrue($deployedSchema->hasTable('gh12840_author'));
        self::assertTrue($deployedSchema->hasTable('gh12840_book'));

        $connection = $this->_em->getConnection();
        foreach ($schemaTool->getDropSchemaSQL($classes) as $statement) {
            $connection->executeStatement($statement);
        }

        $deployedSchema = $this->createSchemaManager()->introspectSchema();
        self::assertFalse($deployedSchema->hasTable('gh12840_author'));
        self::assertFalse($deployedSchema->hasTable('gh12840_book'));
    }
}

#[Entity]
#[Table(name: 'gh12840_author')]
class GH12840Author
{
    #[Id]
    #[Column]
    public int $id = 0;

    #[ManyToOne(targetEntity: GH12840Book::class)]
    #[JoinColumn(name: 'favorite_book_id')]
    public GH12840Book|null $favoriteBook = null;
}

#[Entity]
#[Table(name: 'gh12840_book')]
class GH12840Book
{
    #[Id]
    #[Column]
    public int $id = 0;

    #[ManyToOne(targetEntity: GH12840Author::class)]
    #[JoinColumn(name: 'author_id', nullable: false)]
    public GH12840Author $author;
}
