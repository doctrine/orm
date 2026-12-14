<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\Tests\Mocks\CompatibilityType;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

use function strrev;

#[Group('GH8181')]
final class GH8181Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::registerDbalType(GH8181ReversedIdType::class, GH8181ReversedIdType::class);

        $this->setUpEntitySchema([GH8181Entity::class]);

        $this->_em->createQuery('DELETE FROM ' . GH8181Entity::class)->execute();

        $this->_em->persist(new GH8181Entity(new GH8181ReversedId('abc')));
        $this->_em->flush();
        $this->_em->clear();
    }

    public function testEntityParameterIsConvertedWithTheTypeOfItsIdentifier(): void
    {
        $entity = $this->_em->find(GH8181Entity::class, new GH8181ReversedId('abc'));

        $result = $this->_em
            ->createQuery('SELECT e FROM ' . GH8181Entity::class . ' e WHERE e = :entity')
            ->setParameter('entity', $entity)
            ->getOneOrNullResult();

        self::assertSame($entity, $result);
    }

    public function testEntityParameterOfNativeQueryIsConvertedWithTheTypeOfItsIdentifier(): void
    {
        $entity = $this->_em->find(GH8181Entity::class, new GH8181ReversedId('abc'));

        $rsm = new ResultSetMappingBuilder($this->_em);
        $rsm->addRootEntityFromClassMetadata(GH8181Entity::class, 'e');

        $result = $this->_em
            ->createNativeQuery('SELECT ' . $rsm->generateSelectClause(['e' => 'e']) . ' FROM GH8181Entity e WHERE e.id = :entity', $rsm)
            ->setParameter('entity', $entity)
            ->getOneOrNullResult();

        self::assertSame($entity, $result);
    }

    public function testHydrationCacheKeyDependsOnTheTypeThatIsBound(): void
    {
        $entity = $this->_em->find(GH8181Entity::class, new GH8181ReversedId('abc'));
        $cache  = new ArrayAdapter();

        $byEntity = $this->createHydrationCachedQuery($cache)->setParameter('entity', $entity);
        $byRawId  = $this->createHydrationCachedQuery($cache)->setParameter('entity', $entity->id);

        self::assertCount(1, $byEntity->getResult());
        self::assertCount(0, $byRawId->getResult());
    }

    public function testHydrationCacheKeyDependsOnTheTypeThatIsBoundWithRawIdFirst(): void
    {
        $entity = $this->_em->find(GH8181Entity::class, new GH8181ReversedId('abc'));
        $cache  = new ArrayAdapter();

        $byRawId  = $this->createHydrationCachedQuery($cache)->setParameter('entity', $entity->id);
        $byEntity = $this->createHydrationCachedQuery($cache)->setParameter('entity', $entity);

        self::assertCount(0, $byRawId->getResult());
        self::assertCount(1, $byEntity->getResult());
    }

    public function testResultCacheKeyDependsOnTheTypeThatIsBound(): void
    {
        $entity = $this->_em->find(GH8181Entity::class, new GH8181ReversedId('abc'));
        $cache  = new ArrayAdapter();
        $dql    = 'SELECT e.id FROM ' . GH8181Entity::class . ' e WHERE e = :entity';

        $byEntity = $this->_em->createQuery($dql)
            ->setResultCache($cache)
            ->setParameter('entity', $entity);
        $byRawId  = $this->_em->createQuery($dql)
            ->setResultCache($cache)
            ->setParameter('entity', $entity->id);

        self::assertCount(1, $byEntity->getResult());
        self::assertCount(0, $byRawId->getResult());
    }

    private function createHydrationCachedQuery(ArrayAdapter $cache): Query
    {
        return $this->_em
            ->createQuery('SELECT e FROM ' . GH8181Entity::class . ' e WHERE e = :entity')
            ->setHydrationCacheProfile(new QueryCacheProfile(0, null, $cache));
    }
}

final class GH8181ReversedId
{
    public function __construct(public string $value)
    {
    }

    public function __toString(): string
    {
        return $this->value;
    }
}

final class GH8181ReversedIdType extends Type
{
    use CompatibilityType;

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 20]);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): string|null
    {
        return $value === null ? null : strrev($value->value);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): GH8181ReversedId|null
    {
        return $value === null ? null : new GH8181ReversedId(strrev($value));
    }

    public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }
}

#[Entity]
class GH8181Entity
{
    public function __construct(
        #[Id]
        #[Column(type: GH8181ReversedIdType::class)]
        public GH8181ReversedId $id,
    ) {
    }
}
