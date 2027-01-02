<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Closure;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\ORMInvalidArgumentException;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhp;
use ReflectionClass;

use function bin2hex;
use function random_bytes;

#[RequiresPhp('>=8.4.0')]
class PersistLazyObjectTest extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(LazyObjectCustomer::class, LazyObjectAddress::class, LazyObjectCountry::class);
    }

    public function testNestedLazyObjectsArePersisted(): void
    {
        $customer          = new LazyObjectCustomer();
        $customer->address = $this->createLazyAddress('Lyon', 'France');

        $this->_em->persist($customer);
        $this->_em->flush();

        $this->assertStoredAddress($customer, 'Lyon', 'France');
    }

    public function testLazyObjectsAssignedToManagedEntityArePersisted(): void
    {
        $customer = new LazyObjectCustomer();

        $this->_em->persist($customer);
        $this->_em->flush();

        $customer->address = $this->createLazyAddress('Lyon', 'France');

        $this->_em->flush();

        $this->assertStoredAddress($customer, 'Lyon', 'France');
    }

    public function testLazyObjectsAddedToCollectionArePersisted(): void
    {
        $customer = new LazyObjectCustomer();

        $this->_em->persist($customer);
        $this->_em->flush();

        $customer->formerAddresses->add($this->createLazyAddress('Lyon', 'France'));

        $this->_em->flush();
        $this->_em->clear();

        $address = $this->_em->find(LazyObjectCustomer::class, $customer->id)->formerAddresses[0];

        self::assertSame('Lyon', $address->city);
        self::assertSame('France', $address->country->name);
    }

    public function testLazyObjectFoundWithoutCascadePersistIsReported(): void
    {
        $customer = new LazyObjectCustomer();

        $this->_em->persist($customer);
        $this->_em->flush();

        $customer->birthCountry = $this->createLazyCountry('France');

        $this->expectException(ORMInvalidArgumentException::class);
        $this->expectExceptionMessage('A new entity was found through the relationship \'' . LazyObjectCustomer::class . '#birthCountry\' that was not configured to cascade persist operations');

        $this->_em->flush();
    }

    public function testReferencesAreNotInitialized(): void
    {
        $country       = new LazyObjectCountry();
        $country->name = 'France';
        $customer      = new LazyObjectCustomer();

        $this->_em->persist($country);
        $this->_em->persist($customer);
        $this->_em->flush();
        $this->_em->clear();

        $customer               = $this->_em->find(LazyObjectCustomer::class, $customer->id);
        $customer->birthCountry = $this->_em->getReference(LazyObjectCountry::class, $country->id);

        $this->_em->flush();

        self::assertTrue($this->isUninitializedObject($customer->birthCountry));
        $this->_em->clear();
        self::assertSame('France', $this->_em->find(LazyObjectCustomer::class, $customer->id)->birthCountry->name);
    }

    #[Group('non-cacheable')]
    public function testRemovedReferencesAreNotPersistedAgain(): void
    {
        $country       = new LazyObjectCountry();
        $country->name = 'France';
        $customer      = new LazyObjectCustomer();

        $customer->birthCountry = $country;

        $this->_em->persist($country);
        $this->_em->persist($customer);
        $this->_em->flush();
        $this->_em->clear();

        $countryId = $country->id;
        $customer  = $this->_em->find(LazyObjectCustomer::class, $customer->id);

        $this->_em->remove($customer->birthCountry);
        $this->_em->flush();

        $customer->name = 'Jane';

        $this->_em->flush();

        self::assertTrue($this->isUninitializedObject($customer->birthCountry));
        self::assertNull($this->_em->find(LazyObjectCountry::class, $countryId));
    }

    private function assertStoredAddress(LazyObjectCustomer $customer, string $city, string $country): void
    {
        $this->_em->clear();

        $address = $this->_em->find(LazyObjectCustomer::class, $customer->id)->address;

        self::assertSame($city, $address->city);
        self::assertSame($country, $address->country->name);
    }

    private function createLazyAddress(string $city, string $country): LazyObjectAddress
    {
        return $this->createLazyObject(LazyObjectAddress::class, function (LazyObjectAddress $address) use ($city, $country): void {
            $address->__construct();
            $address->city    = $city;
            $address->country = $this->createLazyCountry($country);
        });
    }

    private function createLazyCountry(string $name): LazyObjectCountry
    {
        return $this->createLazyObject(LazyObjectCountry::class, static function (LazyObjectCountry $country) use ($name): void {
            $country->name = $name;
        });
    }

    /**
     * @param class-string<T>  $class
     * @param Closure(T): void $initializer
     *
     * @return T
     *
     * @template T of object
     */
    private function createLazyObject(string $class, Closure $initializer): object
    {
        return (new ReflectionClass($class))->newLazyGhost($initializer);
    }
}

#[ORM\Entity]
class LazyObjectCustomer
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\Column]
    public string $name = '';

    #[ORM\ManyToOne(cascade: ['persist'])]
    public LazyObjectAddress|null $address = null;

    /** @var Collection<int, LazyObjectAddress> */
    #[ORM\ManyToMany(targetEntity: LazyObjectAddress::class, cascade: ['persist'])]
    public Collection $formerAddresses;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public LazyObjectCountry|null $birthCountry = null;

    public function __construct()
    {
        $this->formerAddresses = new ArrayCollection();
    }
}

#[ORM\Entity]
class LazyObjectAddress
{
    #[ORM\Id]
    #[ORM\Column(length: 16)]
    public string $id;

    #[ORM\Column]
    public string $city;

    #[ORM\ManyToOne(cascade: ['persist'])]
    public LazyObjectCountry|null $country = null;

    public function __construct()
    {
        $this->id = bin2hex(random_bytes(8));
    }
}

#[ORM\Entity]
class LazyObjectCountry
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\Column]
    public string $name;
}
