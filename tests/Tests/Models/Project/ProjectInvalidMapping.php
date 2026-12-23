<?php

declare(strict_types=1);

namespace Doctrine\Tests\Models\Project;

class ProjectInvalidMapping
{
    public function __construct(
        private string $id,
        private string $name,
    ) {
    }
}
