<?php

declare(strict_types=1);

namespace Doctrine\Tests\Models\Project;

class Project
{
    public function __construct(
        private string $id,
        private string $name,
    ) {
    }
}
