<?php

declare(strict_types=1);

namespace Doctrine\Tests\Models\Project;

class ProjectId
{
    public function __construct(
        private string $id,
    ) {
    }
}
