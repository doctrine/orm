<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class NestedContainer extends BaseNestedContainer
{
    public function __construct(
        TaxValidityPeriod $nestedPeriod,
        #[ORM\Embedded(class: SimplePeriod::class)]
        public readonly SimplePeriod $directNestedPeriod,
    ) {
        parent::__construct($nestedPeriod);
    }
}
