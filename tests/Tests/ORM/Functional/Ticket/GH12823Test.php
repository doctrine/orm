<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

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
