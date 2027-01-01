<?php

declare(strict_types=1);

namespace Doctrine\ORM\Tools\Console;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Not implementing getDefaultManagerName() and getEntityManagerNames() is deprecated,
 * both methods will be added to this interface in 4.0.
 *
 * @method string getDefaultManagerName() Returns the name of the manager returned by getDefaultManager().
 * @method list<string> getEntityManagerNames() Returns the names of all managers, including the default one.
 */
interface EntityManagerProvider
{
    public function getDefaultManager(): EntityManagerInterface;

    public function getManager(string $name): EntityManagerInterface;
}
