<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Embeddable;
use Doctrine\ORM\Mapping\Embedded;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\OneToOne;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;

use function restore_error_handler;
use function serialize;
use function set_error_handler;
use function unserialize;

use const E_WARNING;

/**
 * With the opt-in enabled, the inverse side of a one-to-one association (no FK in its own row,
 * not fetch-joined) is deferred to first access instead of eagerly loaded during hydration.
 * find() is unaffected: the persister already LEFT JOINs the inverse side into one query.
 */
#[Group('GH-lazy-inverse-to-one')]
class LazyInverseOneToOneLoadingTest extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->_em->getConfiguration()->enableLazyInverseToOneAssociations(true);

        $this->createSchemaForModels(
            LazyInverseCustomer::class,
            LazyInverseCart::class,
        );
    }

    private function skipWithoutNativeLazyObjects(): void
    {
        if (! $this->_em->getConfiguration()->isNativeLazyObjectsEnabled()) {
            self::markTestSkipped('Deferred inverse to-one loading requires native lazy objects (PHP 8.4+).');
        }
    }

    private function findCustomerByDql(int $id): LazyInverseCustomer
    {
        return $this->_em
            ->createQuery('SELECT c FROM ' . LazyInverseCustomer::class . ' c WHERE c.id = :id')
            ->setParameter('id', $id)
            ->getSingleResult();
    }

    private function persistCustomer(string $name, bool $withCart): int
    {
        $customer = new LazyInverseCustomer($name);
        $this->_em->persist($customer);
        if ($withCart) {
            $this->_em->persist(new LazyInverseCart($customer));
        }

        $this->_em->flush();
        $id = $customer->id;
        $this->_em->clear();

        return $id;
    }

    public function testInverseSideIsNotLoadedUntilAccessed(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Alice', withCart: true);

        $this->getQueryLog()->reset()->enable();

        $customer = $this->findCustomerByDql($customerId);

        $this->assertQueryCount(1);

        self::assertInstanceOf(LazyInverseCart::class, $customer->cart);
        $this->assertQueryCount(2);
    }

    public function testInverseSideResolvesToNullWhenNoRelatedRowExists(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Bob', withCart: false);

        $this->getQueryLog()->reset()->enable();

        $customer = $this->findCustomerByDql($customerId);
        $this->assertQueryCount(1);

        self::assertNull($customer->cart);
        $this->assertQueryCount(2);
    }

    public function testAccessingALoadedScalarDoesNotTriggerTheInverseLoad(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Carol', withCart: true);

        $this->getQueryLog()->reset()->enable();

        $customer = $this->findCustomerByDql($customerId);

        self::assertSame('Carol', $customer->name);
        $this->assertQueryCount(1);
    }

    public function testNoSpuriousUpdateAfterResolvingTheInverseSide(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Dave', withCart: true);

        $customer = $this->findCustomerByDql($customerId);
        self::assertInstanceOf(LazyInverseCart::class, $customer->cart);

        $this->getQueryLog()->reset()->enable();
        $this->_em->flush();
        $this->assertQueryCount(0);
    }

    public function testUnmodifiedUntouchedInverseSideProducesNoUpdate(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Erin', withCart: true);

        $customer = $this->findCustomerByDql($customerId);
        self::assertSame('Erin', $customer->name);

        $this->getQueryLog()->reset()->enable();
        $this->_em->flush();
        $this->assertQueryCount(0);
    }

    public function testPostLoadForInverseSideFiresOnAccessNotHydration(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Grace', withCart: true);

        $calls = [];
        $this->_em->getEventManager()->addEventListener(
            [Events::postLoad],
            new class ($calls) {
                /** @param list<string> $calls */
                public function __construct(public array &$calls)
                {
                }

                public function postLoad(PostLoadEventArgs $args): void
                {
                    $this->calls[] = $args->getObject()::class;
                }
            },
        );

        $customer = $this->findCustomerByDql($customerId);

        // postLoad for the inverse side fires on access, not during hydration.
        self::assertSame([LazyInverseCustomer::class], $calls);

        self::assertInstanceOf(LazyInverseCart::class, $customer->cart);
        self::assertSame([LazyInverseCustomer::class, LazyInverseCart::class], $calls);
    }

    public function testOwningSideIsUnaffected(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customer = new LazyInverseCustomer('Frank');
        $cart     = new LazyInverseCart($customer);
        $this->_em->persist($customer);
        $this->_em->persist($cart);
        $this->_em->flush();
        $cartId = $cart->id;
        $this->_em->clear();

        $this->getQueryLog()->reset()->enable();
        $cart = $this->_em
            ->createQuery('SELECT c FROM ' . LazyInverseCart::class . ' c WHERE c.id = :id')
            ->setParameter('id', $cartId)
            ->getSingleResult();

        self::assertInstanceOf(LazyInverseCustomer::class, $cart->customer);
        $this->assertQueryCount(1);
    }

    public function testInverseSideStillResolvesAfterClear(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Heidi', withCart: true);

        $customer = $this->findCustomerByDql($customerId);
        $this->_em->clear();

        // Resolves after clear(): the pending mappings live in the initializer, not UoW state.
        self::assertInstanceOf(LazyInverseCart::class, $customer->cart);
    }

    public function testReQueryDoesNotDiscardPendingScalarEdit(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Ivan', withCart: true);

        $customer       = $this->findCustomerByDql($customerId);
        $customer->name = 'Edited';

        // Re-querying returns the same instance without clobbering the unflushed edit.
        $again = $this->findCustomerByDql($customerId);
        self::assertSame($customer, $again);
        self::assertSame('Edited', $again->name);
    }

    public function testFlushDoesNotWarnForOwnerWithEmbeddable(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $this->createSchemaForModels(
            LazyInverseEmbeddedCustomer::class,
            LazyInverseEmbeddedCart::class,
        );

        $customer = new LazyInverseEmbeddedCustomer('Metropolis');
        $this->_em->persist($customer);
        $this->_em->persist(new LazyInverseEmbeddedCart($customer));
        $this->_em->flush();
        $id = $customer->id;
        $this->_em->clear();

        $customer = $this->_em
            ->createQuery('SELECT c FROM ' . LazyInverseEmbeddedCustomer::class . ' c WHERE c.id = :id')
            ->setParameter('id', $id)
            ->getSingleResult();

        // Flush must not warn: the partial-load field list excludes the embeddable root.
        set_error_handler(static function (int $errno, string $errstr): bool {
            throw new RuntimeException($errstr);
        }, E_WARNING);
        try {
            $this->_em->flush();
        } finally {
            restore_error_handler();
        }

        self::assertSame('Metropolis', $customer->address->city);
    }

    public function testPerQueryEagerFetchModeIsHonoured(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Judy', withCart: true);

        $query = $this->_em
            ->createQuery('SELECT c FROM ' . LazyInverseCustomer::class . ' c WHERE c.id = :id')
            ->setParameter('id', $customerId);
        $query->setFetchMode(LazyInverseCustomer::class, 'cart', ClassMetadata::FETCH_EAGER);
        $customer = $query->getSingleResult();

        // A per-query eager fetch mode overrides the lazy mapping, so the cart is already loaded.
        $this->getQueryLog()->reset()->enable();
        self::assertInstanceOf(LazyInverseCart::class, $customer->cart);
        $this->assertQueryCount(0);
    }

    public function testFailedInverseLoadCanBeRetried(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Mallory', withCart: true);

        $listener = new class {
            public bool $shouldThrow = true;

            public function postLoad(PostLoadEventArgs $args): void
            {
                if ($args->getObject() instanceof LazyInverseCart && $this->shouldThrow) {
                    $this->shouldThrow = false;

                    throw new RuntimeException('boom');
                }
            }
        };
        $this->_em->getEventManager()->addEventListener([Events::postLoad], $listener);

        $customer = $this->findCustomerByDql($customerId);

        try {
            $customer->cart;
            self::fail('The first access was expected to throw.');
        } catch (RuntimeException) {
        }

        // A second access retries the load rather than yielding null.
        self::assertInstanceOf(LazyInverseCart::class, $customer->cart);
    }

    public function testNoPhantomUpdateWhenOwningSideHydratedSeparately(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Nancy', withCart: true);

        // Hydrating the owning side separately completes the ghost via its back-reference;
        // this must not leave stale partial-load tracking that fabricates an UPDATE.
        $this->findCustomerByDql($customerId);
        $this->_em->createQuery('SELECT ca FROM ' . LazyInverseCart::class . ' ca')->getResult();

        $this->getQueryLog()->reset()->enable();
        $this->_em->flush();
        $this->assertQueryCount(0);

        // Nor on any later flush.
        $this->_em->flush();
        $this->assertQueryCount(0);
    }

    public function testSerializingAnUnresolvedGhostKeepsItsInverseSide(): void
    {
        $this->skipWithoutNativeLazyObjects();

        $customerId = $this->persistCustomer('Olivia', withCart: true);

        // The unaccessed inverse side must survive the serialize round trip, not become null.
        $customer = $this->findCustomerByDql($customerId);
        $restored = unserialize(serialize($customer));

        self::assertInstanceOf(LazyInverseCart::class, $restored->cart);
    }
}

#[Entity]
class LazyInverseCustomer
{
    /** @var int */
    #[Id]
    #[Column(type: 'integer')]
    #[GeneratedValue]
    public $id;

    #[OneToOne(targetEntity: LazyInverseCart::class, mappedBy: 'customer')]
    public LazyInverseCart|null $cart = null;

    public function __construct(
        #[Column(type: 'string')]
        public string $name,
    ) {
    }
}

#[Entity]
class LazyInverseCart
{
    /** @var int */
    #[Id]
    #[Column(type: 'integer')]
    #[GeneratedValue]
    public $id;

    #[OneToOne(targetEntity: LazyInverseCustomer::class, inversedBy: 'cart')]
    #[JoinColumn(nullable: false)]
    public LazyInverseCustomer $customer;

    public function __construct(LazyInverseCustomer $customer)
    {
        $this->customer = $customer;
        $customer->cart = $this;
    }
}

#[Embeddable]
class LazyInverseAddress
{
    public function __construct(
        #[Column(type: 'string')]
        public string $city,
    ) {
    }
}

#[Entity]
class LazyInverseEmbeddedCustomer
{
    /** @var int */
    #[Id]
    #[Column(type: 'integer')]
    #[GeneratedValue]
    public $id;

    #[Embedded(class: LazyInverseAddress::class)]
    public LazyInverseAddress $address;

    #[OneToOne(targetEntity: LazyInverseEmbeddedCart::class, mappedBy: 'customer')]
    public LazyInverseEmbeddedCart|null $cart = null;

    public function __construct(string $city)
    {
        $this->address = new LazyInverseAddress($city);
    }
}

#[Entity]
class LazyInverseEmbeddedCart
{
    /** @var int */
    #[Id]
    #[Column(type: 'integer')]
    #[GeneratedValue]
    public $id;

    #[OneToOne(targetEntity: LazyInverseEmbeddedCustomer::class, inversedBy: 'cart')]
    #[JoinColumn(nullable: false)]
    public LazyInverseEmbeddedCustomer $customer;

    public function __construct(LazyInverseEmbeddedCustomer $customer)
    {
        $this->customer = $customer;
        $customer->cart = $this;
    }
}
