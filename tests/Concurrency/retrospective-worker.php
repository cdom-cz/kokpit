<?php

declare(strict_types=1);

/*
 * Child process of the retrospective creation concurrency test.
 *
 *   php tests/Concurrency/retrospective-worker.php <startAt> <projectId> <adminId> <label>
 *
 * Boots the application, signs in the Admin (a worker has no session, so every Partner scope would otherwise be
 * fail-closed), waits for the shared start barrier so the workers' transactions truly overlap, then calls
 * CreateRetrospective for the project.
 *
 * Prints one JSON line (label, created flag, article id, errors by exception class only, never a message) and exits 1
 * on any other error. Refuses to run unless the database name ends in `_test`.
 */

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Projects\Models\Project;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fail = static function (string $message): never {
    fwrite(STDERR, "retrospective-worker: {$message}\n");
    exit(2);
};

// Never touch anything but a dedicated test database.
$connection = (string) config('database.default');
$database = (string) config("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
    $fail('refusing to run: the database name must end in _test');
}

if ($argc !== 5) {
    $fail('expected 4 arguments: startAt projectId adminId label');
}

[, $startAtArg, $projectId, $adminId, $label] = $argv;

$uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

if (preg_match($uuid, $projectId) !== 1 || preg_match($uuid, $adminId) !== 1) {
    $fail('the project id and the admin id must be uuids');
}

if (preg_match('/^[A-Za-z0-9]{1,16}$/D', $label) !== 1) {
    $fail('the label must be 1 to 16 letters or digits');
}

$admin = User::query()->findOrFail($adminId);
auth()->setUser($admin);

$project = Project::query()->findOrFail($projectId);
$action = $app->make(CreateRetrospective::class);

// The barrier timestamp is shared through the environment; the argument is the fallback.
$barrierEnv = getenv('KOKPIT_BARRIER_AT');
$barrierAt = (float) ($barrierEnv !== false && $barrierEnv !== '' ? $barrierEnv : $startAtArg);

// Open the connection before the barrier so the first query does not pay for it afterwards.
DB::select('select 1');

while (microtime(true) < $barrierAt) {
    usleep(100);
}

$created = false;
$articleId = null;
/** @var array<string, int> $errors */
$errors = [];

try {
    $result = $action->handle($admin, $project);

    $created = $result->created;
    $articleId = (string) $result->article->getKey();
} catch (Throwable $e) {
    $errors[$e::class] = ($errors[$e::class] ?? 0) + 1;
}

echo json_encode([
    'label' => $label,
    'created' => $created,
    'article' => $articleId,
    'errors' => $errors,
], JSON_THROW_ON_ERROR), "\n";

exit($errors === [] ? 0 : 1);
