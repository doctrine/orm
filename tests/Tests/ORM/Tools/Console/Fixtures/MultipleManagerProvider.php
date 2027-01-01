<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Tools\Console\Fixtures;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Console\EntityManagerProvider;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\UnknownManagerException;

use function array_keys;

final class MultipleManagerProvider implements EntityManagerProvider
{
    /**
     * @param array<string, EntityManagerInterface> $managers
     * @param list<string>|null                     $managerNames Returned by getEntityManagerNames(), the keys of $managers by default
     */
    public function __construct(
        private readonly array $managers,
        private readonly string $defaultManagerName,
        private readonly array|null $managerNames = null,
    ) {
    }

    public function getDefaultManager(): EntityManagerInterface
    {
        return $this->getManager($this->defaultManagerName);
    }

    public function getDefaultManagerName(): string
    {
        return $this->defaultManagerName;
    }

    /** @return list<string> */
    public function getEntityManagerNames(): array
    {
        return $this->managerNames ?? array_keys($this->managers);
    }

    public function getManager(string $name): EntityManagerInterface
    {
        return $this->managers[$name] ?? throw UnknownManagerException::unknownManager($name, array_keys($this->managers));
    }
}
