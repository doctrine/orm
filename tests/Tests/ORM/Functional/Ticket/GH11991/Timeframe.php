<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

#[ORM\MappedSuperclass]
abstract class Timeframe
{
    public function __construct(
        #[ORM\Column]
        private readonly string $from,
        #[ORM\Column]
        protected readonly string $to,
        #[ORM\Column]
        public readonly string $label,
    ) {
    }

    public function getFrom(): string
    {
        return $this->from;
    }

    public function getTo(): string
    {
        return $this->to;
    }
}
