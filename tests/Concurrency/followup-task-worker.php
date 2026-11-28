<?php

declare(strict_types=1);

/*
 * Child process of the follow-up task concurrency test.
 *
 *   php tests/Concurrency/followup-task-worker.php <startAt> <hubId> <followUpId> <projectId> <adminId> <label>
 *
 * Boots the application, signs in the Admin (a worker has no session, so every Partner scope would otherwise be
 * fail-closed), waits for the shared start barrier so the workers' transactions truly overlap, then presses the
 * "create task" button once: CreateTaskFromFollowUp::handle() for the follow-up, with the same fictional title,
 * description and due date in every worker.
 *
 * Prints one JSON line (label, created flag, already-linked flag, the task id and the errors by exception class only,
 * never a message) and exits 1 on any error. Refuses to run unless the database name ends in `_test`.
 */

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\CreateTaskFromFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fail = static function (string $message): never {
    fwrite(STDERR, "followup-task-worker: {$message}\n");
    exit(2);
};

// Never touch anything but a dedicated test database.
$connection = (string) config('database.default');
$database = (string) config("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
    $fail('refusing to run: the database name must end in _test');
}

if ($argc !== 7) {
    $fail('expected 6 arguments: startAt hubId followUpId projectId adminId label');
}

[, $startAtArg, $hubId, $followUpId, $projectId, $adminId, $label] = $argv;

$uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

foreach ([$hubId, $followUpId, $projectId, $adminId] as $id) {
    if (preg_match($uuid, $id) !== 1) {
        $fail('the hub, follow-up, project and admin ids must be uuids');
    }
}

if (preg_match('/^[A-Za-z0-9]{1,16}$/D', $label) !== 1) {
    $fail('the label must be 1 to 16 letters or digits');
}

$admin = User::query()->findOrFail($adminId);
auth()->setUser($admin);

$hub = KnowledgeArticle::query()->findOrFail($hubId);
$action = $app->make(CreateTaskFromFollowUp::class);

// The barrier timestamp is shared through the environment; the argument is the fallback.
$barrierEnv = getenv('KOKPIT_BARRIER_AT');
$barrierAt = (float) ($barrierEnv !== false && $barrierEnv !== '' ? $barrierEnv : $startAtArg);

// Open the connection before the barrier so the first query does not pay for it afterwards.
DB::select('select 1');

while (microtime(true) < $barrierAt) {
    usleep(100);
}

$created = 0;
$alreadyLinked = 0;
$taskId = null;
/** @var array<string, int> $errors */
$errors = [];

try {
    $result = $action->handle($admin, $hub, $followUpId, $projectId, 'Example rotate keys', "Example first paragraph.\n\nExample second paragraph.", '2026-12-10');

    $taskId = (string) $result->task->getKey();

    if ($result->created) {
        $created++;
    } else {
        $alreadyLinked++;
    }
} catch (Throwable $e) {
    $errors[$e::class] = ($errors[$e::class] ?? 0) + 1;
}

echo json_encode([
    'label' => $label,
    'created' => $created,
    'already_linked' => $alreadyLinked,
    'task_id' => $taskId,
    'errors' => $errors,
], JSON_THROW_ON_ERROR), "\n";

exit($errors === [] ? 0 : 1);
