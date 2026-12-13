<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

abstract class PlainPeriodBase
{
    public function __construct(
        #[ORM\Column]
        protected readonly string $region,
        #[ORM\Column]
        public readonly string $label,
    ) {
    }

    public function getRegion(): string
    {
        return $this->region;
    }
}
