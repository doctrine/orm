<?php

declare(strict_types=1);

namespace Doctrine\ORM\Tools\Event;

use Doctrine\Common\EventArgs;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\Mapping\ClassMetadata;

/**
 * Event Args used for the Events::postGenerateSchemaTable event.
 *
 * @link        www.doctrine-project.com
 */
class GenerateSchemaTableEventArgs extends EventArgs
{
    private bool $classTableWasMutated = false;

    public function __construct(
        private readonly ClassMetadata $classMetadata,
        private Schema $schema,
        private Table $classTable,
    ) {
    }

    public function getClassMetadata(): ClassMetadata
    {
        return $this->classMetadata;
    }

    public function getSchema(): Schema
    {
        return $this->schema;
    }

    public function getClassTable(): Table
    {
        return $this->classTable;
    }

    public function setSchema(Schema $schema): void
    {
        $this->schema = $schema;
    }

    public function setClassTable(Table $classTable): void
    {
        $this->classTable           = $classTable;
        $this->classTableWasMutated = true;
    }

    public function classTableWasMutated(): bool
    {
        return $this->classTableWasMutated;
    }
}
