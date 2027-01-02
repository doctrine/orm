<?php

declare(strict_types=1);

namespace Doctrine\ORM\Utility;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\DB2Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;

use function implode;

/** @internal */
trait LockSqlHelper
{
    /** @param list<string> $lockedTables The aliases of the only tables that PostgreSQL has to lock, all of them by default. */
    private function getReadLockSQL(AbstractPlatform $platform, array $lockedTables = []): string
    {
        return match (true) {
            $platform instanceof AbstractMySQLPlatform => 'LOCK IN SHARE MODE',
            $platform instanceof PostgreSQLPlatform => 'FOR SHARE' . ($lockedTables ? ' OF ' . implode(', ', $lockedTables) : ''),
            default => $this->getWriteLockSQL($platform, $lockedTables),
        };
    }

    /** @param list<string> $lockedTables The aliases of the only tables that PostgreSQL has to lock, all of them by default. */
    private function getWriteLockSQL(AbstractPlatform $platform, array $lockedTables = []): string
    {
        return match (true) {
            $platform instanceof DB2Platform => 'WITH RR USE AND KEEP UPDATE LOCKS',
            $platform instanceof SQLitePlatform,
            $platform instanceof SQLServerPlatform => '',
            $platform instanceof PostgreSQLPlatform => 'FOR UPDATE' . ($lockedTables ? ' OF ' . implode(', ', $lockedTables) : ''),
            default => 'FOR UPDATE',
        };
    }
}
