<?php

declare(strict_types=1);

/*
 * Child process of the incident number concurrency test.
 *
 *   php tests/Concurrency/incident-worker.php <startAt> <adminId> <label> <count> [--fail-after-allocation]
 *
 * Boots the application, signs in the Admin (a worker has no session, so every Partner scope would otherwise be
 * fail-closed), waits for the shared start barrier so the workers' transactions truly overlap, then creates <count>
 * incidents through SaveArticle::createOfKind() with ArticleKindColumns::incident(), the one path that allocates an
 * INC number.
 *
 * With `--fail-after-allocation` the allocator of the process is a FailingAfterAllocationSequenceAllocator that
 * throws on every call after it took a number: every create of that worker rolls back, and the rollback must give the
 * number back (D-07). Those planned failures are counted apart from real errors.
 *
 * The title and the affected system are fictional text naming the worker label. Prints one JSON line (label, the
 * numbers of the incidents that were stored, the planned failures, errors by exception class only, never a message)
 * and exits 1 on any unplanned error. Refuses to run unless the database name ends in `_test`.
 */

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Shared\Sequences\SequenceAllocator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\FailingAfterAllocationSequenceAllocator;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fail = static function (string $message): never {
    fwrite(STDERR, "incident-worker: {$message}\n");
    exit(2);
};

// Never touch anything but a dedicated test database.
$connection = (string) config('database.default');
$database = (string) config("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
    $fail('refusing to run: the database name must end in _test');
}

if ($argc < 5 || $argc > 6) {
    $fail('expected 4 or 5 arguments: startAt adminId label count [--fail-after-allocation]');
}

[, $startAtArg, $adminId, $label, $countArg] = $argv;
$failAfterAllocation = ($argv[5] ?? null) === '--fail-after-allocation';

if (isset($argv[5]) && ! $failAfterAllocation) {
    $fail('the only optional argument is --fail-after-allocation');
}

$uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';
$count = (int) $countArg;

if (preg_match($uuid, $adminId) !== 1) {
    $fail('the admin id must be a uuid');
}

if (preg_match('/^[A-Za-z0-9]{1,16}$/D', $label) !== 1) {
    $fail('the label must be 1 to 16 letters or digits');
}

if ($count < 1 || $count > 50) {
    $fail('count must be between 1 and 50');
}

// The allocator ArticleKindColumns::resolve() asks the container for. The failing one throws after every number it took.
if ($failAfterAllocation) {
    $app->instance(SequenceAllocator::class, new FailingAfterAllocationSequenceAllocator(range(1, $count)));
}

$admin = User::query()->findOrFail($adminId);
auth()->setUser($admin);

$action = $app->make(SaveArticle::class);

// The barrier timestamp is shared through the environment; the argument is the fallback.
$barrierEnv = getenv('KOKPIT_BARRIER_AT');
$barrierAt = (float) ($barrierEnv !== false && $barrierEnv !== '' ? $barrierEnv : $startAtArg);

// Open the connection before the barrier so the first query does not pay for it afterwards.
DB::select('select 1');

while (microtime(true) < $barrierAt) {
    usleep(100);
}

/** @var list<int> $numbers */
$numbers = [];
$planned = 0;
/** @var array<string, int> $errors */
$errors = [];

for ($i = 1; $i <= $count; $i++) {
    try {
        $details = IncidentDetails::from('2026-01-15 10:00', 'Europe/Prague', 'sev3', 'open', "Example system of worker {$label}");

        $result = $action->createOfKind(
            $admin,
            ArticleKindColumns::incident($details),
            ArticleInput::from("Example incident {$label} {$i}", "Example body of worker {$label}", false),
        );

        $numbers[] = (int) $result->article->incident_number;
    } catch (Throwable $e) {
        if ($e->getMessage() === FailingAfterAllocationSequenceAllocator::MESSAGE) {
            $planned++;

            continue;
        }

        $errors[$e::class] = ($errors[$e::class] ?? 0) + 1;
    }
}

echo json_encode([
    'label' => $label,
    'numbers' => $numbers,
    'planned' => $planned,
    'errors' => $errors,
], JSON_THROW_ON_ERROR), "\n";

exit($errors === [] ? 0 : 1);
