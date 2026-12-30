<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\Group;

use function array_keys;

#[Group('GH-12420')]
class GH12420Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(GH12420Entity::class);
    }

    public function testUnchangedBigIntIsNotReportedAsChanged(): void
    {
        $entity          = new GH12420Entity();
        $entity->id      = '1';
        $entity->number  = '42';
        $entity->counter = 7;

        $this->_em->persist($entity);
        $this->_em->flush();
        $this->_em->clear();

        $entity = $this->_em->find(GH12420Entity::class, '1');
        self::assertInstanceOf(GH12420Entity::class, $entity);

        $uow = $this->_em->getUnitOfWork();
        $uow->computeChangeSets();

        self::assertSame([], $uow->getEntityChangeSet($entity));

        $uow->recomputeSingleEntityChangeSet($this->_em->getClassMetadata(GH12420Entity::class), $entity);

        self::assertSame([], $uow->getEntityChangeSet($entity));
        self::assertFalse($uow->isScheduledForUpdate($entity));
    }

    public function testChangedBigIntIsStillReportedAsChanged(): void
    {
        $entity          = new GH12420Entity();
        $entity->id      = '2';
        $entity->number  = '42';
        $entity->counter = 7;

        $this->_em->persist($entity);
        $this->_em->flush();
        $this->_em->clear();

        $entity = $this->_em->find(GH12420Entity::class, '2');
        self::assertInstanceOf(GH12420Entity::class, $entity);

        $entity->number = '43';

        $uow = $this->_em->getUnitOfWork();
        $uow->computeChangeSets();

        self::assertSame(['number'], array_keys($uow->getEntityChangeSet($entity)));

        $this->_em->flush();
        $this->_em->clear();

        self::assertSame('43', $this->_em->find(GH12420Entity::class, '2')->number);
    }
}

#[ORM\Entity]
class GH12420Entity
{
    #[ORM\Id]
    #[ORM\Column(type: Types::BIGINT)]
    public string $id;

    #[ORM\Column(type: Types::BIGINT)]
    public string $number;

    #[ORM\Column(type: Types::BIGINT)]
    public int $counter;
}
