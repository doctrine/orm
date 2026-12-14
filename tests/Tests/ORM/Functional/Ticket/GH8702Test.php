<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\OrmFunctionalTestCase;

use function defined;

class GH8702Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpEntitySchema([GH8702Record::class]);

        $this->_em->persist(new GH8702Record('before', 5, 2));
        $this->_em->persist(new GH8702Record('target', 20, 2));
        $this->_em->persist(new GH8702Record('after', 35, 2));
        $this->_em->flush();
        $this->_em->clear();
    }

    protected function tearDown(): void
    {
        $this->_em->createQuery('DELETE FROM ' . GH8702Record::class)->execute();

        parent::tearDown();
    }

    public function testSeparateCriteriaCanCompareTheSameField(): void
    {
        $lowerBound = defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create();
        $lowerBound->where(Criteria::expr()->gte('amount', 15));
        $upperBound = defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create();
        $upperBound->where(Criteria::expr()->lte('amount', 25));

        $result = $this->_em->createQueryBuilder()
            ->select('r.label')->from(GH8702Record::class, 'r')
            ->addCriteria($lowerBound)->addCriteria($upperBound)
            ->getQuery()->getSingleScalarResult();

        self::assertSame('target', $result);
    }

    public function testCriteriaCanCompareAFieldWithAnExistingNamedParameter(): void
    {
        $criteria = defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create();
        $criteria->where(Criteria::expr()->lte('amount', 25));

        $result = $this->_em->createQueryBuilder()
            ->select('r.label')->from(GH8702Record::class, 'r')
            ->where('r.amount >= :amount')->setParameter('amount', 15)
            ->addCriteria($criteria)
            ->getQuery()->getSingleScalarResult();

        self::assertSame('target', $result);
    }

    public function testRepeatedFieldDoesNotReuseAnotherFieldsParameter(): void
    {
        $criteria = defined(Criteria::class . '::ASC') ? Criteria::create(true) : Criteria::create();
        $criteria->where(Criteria::expr()->andX(
            Criteria::expr()->gte('amount', 15),
            Criteria::expr()->eq('amount_2', 2),
            Criteria::expr()->lte('amount', 25),
        ));

        $result = $this->_em->createQueryBuilder()
            ->select('r.label')->from(GH8702Record::class, 'r')
            ->addCriteria($criteria)
            ->getQuery()->getSingleScalarResult();

        self::assertSame('target', $result);
    }
}

#[ORM\Entity]
class GH8702Record
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public int $id;

    public function __construct(
        #[ORM\Column]
        public string $label,
        #[ORM\Column]
        public int $amount,
        #[ORM\Column]
        // phpcs:ignore Squiz.NamingConventions.ValidVariableName -- The field must collide with a generated parameter suffix.
        public int $amount_2,
    ) {
    }
}
