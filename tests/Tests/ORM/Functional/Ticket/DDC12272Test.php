<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Name\UnquotedIdentifierFolding;
use Doctrine\ORM\Mapping\DefaultQuoteStrategy;
use PHPUnit\Framework\TestCase;

class DDC12272Test extends TestCase
{
    public function testColumnAliasUsesPlatformIdentifierFolding(): void
    {
        $platform = $this->createMock(OraclePlatform::class);
        $platform->method('getMaxIdentifierLength')->willReturn(30);
        $platform->method('getUnquotedIdentifierFolding')->willReturn(UnquotedIdentifierFolding::LOWER);

        self::assertSame(
            'country_0',
            (new DefaultQuoteStrategy())->getColumnAlias('country', 0, $platform),
        );
    }

    public function testColumnAliasUsesIdentifierFoldingForEveryPlatform(): void
    {
        $platform = $this->createMock(SQLitePlatform::class);
        $platform->method('getMaxIdentifierLength')->willReturn(30);
        $platform->method('getUnquotedIdentifierFolding')->willReturn(UnquotedIdentifierFolding::LOWER);

        self::assertSame(
            'country_0',
            (new DefaultQuoteStrategy())->getColumnAlias('COUNTRY', 0, $platform),
        );
    }
}
