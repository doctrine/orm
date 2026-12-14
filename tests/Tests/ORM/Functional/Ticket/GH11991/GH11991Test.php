<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

use function assert;
use function serialize;
use function unserialize;

/** @see https://github.com/doctrine/orm/issues/11991 */
final class GH11991Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(
            BaseInvoice::class,
            Invoice::class,
            JoinedBaseInvoice::class,
            JoinedInvoice::class,
        );
    }

    public function testHydrateReadonlyPropertiesFromSuperclassOfEmbeddable(): void
    {
        $invoice = new Invoice(
            1,
            new TaxValidityPeriod('2026-01-01', '2026-12-31', 'FY2026'),
            new SimplePeriod('Q1'),
            new PlainPeriod('EU', 'Standard'),
            new NestedContainer(
                new TaxValidityPeriod('2027-01-01', '2027-12-31', 'FY2027'),
                new SimplePeriod('N1'),
            ),
        );

        $this->_em->persist($invoice);
        $this->_em->flush();
        $this->_em->clear();

        $hydrated = $this->_em->find(Invoice::class, 1);
        self::assertInstanceOf(Invoice::class, $hydrated);
        self::assertInstanceOf(TaxValidityPeriod::class, $hydrated->validity);
        self::assertSame('2026-01-01', $hydrated->validity->getFrom());
        self::assertSame('2026-12-31', $hydrated->validity->getTo());
        self::assertSame('FY2026', $hydrated->validity->label);
        self::assertInstanceOf(SimplePeriod::class, $hydrated->simplePeriod);
        self::assertSame('Q1', $hydrated->simplePeriod->code);
        self::assertInstanceOf(PlainPeriod::class, $hydrated->plainPeriod);
        self::assertSame('EU', $hydrated->plainPeriod->getRegion());
        self::assertSame('Standard', $hydrated->plainPeriod->label);
        self::assertInstanceOf(NestedContainer::class, $hydrated->nestedContainer);
        self::assertInstanceOf(TaxValidityPeriod::class, $hydrated->nestedContainer->getNestedPeriod());
        self::assertSame('2027-01-01', $hydrated->nestedContainer->getNestedPeriod()->getFrom());
        self::assertSame('2027-12-31', $hydrated->nestedContainer->getNestedPeriod()->getTo());
        self::assertSame('FY2027', $hydrated->nestedContainer->getNestedPeriod()->label);
        self::assertInstanceOf(SimplePeriod::class, $hydrated->nestedContainer->directNestedPeriod);
        self::assertSame('N1', $hydrated->nestedContainer->directNestedPeriod->code);
    }

    public function testWakeupReflectionAfterSerializationPreservesSuperclassAndInheritedEmbeddableAccessors(): void
    {
        $metadata = $this->_em->getClassMetadata(Invoice::class);
        self::assertSame(Timeframe::class, $metadata->fieldMappings['validity.from']->declared);
        self::assertSame(BaseInvoice::class, $metadata->fieldMappings['simplePeriod.code']->declared);
        self::assertSame(BaseInvoice::class, $metadata->fieldMappings['plainPeriod.region']->declared);
        self::assertSame(
            BaseNestedContainer::class,
            $metadata->embeddedClasses['nestedContainer.nestedPeriod']->declared,
        );
        self::assertSame(
            BaseInvoice::class,
            $metadata->embeddedClasses['nestedContainer.directNestedPeriod']->declared,
        );
        self::assertSame(Timeframe::class, $metadata->fieldMappings['nestedContainer.nestedPeriod.from']->declared);

        $unserialized = unserialize(serialize($metadata));
        assert($unserialized instanceof ClassMetadata);
        $unserialized->wakeupReflection(new RuntimeReflectionService());

        $invoice = $unserialized->newInstance();
        $unserialized->propertyAccessors['validity.from']->setValue($invoice, '2026-01-01');
        $unserialized->propertyAccessors['validity.to']->setValue($invoice, '2026-12-31');
        $unserialized->propertyAccessors['validity.label']->setValue($invoice, 'FY2026');
        $unserialized->propertyAccessors['simplePeriod.code']->setValue($invoice, 'Q1');
        $unserialized->propertyAccessors['plainPeriod.region']->setValue($invoice, 'EU');
        $unserialized->propertyAccessors['plainPeriod.label']->setValue($invoice, 'Standard');
        $unserialized->propertyAccessors['nestedContainer.nestedPeriod.from']->setValue($invoice, '2027-01-01');
        $unserialized->propertyAccessors['nestedContainer.nestedPeriod.to']->setValue($invoice, '2027-12-31');
        $unserialized->propertyAccessors['nestedContainer.nestedPeriod.label']->setValue($invoice, 'FY2027');
        $unserialized->propertyAccessors['nestedContainer.directNestedPeriod.code']->setValue($invoice, 'N1');

        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertInstanceOf(TaxValidityPeriod::class, $invoice->validity);
        self::assertSame('2026-01-01', $invoice->validity->getFrom());
        self::assertSame('2026-12-31', $invoice->validity->getTo());
        self::assertSame('FY2026', $invoice->validity->label);
        self::assertInstanceOf(SimplePeriod::class, $invoice->simplePeriod);
        self::assertSame('Q1', $invoice->simplePeriod->code);
        self::assertInstanceOf(PlainPeriod::class, $invoice->plainPeriod);
        self::assertSame('EU', $invoice->plainPeriod->getRegion());
        self::assertSame('Standard', $invoice->plainPeriod->label);
        self::assertInstanceOf(NestedContainer::class, $invoice->nestedContainer);
        self::assertInstanceOf(TaxValidityPeriod::class, $invoice->nestedContainer->getNestedPeriod());
        self::assertSame('2027-01-01', $invoice->nestedContainer->getNestedPeriod()->getFrom());
        self::assertSame('2027-12-31', $invoice->nestedContainer->getNestedPeriod()->getTo());
        self::assertSame('FY2027', $invoice->nestedContainer->getNestedPeriod()->label);
        self::assertInstanceOf(SimplePeriod::class, $invoice->nestedContainer->directNestedPeriod);
        self::assertSame('N1', $invoice->nestedContainer->directNestedPeriod->code);
    }

    public function testPartialQueryHydratesNestedPrivateReadonlyEmbeddableFromSuperclass(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $invoice = new Invoice(
            2,
            new TaxValidityPeriod('2026-02-01', '2026-02-28', 'Feb2026'),
            new SimplePeriod('Q1'),
            new PlainPeriod('US', 'Reduced'),
            new NestedContainer(
                new TaxValidityPeriod('2027-02-01', '2027-02-28', 'Feb2027'),
                new SimplePeriod('N2'),
            ),
        );

        $this->_em->persist($invoice);
        $this->_em->flush();
        $this->_em->clear();

        $uow     = $this->_em->getUnitOfWork();
        $partial = $this->_em
            ->createQuery('SELECT PARTIAL i.{id, validity.from} FROM ' . Invoice::class . ' i WHERE i.id = 2')
            ->getSingleResult();

        self::assertInstanceOf(Invoice::class, $partial);
        self::assertTrue($uow->isUninitializedObject($partial));
        self::assertSame('2026-02-01', $partial->validity->getFrom());
        self::assertTrue($uow->isUninitializedObject($partial));

        self::assertSame('2027-02-01', $partial->nestedContainer->getNestedPeriod()->getFrom());
        self::assertFalse($uow->isUninitializedObject($partial));
        self::assertSame('Feb2027', $partial->nestedContainer->getNestedPeriod()->label);
        self::assertSame('N2', $partial->nestedContainer->directNestedPeriod->code);
        self::assertSame('US', $partial->plainPeriod->getRegion());
    }

    public function testJoinedInheritanceHydratesAndSerializesSuperclassEmbeddables(): void
    {
        $invoice = new JoinedInvoice(
            10,
            new TaxValidityPeriod('2026-03-01', '2026-03-31', 'Mar2026'),
            new SimplePeriod('Q2'),
            new PlainPeriod('APAC', 'Enterprise'),
            new NestedContainer(
                new TaxValidityPeriod('2027-03-01', '2027-03-31', 'Mar2027'),
                new SimplePeriod('N3'),
            ),
            'INV-10',
        );

        $this->_em->persist($invoice);
        $this->_em->flush();
        $this->_em->clear();

        $hydrated = $this->_em->find(JoinedInvoice::class, 10);
        self::assertInstanceOf(JoinedInvoice::class, $hydrated);
        self::assertSame('INV-10', $hydrated->reference);
        self::assertSame('2026-03-01', $hydrated->getValidity()->getFrom());
        self::assertSame('2026-03-31', $hydrated->getValidity()->getTo());
        self::assertSame('Mar2026', $hydrated->getValidity()->label);
        self::assertSame('Q2', $hydrated->getSimplePeriod()->code);
        self::assertSame('APAC', $hydrated->getPlainPeriod()->getRegion());
        self::assertSame('Enterprise', $hydrated->getPlainPeriod()->label);
        self::assertSame('2027-03-01', $hydrated->getNestedContainer()->getNestedPeriod()->getFrom());
        self::assertSame('2027-03-31', $hydrated->getNestedContainer()->getNestedPeriod()->getTo());
        self::assertSame('Mar2027', $hydrated->getNestedContainer()->getNestedPeriod()->label);
        self::assertSame('N3', $hydrated->getNestedContainer()->directNestedPeriod->code);

        $metadata = $this->_em->getClassMetadata(JoinedInvoice::class);
        self::assertSame(Timeframe::class, $metadata->fieldMappings['validity.from']->declared);
        self::assertSame(JoinedBaseInvoice::class, $metadata->fieldMappings['simplePeriod.code']->declared);
        self::assertSame(JoinedBaseInvoice::class, $metadata->fieldMappings['plainPeriod.region']->declared);
        self::assertSame(
            BaseNestedContainer::class,
            $metadata->embeddedClasses['nestedContainer.nestedPeriod']->declared,
        );
        self::assertSame(
            JoinedBaseInvoice::class,
            $metadata->embeddedClasses['nestedContainer.directNestedPeriod']->declared,
        );

        $unserialized = unserialize(serialize($metadata));
        assert($unserialized instanceof ClassMetadata);
        $unserialized->wakeupReflection(new RuntimeReflectionService());

        $rebuilt = $unserialized->newInstance();
        $unserialized->propertyAccessors['validity.from']->setValue($rebuilt, '2026-03-01');
        $unserialized->propertyAccessors['simplePeriod.code']->setValue($rebuilt, 'Q2');
        $unserialized->propertyAccessors['plainPeriod.region']->setValue($rebuilt, 'APAC');
        $unserialized->propertyAccessors['nestedContainer.nestedPeriod.from']->setValue($rebuilt, '2027-03-01');
        $unserialized->propertyAccessors['nestedContainer.directNestedPeriod.code']->setValue($rebuilt, 'N3');

        self::assertInstanceOf(JoinedInvoice::class, $rebuilt);
        self::assertSame('2026-03-01', $rebuilt->getValidity()->getFrom());
        self::assertSame('Q2', $rebuilt->getSimplePeriod()->code);
        self::assertSame('APAC', $rebuilt->getPlainPeriod()->getRegion());
        self::assertSame('2027-03-01', $rebuilt->getNestedContainer()->getNestedPeriod()->getFrom());
        self::assertSame('N3', $rebuilt->getNestedContainer()->directNestedPeriod->code);
    }

    public function testPartialQueryOnJoinedInheritanceHydratesNestedSuperclassEmbeddable(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            $this->markTestSkipped('Test requires native lazy objects to be enabled.');
        }

        $invoice = new JoinedInvoice(
            11,
            new TaxValidityPeriod('2026-03-01', '2026-03-31', 'Mar2026'),
            new SimplePeriod('Q2'),
            new PlainPeriod('APAC', 'Enterprise'),
            new NestedContainer(
                new TaxValidityPeriod('2027-03-01', '2027-03-31', 'Mar2027'),
                new SimplePeriod('N4'),
            ),
            'INV-11',
        );

        $this->_em->persist($invoice);
        $this->_em->flush();
        $this->_em->clear();

        $uow     = $this->_em->getUnitOfWork();
        $fromDql = $this->_em
            ->createQuery('SELECT PARTIAL j.{id} FROM ' . JoinedInvoice::class . ' j WHERE j.id = 11')
            ->getSingleResult();

        self::assertInstanceOf(JoinedInvoice::class, $fromDql);
        self::assertTrue($uow->isUninitializedObject($fromDql));
        self::assertSame('2027-03-01', $fromDql->getNestedContainer()->getNestedPeriod()->getFrom());
        self::assertFalse($uow->isUninitializedObject($fromDql));
        self::assertSame('Mar2027', $fromDql->getNestedContainer()->getNestedPeriod()->label);
        self::assertSame('N4', $fromDql->getNestedContainer()->directNestedPeriod->code);
        self::assertSame('2026-03-01', $fromDql->getValidity()->getFrom());
        self::assertSame('APAC', $fromDql->getPlainPeriod()->getRegion());
        self::assertSame('INV-11', $fromDql->reference);
    }

    #[IgnoreDeprecations]
    public function testLegacyReflectionFieldsHydrateSuperclassAndInheritedEmbeddables(): void
    {
        $metadata = $this->_em->getClassMetadata(Invoice::class);
        $invoice  = $metadata->newInstance();

        $metadata->reflFields['validity.from']->setValue($invoice, '2026-01-01');
        $metadata->reflFields['plainPeriod.region']->setValue($invoice, 'EU');
        $metadata->reflFields['simplePeriod.code']->setValue($invoice, 'Q1');

        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertSame('2026-01-01', $metadata->reflFields['validity.from']->getValue($invoice));
        self::assertSame('2026-01-01', $invoice->validity->getFrom());
        self::assertSame('EU', $metadata->reflFields['plainPeriod.region']->getValue($invoice));
        self::assertSame('EU', $invoice->plainPeriod->getRegion());
        self::assertSame('Q1', $metadata->reflFields['simplePeriod.code']->getValue($invoice));
        self::assertSame('Q1', $invoice->simplePeriod->code);
    }
}
