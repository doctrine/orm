<?php

declare(strict_types=1);

namespace Doctrine\ORM\Tools\Console\EntityManagerProvider;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Tools\Console\EntityManagerProvider;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;

use function array_combine;
use function array_map;
use function array_unique;
use function array_values;
use function method_exists;

/**
 * Exposes an {@see EntityManagerProvider} as a {@see ManagerRegistry}.
 *
 * @internal
 */
final class ManagerRegistryFromManagerProvider implements ManagerRegistry
{
    private const DEFAULT_MANAGER_NAME = 'default';

    private string|null $defaultManagerName = null;

    /** @var non-empty-list<string>|null */
    private array|null $managerNames = null;

    public function __construct(private readonly EntityManagerProvider $entityManagerProvider)
    {
    }

    public function getDefaultConnectionName(): string
    {
        return $this->getDefaultManagerName();
    }

    public function getConnection(string|null $name = null): Connection
    {
        return $this->getManager($name)->getConnection();
    }

    /** @return array<string, Connection> */
    public function getConnections(): array
    {
        return array_map(
            static fn (EntityManagerInterface $manager): Connection => $manager->getConnection(),
            $this->getManagers(),
        );
    }

    /** @return array<string, string> */
    public function getConnectionNames(): array
    {
        return $this->getManagerNames();
    }

    public function getDefaultManagerName(): string
    {
        return $this->defaultManagerName ??= method_exists($this->entityManagerProvider, 'getDefaultManagerName')
            ? $this->entityManagerProvider->getDefaultManagerName()
            : self::DEFAULT_MANAGER_NAME;
    }

    public function getManager(string|null $name = null): EntityManagerInterface
    {
        if ($name === null || ($name === self::DEFAULT_MANAGER_NAME && ! method_exists($this->entityManagerProvider, 'getDefaultManagerName'))) {
            // The provider does not know the name "default" if this registry made it up
            return $this->entityManagerProvider->getDefaultManager();
        }

        return $this->entityManagerProvider->getManager($name);
    }

    /** @return array<string, EntityManagerInterface> */
    public function getManagers(): array
    {
        $managers = [];
        foreach ($this->listManagerNames() as $name) {
            $managers[$name] = $this->getManagerByName($name);
        }

        return $managers;
    }

    public function resetManager(string|null $name = null): never
    {
        throw new LogicException('Resetting an entity manager is not supported by an entity manager provider.');
    }

    /** @return array<string, string> */
    public function getManagerNames(): array
    {
        $names = $this->listManagerNames();

        return array_combine($names, $names);
    }

    /**
     * @param class-string<T> $persistentObject
     *
     * @return EntityRepository<T>
     *
     * @template T of object
     */
    public function getRepository(
        string $persistentObject,
        string|null $persistentManagerName = null,
    ): EntityRepository {
        $manager = $persistentManagerName === null
            ? $this->getManagerForClass($persistentObject) ?? $this->getManager()
            : $this->getManager($persistentManagerName);

        return $manager->getRepository($persistentObject);
    }

    public function getManagerForClass(string $class): EntityManagerInterface|null
    {
        // Build the managers one by one, so that a broken manager does not hide the ones before it
        foreach ($this->listManagerNames() as $name) {
            $manager = $this->getManagerByName($name);

            if (! $manager->getMetadataFactory()->isTransient($class)) {
                return $manager;
            }
        }

        return null;
    }

    /** @return non-empty-list<string> */
    private function listManagerNames(): array
    {
        if ($this->managerNames !== null) {
            return $this->managerNames;
        }

        $names = method_exists($this->entityManagerProvider, 'getEntityManagerNames')
            ? $this->entityManagerProvider->getEntityManagerNames()
            : [];

        return $this->managerNames = array_values(array_unique([$this->getDefaultManagerName(), ...$names]));
    }

    private function getManagerByName(string $name): EntityManagerInterface
    {
        return $name === $this->getDefaultManagerName() ? $this->getManager() : $this->getManager($name);
    }
}
