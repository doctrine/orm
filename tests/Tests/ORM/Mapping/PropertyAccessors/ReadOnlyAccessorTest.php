<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Mapping\PropertyAccessors;

use Doctrine\ORM\Mapping\PropertyAccessors\PropertyAccessorFactory;
use Doctrine\ORM\Mapping\PropertyAccessors\ReadonlyAccessor;
use Doctrine\Tests\OrmTestCase;
use LogicException;

class ReadOnlyAccessorTest extends OrmTestCase
{
    public function testReadOnlyProperty(): void
    {
        $object   = new ReadOnlyClass();
        $accessor = PropertyAccessorFactory::createPropertyAccessor(ReadOnlyClass::class, 'property');

        $this->assertInstanceOf(ReadonlyAccessor::class, $accessor);

        $accessor->setValue($object, 1);

        $this->assertEquals($object->property, 1);
        $this->assertEquals(1, $accessor->getValue($object));
    }

    public function testReadOnlyPropertyOnlyOnce(): void
    {
        $object   = new ReadOnlyClass();
        $accessor = PropertyAccessorFactory::createPropertyAccessor(ReadOnlyClass::class, 'property');

        $this->assertInstanceOf(ReadonlyAccessor::class, $accessor);

        $accessor->setValue($object, 1);
        $this->expectException(LogicException::class);
        $accessor->setValue($object, 2);
    }

    public function testInheritedReadOnlyProperties(): void
    {
        $object            = new ReadOnlyChildClass();
        $publicAccessor    = PropertyAccessorFactory::createPropertyAccessor(ReadOnlyChildClass::class, 'property');
        $protectedAccessor = PropertyAccessorFactory::createPropertyAccessor(ReadOnlyChildClass::class, 'protectedProperty');

        $this->assertInstanceOf(ReadonlyAccessor::class, $publicAccessor);
        $this->assertInstanceOf(ReadonlyAccessor::class, $protectedAccessor);

        $publicAccessor->setValue($object, 1);
        $protectedAccessor->setValue($object, 'secret');

        $this->assertSame(1, $object->property);
        $this->assertSame(1, $publicAccessor->getValue($object));
        $this->assertSame('secret', $object->getProtectedProperty());
        $this->assertSame('secret', $protectedAccessor->getValue($object));
    }
}

class ReadOnlyClass
{
    public readonly int $property;
    protected readonly string $protectedProperty;

    public function getProtectedProperty(): string
    {
        return $this->protectedProperty;
    }
}

class ReadOnlyChildClass extends ReadOnlyClass
{
}
