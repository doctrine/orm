<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\Tests\Models\Quote\Address;
use Doctrine\Tests\Models\Quote\User;
use Doctrine\Tests\OrmFunctionalTestCase;

use function sprintf;

/**
 * ResultSetMappingBuilder::generateSelectClause() must quote the column names
 * that the mapping declares as quoted.
 */
class GH3927Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        $this->useModelSet('quote');

        parent::setUp();
    }

    public function testGenerateSelectClauseQuotesFieldAndJoinColumns(): void
    {
        $user       = new User();
        $user->name = 'jwage';
        $this->_em->persist($user);

        $address       = new Address();
        $address->zip  = '12345';
        $address->user = $user;
        $this->_em->persist($address);

        $this->_em->flush();
        $this->_em->clear();

        $platform = $this->_em->getConnection()->getDatabasePlatform();

        $rsm = new ResultSetMappingBuilder($this->_em);
        $rsm->addRootEntityFromClassMetadata(Address::class, 'a');

        $sql = sprintf(
            'SELECT %s FROM %s a',
            $rsm->generateSelectClause(),
            $platform->quoteSingleIdentifier('quote-address'),
        );

        $result = $this->_em->createNativeQuery($sql, $rsm)->getResult();

        self::assertCount(1, $result);
        self::assertInstanceOf(Address::class, $result[0]);
        self::assertSame('12345', $result[0]->zip);
        self::assertSame($user->id, $result[0]->user->id);
    }

    public function testGenerateSelectClauseQuotesRenamedColumns(): void
    {
        $address      = new Address();
        $address->zip = '54321';
        $this->_em->persist($address);

        $this->_em->flush();
        $this->_em->clear();

        $platform = $this->_em->getConnection()->getDatabasePlatform();

        $rsm = new ResultSetMappingBuilder($this->_em, ResultSetMappingBuilder::COLUMN_RENAMING_INCREMENT);
        $rsm->addRootEntityFromClassMetadata(Address::class, 'a');

        $sql = sprintf(
            'SELECT %s FROM %s a',
            $rsm->generateSelectClause(['a' => 'a']),
            $platform->quoteSingleIdentifier('quote-address'),
        );

        $result = $this->_em->createNativeQuery($sql, $rsm)->getResult();

        self::assertCount(1, $result);
        self::assertSame('54321', $result[0]->zip);
    }
}
