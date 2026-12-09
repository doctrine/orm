<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\ORMInvalidArgumentException;
use Doctrine\Tests\OrmFunctionalTestCase;

final class GH12823Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(GH12823Sample::class);
    }

    private function clearSamples(): void
    {
        foreach ($this->_em->getRepository(GH12823Sample::class)->findAll() as $row) {
            $this->_em->remove($row);
        }

        $this->_em->flush();
        $this->_em->clear();
    }

    private function createSample(): GH12823Sample
    {
        $sample       = new GH12823Sample();
        $sample->tags = ['blue'];

        $this->_em->persist($sample);
        $this->_em->flush();
        $this->_em->clear();

        return $sample;
    }

    public function testScalarInListCandidateIsRejected(): void
    {
        $this->createSample();

        $this->expectException(ORMInvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/simple_array field ".*::\$tags"/');

        $this->_em->getRepository(GH12823Sample::class)->findOneBy(['tags' => ['blue']]);
    }

    public function testScalarEqualityCriterionIsRejected(): void
    {
        $this->createSample();

        $this->expectException(ORMInvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/simple_array field ".*::\$tags"/');

        $this->_em->getRepository(GH12823Sample::class)->findOneBy(['tags' => 'blue']);
    }

    public function testArrayCandidateMatchesExactly(): void
    {
        $this->createSample();

        $result = $this->_em->getRepository(GH12823Sample::class)->findOneBy(['tags' => [['blue']]]);

        self::assertNotNull($result);
        self::assertSame(['blue'], $result->tags);
    }

    public function testNonMatchingArrayCandidateDoesNotMatch(): void
    {
        $this->createSample();

        self::assertNull(
            $this->_em->getRepository(GH12823Sample::class)->findOneBy(['tags' => [['red']]])
        );
    }

    public function testMultiElementArrayCandidateMatchesExactly(): void
    {
        $this->clearSamples();

        $exact        = new GH12823Sample();
        $exact->tags  = ['blue', 'red'];
        $single       = new GH12823Sample();
        $single->tags = ['blue'];

        $this->_em->persist($exact);
        $this->_em->persist($single);
        $this->_em->flush();
        $this->_em->clear();

        // the candidate is a complete array value: it must not match rows
        // storing only one of its elements
        $result = $this->_em->getRepository(GH12823Sample::class)->findBy(['tags' => [['blue', 'red']]]);

        self::assertCount(1, $result);
        self::assertSame(['blue', 'red'], $result[0]->tags);
    }

    public function testSeveralArrayCandidatesMatchAsExactValues(): void
    {
        $this->clearSamples();

        $exact        = new GH12823Sample();
        $exact->tags  = ['blue', 'red'];
        $single       = new GH12823Sample();
        $single->tags = ['blue'];
        $other        = new GH12823Sample();
        $other->tags  = ['green'];

        $this->_em->persist($exact);
        $this->_em->persist($single);
        $this->_em->persist($other);
        $this->_em->flush();
        $this->_em->clear();

        $result = $this->_em->getRepository(GH12823Sample::class)->findBy(['tags' => [['blue', 'red'], ['green']]]);

        self::assertCount(2, $result);
    }

    public function testCriteriaScalarCandidateIsRejected(): void
    {
        $this->createSample();

        $criteria = Criteria::create()->where(Criteria::expr()->in('tags', ['blue']));

        $this->expectException(ORMInvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/simple_array field ".*::\$tags"/');

        $this->_em->getRepository(GH12823Sample::class)->matching($criteria)->count();
    }

    public function testCriteriaArrayCandidateMatchesExactly(): void
    {
        $this->clearSamples();

        $exact        = new GH12823Sample();
        $exact->tags  = ['blue', 'red'];
        $single       = new GH12823Sample();
        $single->tags = ['blue'];

        $this->_em->persist($exact);
        $this->_em->persist($single);
        $this->_em->flush();
        $this->_em->clear();

        $criteria = Criteria::create()->where(Criteria::expr()->in('tags', [['blue', 'red']]));
        $result   = $this->_em->getRepository(GH12823Sample::class)->matching($criteria);

        self::assertCount(1, $result);
        self::assertSame(['blue', 'red'], $result->first()->tags);
    }
}

/** @Entity */
class GH12823Sample
{
    /**
     * @var int
     * @Column(type="integer")
     * @Id
     * @GeneratedValue
     */
    public $id;

    /**
     * @var string[]
     * @Column(type="simple_array")
     */
    public $tags = [];
}
