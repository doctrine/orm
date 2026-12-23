<?php

declare(strict_types=1);

namespace Doctrine\ORM\Exception;

use Doctrine\ORM\Configuration;
use LogicException;

final class MissingMappingDriverImplementation extends LogicException implements ManagerException
{
    public static function create(): self
    {
        return new self(
            "It's a requirement to specify a Metadata Driver and pass it " .
            'to ' . Configuration::class . '::setMetadataDriverImpl().',
        );
    }
}
