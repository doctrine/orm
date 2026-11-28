<?php

declare(strict_types=1);

namespace Doctrine\ORM\Internal;

use Doctrine\DBAL\Platforms\AbstractPlatform;

/** @internal */
trait SQLResultCasing
{
    private function getSQLResultCasing(AbstractPlatform $platform, string $column): string
    {
        if ($column === '') {
            return $column;
        }

        return $platform->getUnquotedIdentifierFolding()->foldUnquotedIdentifier($column);
    }
}
