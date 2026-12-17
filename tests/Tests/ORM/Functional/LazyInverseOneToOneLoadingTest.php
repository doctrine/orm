<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\OneToOne;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The inverse side of a one-to-one association has no foreign key in its own row. When it
 * is not fetch-joined (e.g. a plain DQL select), it was historically loaded eagerly during
 * hydration — one extra SELECT per row, even when the association was never used. With
 * native lazy objects the owner is hydrated as a lazy ghost instead, deferring that SELECT
 * until the property is read and still resolving correctly to the related entity or null.
 *
 * find() by identifier is unaffected: the persister already LEFT JOINs the inverse side
 * into a single query there, so there is no extra query to defer.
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
