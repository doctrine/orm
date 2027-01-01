<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Tools\Console;

use Composer\InstalledVersions;
use DBALConsole\Command\ReservedWordsCommand;
use Doctrine\Common\EventManager;
use Doctrine\Deprecations\PHPUnit\VerifyDeprecations;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Doctrine\ORM\Tools\Console\ConsoleRunner;
use Doctrine\ORM\Tools\Console\EntityManagerProvider;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\SingleManagerProvider;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\UnknownManagerException;
use Doctrine\Persistence\Mapping\Driver\MappingDriver;
use Doctrine\Tests\ORM\Tools\Console\Command\Debug\Fixtures\BazListener;
use Doctrine\Tests\ORM\Tools\Console\Command\Debug\Fixtures\FooListener;
use Doctrine\Tests\ORM\Tools\Console\Fixtures\MultipleManagerProvider;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandCompletionTester;
use Symfony\Component\Console\Tester\CommandTester;

use function class_exists;

#[CoversClass(ConsoleRunner::class)]
#[Group('DDC-3186')]
final class ConsoleRunnerTest extends TestCase
{
    use VerifyDeprecations;

    public function testCreateApplicationShouldReturnAnApplicationWithTheCorrectCommands(): void
    {
        $app = ConsoleRunner::createApplication(new SingleManagerProvider($this->createStub(EntityManagerInterface::class)));

        self::assertSame(InstalledVersions::getVersion('doctrine/orm'), $app->getVersion());
        if (class_exists(ReservedWordsCommand::class)) {
            self::assertTrue($app->has('dbal:reserved-words'));
        }

        self::assertTrue($app->has('dbal:run-sql'));
        self::assertTrue($app->has('orm:clear-cache:region:collection'));
        self::assertTrue($app->has('orm:clear-cache:region:entity'));
        self::assertTrue($app->has('orm:clear-cache:region:query'));
        self::assertTrue($app->has('orm:clear-cache:metadata'));
        self::assertTrue($app->has('orm:clear-cache:query'));
        self::assertTrue($app->has('orm:clear-cache:result'));
        self::assertTrue($app->has('orm:debug:entity-listeners'));
        self::assertTrue($app->has('orm:debug:event-manager'));
        self::assertTrue($app->has('orm:generate-proxies'));
        self::assertTrue($app->has('orm:generate:proxies'));
        self::assertTrue($app->has('orm:info'));
        self::assertTrue($app->has('orm:mapping:describe'));
        self::assertTrue($app->has('orm:run-dql'));
        self::assertTrue($app->has('orm:schema-tool:create'));
        self::assertTrue($app->has('orm:schema-tool:drop'));
        self::assertTrue($app->has('orm:schema-tool:update'));
        self::assertTrue($app->has('orm:validate-schema'));
    }

    public function testCreateApplicationShouldAppendGivenCommands(): void
    {
        $command = 'my:lovely-command';
        $app     = ConsoleRunner::createApplication(
            new SingleManagerProvider($this->createStub(EntityManagerInterface::class)),
            [new Command($command)],
        );

        self::assertTrue($app->has($command));
    }

    public function testDebugCommandsUseTheEntityManagerProvider(): void
    {
        $eventManager = new EventManager();
        $eventManager->addEventListener('postPersist', new BazListener());

        $classMetadata = new ClassMetadata(self::class);
        $classMetadata->addEntityListener('preUpdate', FooListener::class, 'preUpdate');

        $metadataFactory = $this->createStub(ClassMetadataFactory::class);
        $metadataFactory->method('isTransient')->willReturn(false);

        $mappingDriver = $this->createStub(MappingDriver::class);
        $mappingDriver->method('getAllClassNames')->willReturn([self::class]);

        $config = new Configuration();
        $config->setMetadataDriverImpl($mappingDriver);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getEventManager')->willReturn($eventManager);
        $entityManager->method('getMetadataFactory')->willReturn($metadataFactory);
        $entityManager->method('getClassMetadata')->willReturn($classMetadata);
        $entityManager->method('getConfiguration')->willReturn($config);

        $this->expectNoDeprecationWithIdentifier('https://github.com/doctrine/orm/pull/12885');

        // The default manager is deliberately not named "default"
        $app = ConsoleRunner::createApplication(new SingleManagerProvider($entityManager, 'orm'));

        $tester = new CommandTester($app->find('orm:debug:event-manager'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Event listeners for orm entity manager', $tester->getDisplay(true));
        self::assertStringContainsString(BazListener::class . '::postPersist()', $tester->getDisplay(true));

        $completionTester = new CommandCompletionTester($app->find('orm:debug:event-manager'));
        self::assertSame(['orm'], $completionTester->complete(['--em', '']));

        $tester->execute(['--em' => 'orm']);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Event listeners for orm entity manager', $tester->getDisplay(true));
        self::assertStringContainsString(BazListener::class . '::postPersist()', $tester->getDisplay(true));

        $tester = new CommandTester($app->find('orm:debug:entity-listeners'));
        $tester->execute(['entity' => self::class]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(FooListener::class . '::preUpdate()', $tester->getDisplay(true));

        $tester->setInputs([self::class]);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(FooListener::class . '::preUpdate()', $tester->getDisplay(true));
    }

    public function testDebugEventManagerCommandLooksUpTheGivenNameInTheEntityManagerProvider(): void
    {
        $mainEventManager = new EventManager();
        $mainEventManager->addEventListener('postPersist', new BazListener());

        $mainManager = $this->createStub(EntityManagerInterface::class);
        $mainManager->method('getEventManager')->willReturn($mainEventManager);

        $defaultEventManager = new EventManager();
        $defaultEventManager->addEventListener('preUpdate', new FooListener());

        // A manager that is named "default", but is not the default one
        $defaultManager = $this->createStub(EntityManagerInterface::class);
        $defaultManager->method('getEventManager')->willReturn($defaultEventManager);

        $app    = ConsoleRunner::createApplication(
            new MultipleManagerProvider(['main' => $mainManager, 'default' => $defaultManager], 'main'),
        );
        $tester = new CommandTester($app->find('orm:debug:event-manager'));

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Event listeners for main entity manager', $tester->getDisplay(true));
        self::assertStringContainsString(BazListener::class . '::postPersist()', $tester->getDisplay(true));
        self::assertStringNotContainsString(FooListener::class, $tester->getDisplay(true));

        $tester->execute(['--em' => 'default']);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(FooListener::class . '::preUpdate()', $tester->getDisplay(true));
        self::assertStringNotContainsString(BazListener::class, $tester->getDisplay(true));

        $completionTester = new CommandCompletionTester($app->find('orm:debug:event-manager'));
        self::assertSame(['main', 'default'], $completionTester->complete(['--em', '']));
    }

    public function testDebugEntityListenersCommandFindsEntitiesOfAllEntityManagers(): void
    {
        $mainManager  = $this->createEntityManagerWithEntityListener(self::class, 'preUpdate', FooListener::class);
        $auditManager = $this->createEntityManagerWithEntityListener(stdClass::class, 'postPersist', BazListener::class);

        $app     = ConsoleRunner::createApplication(
            new MultipleManagerProvider(['main' => $mainManager, 'audit' => $auditManager], 'main'),
        );
        $command = $app->find('orm:debug:entity-listeners');

        // Completion first: running the command adds the "command" argument of the application to its definition
        $completionTester = new CommandCompletionTester($command);
        self::assertSame([self::class, stdClass::class], $completionTester->complete(['']));

        $tester = new CommandTester($command);
        $tester->execute(['entity' => stdClass::class]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(BazListener::class . '::postPersist()', $tester->getDisplay(true));

        $tester->execute(['entity' => self::class]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(FooListener::class . '::preUpdate()', $tester->getDisplay(true));
    }

    #[IgnoreDeprecations]
    public function testNotImplementingGetDefaultManagerNameIsDeprecated(): void
    {
        $eventManager = new EventManager();
        $eventManager->addEventListener('postPersist', new BazListener());

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getEventManager')->willReturn($eventManager);

        // A test double of the interface does not have the getDefaultManagerName() and getEntityManagerNames() methods,
        // and this provider does not know the name "default"
        $provider = $this->createStub(EntityManagerProvider::class);
        $provider->method('getDefaultManager')->willReturn($entityManager);
        $provider->method('getManager')->willThrowException(UnknownManagerException::unknownManager('default', ['orm_default']));

        $this->expectDeprecationWithIdentifier('https://github.com/doctrine/orm/pull/12885');

        $app     = ConsoleRunner::createApplication($provider);
        $command = $app->find('orm:debug:event-manager');

        $completionTester = new CommandCompletionTester($command);
        self::assertSame(['default'], $completionTester->complete(['--em', '']));

        $tester = new CommandTester($command);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Event listeners for default entity manager', $tester->getDisplay(true));
        self::assertStringContainsString(BazListener::class . '::postPersist()', $tester->getDisplay(true));

        $tester->execute(['--em' => 'default']);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(BazListener::class . '::postPersist()', $tester->getDisplay(true));
    }

    public function testCreatingTheApplicationDoesNotAskTheProviderForManagerNames(): void
    {
        $provider = new class implements EntityManagerProvider {
            public function getDefaultManager(): EntityManagerInterface
            {
                throw new LogicException('Unexpected call');
            }

            public function getDefaultManagerName(): string
            {
                throw new LogicException('Unexpected call');
            }

            public function getEntityManagerNames(): never
            {
                throw new LogicException('Unexpected call');
            }

            public function getManager(string $name): EntityManagerInterface
            {
                throw new LogicException('Unexpected call');
            }
        };

        $app = ConsoleRunner::createApplication($provider);

        self::assertTrue($app->has('orm:debug:entity-listeners'));
        self::assertTrue($app->has('orm:debug:event-manager'));
    }

    /**
     * @param class-string $entityClass
     * @param class-string $listenerClass
     */
    private function createEntityManagerWithEntityListener(
        string $entityClass,
        string $eventName,
        string $listenerClass,
    ): EntityManagerInterface {
        $classMetadata = new ClassMetadata($entityClass);
        $classMetadata->addEntityListener($eventName, $listenerClass, $eventName);

        $metadataFactory = $this->createStub(ClassMetadataFactory::class);
        $metadataFactory->method('isTransient')->willReturnCallback(
            static fn (string $className): bool => $className !== $entityClass,
        );

        $mappingDriver = $this->createStub(MappingDriver::class);
        $mappingDriver->method('getAllClassNames')->willReturn([$entityClass]);

        $config = new Configuration();
        $config->setMetadataDriverImpl($mappingDriver);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getMetadataFactory')->willReturn($metadataFactory);
        $entityManager->method('getClassMetadata')->willReturn($classMetadata);
        $entityManager->method('getConfiguration')->willReturn($config);

        return $entityManager;
    }
}
