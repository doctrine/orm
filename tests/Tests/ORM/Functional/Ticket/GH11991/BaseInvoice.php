<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'gh11991_invoice')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => self::class, 'child' => Invoice::class])]
class BaseInvoice
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    #[ORM\Column]
    public string $name = 'default';

    #[ORM\Embedded(class: TaxValidityPeriod::class)]
    public TaxValidityPeriod $validity;

    #[ORM\Embedded(class: SimplePeriod::class)]
    public SimplePeriod $simplePeriod;

    #[ORM\Embedded(class: PlainPeriod::class)]
    public PlainPeriod $plainPeriod;

    #[ORM\Embedded(class: NestedContainer::class)]
    public NestedContainer $nestedContainer;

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
}
