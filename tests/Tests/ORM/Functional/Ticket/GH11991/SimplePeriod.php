<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class SimplePeriod
{
    public function __construct(
        #[ORM\Column]
        public readonly string $code,
    ) {
    }
}
