<?php

declare(strict_types=1);

namespace Doctrine\ORM\Query\AST\Functions;

use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

use function array_merge;
use function array_unshift;
use function assert;
use function implode;
use function is_int;

/**
 * "SIZE" "(" CollectionValuedPathExpression ")"
 *
 * @link    www.doctrine-project.org
 */
class SizeFunction extends FunctionNode
{
    public PathExpression $collectionPathExpression;

    /**
     * @inheritdoc
     * @todo If the collection being counted is already joined, the SQL can be simpler (more efficient).
     */
    public function getSql(SqlWalker $sqlWalker): string
    {
        assert($this->collectionPathExpression->field !== null);
        $entityManager = $sqlWalker->getEntityManager();
        $platform      = $entityManager->getConnection()->getDatabasePlatform();
        $quoteStrategy = $entityManager->getConfiguration()->getQuoteStrategy();
        $dqlAlias      = $this->collectionPathExpression->identificationVariable;
        $assocField    = $this->collectionPathExpression->field;

        $class = $sqlWalker->getMetadataForDqlAlias($dqlAlias);
        $assoc = $class->associationMappings[$assocField];
        $sql   = 'SELECT COUNT(*) FROM ';

        if ($assoc->isOneToMany()) {
            $targetClass = $entityManager->getClassMetadata($assoc->targetEntity);
            $owningAssoc = $targetClass->associationMappings[$assoc->mappedBy];
            assert($owningAssoc->isManyToOne());

            // The foreign key lives in the table of the class that declares the owning association,
            // which can be a parent of the target class
            $owningClass      = $entityManager->getClassMetadata($owningAssoc->sourceEntity);
            $targetTableAlias = $sqlWalker->getSQLTableAlias($owningClass->getTableName());
            $sourceTableAlias = $sqlWalker->getSQLTableAlias($class->getTableName(), $dqlAlias);

            $sql .= $quoteStrategy->getTableName($owningClass, $platform) . ' ' . $targetTableAlias;

            $discriminatorCondition = null;

            if ($targetClass->isInheritanceTypeJoined() && $targetClass->name !== $owningClass->name) {
                $joinedClasses = [];

                foreach (array_merge([$targetClass->name], $targetClass->parentClasses) as $className) {
                    if ($className === $owningClass->name) {
                        break;
                    }

                    array_unshift($joinedClasses, $entityManager->getClassMetadata($className));
                }

                foreach ($joinedClasses as $joinedClass) {
                    $joinedAlias = $sqlWalker->getSQLTableAlias($joinedClass->getTableName());
                    $sql        .= ' INNER JOIN ' . $quoteStrategy->getTableName($joinedClass, $platform) . ' ' . $joinedAlias . ' ON ';

                    $onConditions = [];

                    foreach ($quoteStrategy->getIdentifierColumnNames($owningClass, $platform) as $idColumn) {
                        $onConditions[] = $joinedAlias . '.' . $idColumn . ' = ' . $targetTableAlias . '.' . $idColumn;
                    }

                    $sql .= implode(' AND ', $onConditions);
                }
            }

            if ($targetClass->isInheritanceTypeSingleTable() && $targetClass->name !== $targetClass->rootEntityName) {
                $values = [];

                foreach (array_merge([$targetClass->name], $targetClass->subClasses) as $className) {
                    $discriminatorValue = $entityManager->getClassMetadata($className)->discriminatorValue;

                    if ($discriminatorValue === null) {
                        continue;
                    }

                    $values[] = $targetClass->getDiscriminatorColumn()->type === 'integer' && is_int($discriminatorValue)
                        ? $discriminatorValue
                        : $entityManager->getConnection()->quote((string) $discriminatorValue);
                }

                $discriminatorCondition = $values === []
                    ? '1=0'
                    : $targetTableAlias . '.' . $targetClass->getDiscriminatorColumn()->name . ' IN (' . implode(', ', $values) . ')';
            }

            $sql .= ' WHERE ';

            $first = true;

            foreach ($owningAssoc->targetToSourceKeyColumns as $targetColumn => $sourceColumn) {
                if ($first) {
                    $first = false;
                } else {
                    $sql .= ' AND ';
                }

                $sql .= $targetTableAlias . '.' . $sourceColumn
                      . ' = '
                      . $sourceTableAlias . '.' . $quoteStrategy->getColumnName($class->fieldNames[$targetColumn], $class, $platform);
            }

            if ($discriminatorCondition !== null) {
                $sql .= ' AND ' . $discriminatorCondition;
            }
        } else { // many-to-many
            assert($assoc->isManyToMany());
            $owningAssoc = $entityManager->getMetadataFactory()->getOwningSide($assoc);
            $joinTable   = $owningAssoc->joinTable;

            // SQL table aliases
            $joinTableAlias   = $sqlWalker->getSQLTableAlias($joinTable->name);
            $sourceTableAlias = $sqlWalker->getSQLTableAlias($class->getTableName(), $dqlAlias);

            // join to target table
            $targetClass = $entityManager->getClassMetadata($assoc->targetEntity);
            $sql        .= $quoteStrategy->getJoinTableName($owningAssoc, $targetClass, $platform) . ' ' . $joinTableAlias . ' WHERE ';

            $joinColumns = $assoc->isOwningSide()
                ? $joinTable->joinColumns
                : $joinTable->inverseJoinColumns;

            $first = true;

            foreach ($joinColumns as $joinColumn) {
                if ($first) {
                    $first = false;
                } else {
                    $sql .= ' AND ';
                }

                $sourceColumnName = $quoteStrategy->getColumnName(
                    $class->fieldNames[$joinColumn->referencedColumnName],
                    $class,
                    $platform,
                );

                $sql .= $joinTableAlias . '.' . $joinColumn->name
                      . ' = '
                      . $sourceTableAlias . '.' . $sourceColumnName;
            }
        }

        return '(' . $sql . ')';
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        $this->collectionPathExpression = $parser->CollectionValuedPathExpression();

        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
