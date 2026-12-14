<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket\GH11991;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'gh11991_joined_invoice')]
class JoinedInvoice extends JoinedBaseInvoice
{
    #[ORM\Column]
    public string $reference;

    public function __construct(
        int $id,
        TaxValidityPeriod $validity,
        SimplePeriod $simplePeriod,
        PlainPeriod $plainPeriod,
        NestedContainer $nestedContainer,
        string $reference,
    ) {
        parent::__construct($id, $validity, $simplePeriod, $plainPeriod, $nestedContainer);

        $this->reference = $reference;
    }
}
