<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Tools\Console\EntityManagerProvider;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Doctrine\ORM\Tools\Console\EntityManagerProvider;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\ManagerRegistryFromManagerProvider;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\UnknownManagerException;
use Doctrine\Tests\ORM\Tools\Console\Fixtures\MultipleManagerProvider;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

use function in_array;

#[CoversClass(ManagerRegistryFromManagerProvider::class)]
final class ManagerRegistryFromManagerProviderTest extends TestCase
{
    public function testManagersAreListedWithTheDefaultOneFirst(): void
    {
        $mainConnection  = $this->createStub(Connection::class);
        $mainManager     = $this->createManager(connection: $mainConnection);
        $auditConnection = $this->createStub(Connection::class);
        $auditManager    = $this->createManager(connection: $auditConnection);

        $registry = new ManagerRegistryFromManagerProvider(
            new MultipleManagerProvider(['audit' => $auditManager, 'main' => $mainManager], 'main'),
        );

        self::assertSame('main', $registry->getDefaultManagerName());
        self::assertSame(['main' => 'main', 'audit' => 'audit'], $registry->getManagerNames());
        self::assertSame(['main' => $mainManager, 'audit' => $auditManager], $registry->getManagers());
        self::assertSame($mainManager, $registry->getManager());
        self::assertSame($mainManager, $registry->getManager('main'));
        self::assertSame($auditManager, $registry->getManager('audit'));

        self::assertSame('main', $registry->getDefaultConnectionName());
        self::assertSame(['main' => 'main', 'audit' => 'audit'], $registry->getConnectionNames());
        self::assertSame(['main' => $mainConnection, 'audit' => $auditConnection], $registry->getConnections());
        self::assertSame($mainConnection, $registry->getConnection());
        self::assertSame($auditConnection, $registry->getConnection('audit'));
    }

    public function testManagerNamedLikeTheFallbackIsLookedUpInTheProvider(): void
    {
        $mainManager    = $this->createManager();
        $defaultManager = $this->createManager();

        $registry = new ManagerRegistryFromManagerProvider(
            new MultipleManagerProvider(['main' => $mainManager, 'default' => $defaultManager], 'main'),
        );

        self::assertSame($mainManager, $registry->getManager());
        self::assertSame($defaultManager, $registry->getManager('default'));
    }

    public function testProviderWithoutTheNameMethodsOnlyExposesTheDefaultManagerAsDefault(): void
    {
        $defaultManager = $this->createManager();

        // A test double of the interface does not have the getDefaultManagerName() and getEntityManagerNames() methods
        $provider = $this->createMock(EntityManagerProvider::class);
        $provider->method('getDefaultManager')->willReturn($defaultManager);
        $provider->expects(self::never())->method('getManager');

        $registry = new ManagerRegistryFromManagerProvider($provider);

        self::assertSame('default', $registry->getDefaultManagerName());
        self::assertSame(['default' => 'default'], $registry->getManagerNames());
        self::assertSame(['default' => $defaultManager], $registry->getManagers());
        self::assertSame($defaultManager, $registry->getManager());
        self::assertSame($defaultManager, $registry->getManager('default'));
    }

    public function testProviderWithoutTheNameMethodsLooksUpOtherNames(): void
    {
        $otherManager = $this->createManager();

        $provider = $this->createMock(EntityManagerProvider::class);
        $provider->expects(self::once())
            ->method('getManager')
            ->with('other')
            ->willReturn($otherManager);

        $registry = new ManagerRegistryFromManagerProvider($provider);

        self::assertSame($otherManager, $registry->getManager('other'));
    }

    public function testManagerForClassIsTheFirstManagerForWhichTheClassIsNotTransient(): void
    {
        $mainManager  = $this->createManager(entityClasses: [self::class]);
        $auditManager = $this->createManager(entityClasses: [self::class, stdClass::class]);

        $registry = new ManagerRegistryFromManagerProvider(
            new MultipleManagerProvider(['main' => $mainManager, 'audit' => $auditManager], 'main'),
        );

        self::assertSame($mainManager, $registry->getManagerForClass(self::class));
        self::assertSame($auditManager, $registry->getManagerForClass(stdClass::class));
    }

    public function testManagerForClassDoesNotBuildTheManagersAfterTheOneItFinds(): void
    {
        $mainManager = $this->createManager(entityClasses: [self::class]);

        // The "broken" manager cannot be built
        $registry = new ManagerRegistryFromManagerProvider(
            new MultipleManagerProvider(['main' => $mainManager], 'main', ['main', 'broken']),
        );

        self::assertSame($mainManager, $registry->getManagerForClass(self::class));

        $this->expectException(UnknownManagerException::class);

        $registry->getManagerForClass(stdClass::class);
    }

    public function testRepositoryIsFetchedFromTheManagerOfTheClassOrTheGivenManager(): void
    {
        $mainRepository  = $this->createStub(EntityRepository::class);
        $mainManager     = $this->createManager(entityClasses: [self::class], repository: $mainRepository);
        $auditRepository = $this->createStub(EntityRepository::class);
        $auditManager    = $this->createManager(entityClasses: [stdClass::class], repository: $auditRepository);

        $registry = new ManagerRegistryFromManagerProvider(
            new MultipleManagerProvider(['main' => $mainManager, 'audit' => $auditManager], 'main'),
        );

        self::assertSame($auditRepository, $registry->getRepository(stdClass::class));
        self::assertSame($mainRepository, $registry->getRepository(stdClass::class, 'main'));
    }

    public function testResettingAManagerIsNotSupported(): void
    {
        $registry = new ManagerRegistryFromManagerProvider($this->createStub(EntityManagerProvider::class));

        $this->expectException(LogicException::class);

        $registry->resetManager();
    }

    /** @param list<class-string> $entityClasses */
    private function createManager(
        Connection|null $connection = null,
        array $entityClasses = [],
        EntityRepository|null $repository = null,
    ): EntityManagerInterface {
        $metadataFactory = $this->createStub(ClassMetadataFactory::class);
        $metadataFactory->method('isTransient')->willReturnCallback(
            static fn (string $className): bool => ! in_array($className, $entityClasses, true),
        );

        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getMetadataFactory')->willReturn($metadataFactory);

        if ($connection !== null) {
            $manager->method('getConnection')->willReturn($connection);
        }

        if ($repository !== null) {
            $manager->method('getRepository')->willReturn($repository);
        }

        return $manager;
    }
}
