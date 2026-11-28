<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Tasks\Models\Task;

/**
 * The outcome of CreateTaskFromFollowUp (D-13): the task is either newly created by this press or was already linked
 * to the follow-up (a second press, from the same tab, another tab or a parallel process). Either way `task` is the
 * one task of the follow-up; an archived task is returned as it is.
 */
final readonly class FollowUpTaskResult
{
    private function __construct(
        public bool $created,
        public Task $task,
    ) {}

    public static function created(Task $task): self
    {
        return new self(true, $task);
    }

    public static function alreadyLinked(Task $task): self
    {
        return new self(false, $task);
    }
}
