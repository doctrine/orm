<?php

declare(strict_types=1);

namespace Doctrine\Tests\Models\Project;

final class ProjectName
{
    public function __construct(
        private string $name,
    ) {
    }
}
