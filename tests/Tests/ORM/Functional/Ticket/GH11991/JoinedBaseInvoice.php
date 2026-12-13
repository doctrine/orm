<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'gh11991_joined_base_invoice')]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => self::class, 'child' => JoinedInvoice::class])]
class JoinedBaseInvoice
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\Embedded(class: TaxValidityPeriod::class)]
    private readonly TaxValidityPeriod $validity;

    #[ORM\Embedded(class: SimplePeriod::class)]
    private readonly SimplePeriod $simplePeriod;

    #[ORM\Embedded(class: PlainPeriod::class)]
    private readonly PlainPeriod $plainPeriod;

    #[ORM\Embedded(class: NestedContainer::class)]
    private readonly NestedContainer $nestedContainer;

    public function __construct(
        int $id,
        TaxValidityPeriod $validity,
        SimplePeriod $simplePeriod,
        PlainPeriod $plainPeriod,
        NestedContainer $nestedContainer,
    ) {
        $this->id              = $id;
        $this->validity        = $validity;
        $this->simplePeriod    = $simplePeriod;
        $this->plainPeriod     = $plainPeriod;
        $this->nestedContainer = $nestedContainer;
    }

    public function getValidity(): TaxValidityPeriod
    {
        return $this->validity;
    }

    public function getSimplePeriod(): SimplePeriod
    {
        return $this->simplePeriod;
    }

    public function getPlainPeriod(): PlainPeriod
    {
        return $this->plainPeriod;
    }

    public function getNestedContainer(): NestedContainer
    {
        return $this->nestedContainer;
    }
}
