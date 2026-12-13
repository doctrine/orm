<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

#[ORM\MappedSuperclass]
abstract class BaseNestedContainer
{
    public function __construct(
        #[ORM\Embedded(class: TaxValidityPeriod::class)]
        private readonly TaxValidityPeriod $nestedPeriod,
    ) {
    }

    public function getNestedPeriod(): TaxValidityPeriod
    {
        return $this->nestedPeriod;
    }
}
