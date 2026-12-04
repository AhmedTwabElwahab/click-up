<?php

namespace App\Domains\Hierarchy\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class HierarchyUpdatedEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public int $workspaceId,
        public string $entityType,
        public int $entityId,
        public string $action,
        public ?string $name = null,
    ) {}
}
