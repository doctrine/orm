<?php

declare(strict_types=1);

namespace Doctrine\ORM\Tools\Event;

use Doctrine\Common\EventArgs;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaOperation;

/**
 * Event Args used for the Events::postGenerateSchema event.
 *
 * @link        www.doctrine-project.com
 */
class GenerateSchemaEventArgs extends EventArgs
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private Schema $schema,
        private readonly SchemaOperation|null $operation = null,
    ) {
    }

    public function getEntityManager(): EntityManagerInterface
    {
        return $this->em;
    }

    public function getSchema(): Schema
    {
        return $this->schema;
    }

    /**
     * Returns the schema operation, or null for direct schema generation.
     */
    public function getOperation(): SchemaOperation|null
    {
        return $this->operation;
    }

    public function setSchema(Schema $schema): void
    {
        $this->schema = $schema;
    }
}
