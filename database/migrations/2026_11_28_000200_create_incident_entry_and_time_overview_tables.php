<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The structured rows of an incident post-mortem and the time overview snapshot of a retrospective (Phase 21; INC-02,
 * INC-05, RETRO-03; D-01, D-02, D-13, D-14, D-18; rulings R-21-04-1 to R-21-04-3 of plan 21-04).
 *
 * D-01: causes, timeline entries, actions taken and follow-ups are rows of their own four tables, not text in the body.
 *       A follow-up carries its title, details, due date and status as real columns.
 * D-02: the rows have no versions. They are edited and deleted in place by the Actions of the hub, so there is no frozen
 *       trigger on any of these tables; the Actions write one content-free activity row per change on the hub.
 * D-13: a follow-up may turn into a task. `task_id` is the link, `task_linked_at` is when it was made.
 * D-14: a hard delete of the task row clears the link with ON DELETE SET NULL while `task_linked_at` stays, so the
 *       follow-up still knows that a task once existed. The application only archives tasks (soft delete), which keeps
 *       the link. One task is linked from at most one follow-up (partial unique index).
 * D-18: the time overview of a retrospective is a stored snapshot of whole seconds (worked, billed, unbilled,
 *       non-billable, estimate) with the instant it was computed. It holds time figures only: the table has no column for
 *       a rate or a price, so none can reach a Partner or a body.
 *
 * What changes:
 * - `incident_causes`, `incident_timeline_entries`, `incident_actions`, `incident_follow_ups`: every row names its
 *   incident with the pair `(incident_id, incident_kind)`. `incident_kind` is fixed to 'incident' by a CHECK and the
 *   composite foreign key targets `UNIQUE (id, kind)` of `knowledge_articles` (plan 21-01), so no writer can attach a row
 *   to a general article, a sub-page or a retrospective. The keys are RESTRICT: an incident with entries is never hard
 *   deleted.
 * - `incident_causes.state` is hypothesis, confirmed or ruled_out. Texts are non-blank and at most 2000 characters,
 *   a follow-up title at most 255 (the task title limit) and its details at most 5000.
 * - `incident_follow_ups.status` is open, done or cancelled. `incident_follow_ups_task_link_check` refuses a task link
 *   without `task_linked_at`.
 * - `retrospective_time_overviews`: one row per retrospective, bound to an article of kind retrospective by the composite
 *   key `(retrospective_id, retrospective_kind)`. The figures are not negative and the sum CHECK states the invariant
 *   of TimeTotals: worked = billed + unbilled + non-billable.
 *
 * Limits are the ones of every guard here: the table owner can disable triggers and `session_replication_role =
 * replica` skips foreign key checks, so the production application role must not be a superuser. The CHECKs bound the
 * stored values; the policy and DeniesPartners on the five models keep a Partner from reading any of these rows.
 *
 * down() refuses with an exception while any of the five tables holds a row, because dropping them would destroy
 * post-mortem entries or time snapshots. On empty tables it drops them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incident_causes', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));

            $table->uuid('incident_id');
            $table->text('incident_kind')->default('incident');
            $table->text('state');
            $table->text('text');

            $table->timestampsTz();

            $table->index(['incident_id', 'created_at'], 'incident_causes_incident_index');
        });

        DB::statement("ALTER TABLE incident_causes ADD CONSTRAINT incident_causes_incident_kind_check CHECK (incident_kind = 'incident')");
        DB::statement('ALTER TABLE incident_causes ADD CONSTRAINT incident_causes_incident_fk FOREIGN KEY (incident_id, incident_kind) REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE incident_causes ADD CONSTRAINT incident_causes_state_check CHECK (state IN ('hypothesis', 'confirmed', 'ruled_out'))");
        DB::statement('ALTER TABLE incident_causes ADD CONSTRAINT incident_causes_text_check CHECK (btrim("text") <> \'\' AND char_length("text") <= 2000)');

        Schema::create('incident_timeline_entries', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));

            $table->uuid('incident_id');
            $table->text('incident_kind')->default('incident');
            $table->timestampTz('occurred_at');
            $table->text('text');

            $table->timestampsTz();

            $table->index(['incident_id', 'occurred_at'], 'incident_timeline_entries_incident_index');
        });

        DB::statement("ALTER TABLE incident_timeline_entries ADD CONSTRAINT incident_timeline_entries_incident_kind_check CHECK (incident_kind = 'incident')");
        DB::statement('ALTER TABLE incident_timeline_entries ADD CONSTRAINT incident_timeline_entries_incident_fk FOREIGN KEY (incident_id, incident_kind) REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE incident_timeline_entries ADD CONSTRAINT incident_timeline_entries_text_check CHECK (btrim("text") <> \'\' AND char_length("text") <= 2000)');

        Schema::create('incident_actions', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));

            $table->uuid('incident_id');
            $table->text('incident_kind')->default('incident');
            $table->text('text');
            $table->timestampTz('taken_at')->nullable();

            $table->timestampsTz();

            $table->index(['incident_id', 'created_at'], 'incident_actions_incident_index');
        });

        DB::statement("ALTER TABLE incident_actions ADD CONSTRAINT incident_actions_incident_kind_check CHECK (incident_kind = 'incident')");
        DB::statement('ALTER TABLE incident_actions ADD CONSTRAINT incident_actions_incident_fk FOREIGN KEY (incident_id, incident_kind) REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE incident_actions ADD CONSTRAINT incident_actions_text_check CHECK (btrim("text") <> \'\' AND char_length("text") <= 2000)');

        Schema::create('incident_follow_ups', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));

            $table->uuid('incident_id');
            $table->text('incident_kind')->default('incident');
            $table->text('title');
            $table->text('details')->nullable();
            $table->date('due_date')->nullable();
            $table->text('status')->default('open');
            $table->uuid('task_id')->nullable();
            $table->timestampTz('task_linked_at')->nullable();

            $table->timestampsTz();

            $table->index(['incident_id', 'status', 'due_date'], 'incident_follow_ups_incident_index');
        });

        DB::statement("ALTER TABLE incident_follow_ups ADD CONSTRAINT incident_follow_ups_incident_kind_check CHECK (incident_kind = 'incident')");
        DB::statement('ALTER TABLE incident_follow_ups ADD CONSTRAINT incident_follow_ups_incident_fk FOREIGN KEY (incident_id, incident_kind) REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE incident_follow_ups ADD CONSTRAINT incident_follow_ups_title_check CHECK (btrim(title) <> \'\' AND char_length(title) <= 255)');
        DB::statement('ALTER TABLE incident_follow_ups ADD CONSTRAINT incident_follow_ups_details_check CHECK (details IS NULL OR char_length(details) <= 5000)');
        DB::statement("ALTER TABLE incident_follow_ups ADD CONSTRAINT incident_follow_ups_status_check CHECK (status IN ('open', 'done', 'cancelled'))");
        DB::statement('ALTER TABLE incident_follow_ups ADD CONSTRAINT incident_follow_ups_task_fk FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE SET NULL');
        DB::statement('ALTER TABLE incident_follow_ups ADD CONSTRAINT incident_follow_ups_task_link_check CHECK (task_id IS NULL OR task_linked_at IS NOT NULL)');
        DB::statement('CREATE UNIQUE INDEX incident_follow_ups_task_unique ON incident_follow_ups (task_id) WHERE task_id IS NOT NULL');

        Schema::create('retrospective_time_overviews', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));

            $table->uuid('retrospective_id');
            $table->text('retrospective_kind')->default('retrospective');
            $table->bigInteger('worked_seconds');
            $table->bigInteger('billed_seconds');
            $table->bigInteger('unbilled_seconds');
            $table->bigInteger('non_billable_seconds');
            $table->bigInteger('estimate_seconds')->nullable();
            $table->timestampTz('computed_at');

            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE retrospective_time_overviews ADD CONSTRAINT retrospective_time_overviews_retrospective_kind_check CHECK (retrospective_kind = 'retrospective')");
        DB::statement('ALTER TABLE retrospective_time_overviews ADD CONSTRAINT retrospective_time_overviews_retrospective_fk FOREIGN KEY (retrospective_id, retrospective_kind) REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE retrospective_time_overviews ADD CONSTRAINT retrospective_time_overviews_retrospective_unique UNIQUE (retrospective_id)');
        DB::statement('ALTER TABLE retrospective_time_overviews ADD CONSTRAINT retrospective_time_overviews_seconds_check CHECK (worked_seconds >= 0 AND billed_seconds >= 0 AND unbilled_seconds >= 0 AND non_billable_seconds >= 0 AND (estimate_seconds IS NULL OR estimate_seconds >= 0))');
        DB::statement('ALTER TABLE retrospective_time_overviews ADD CONSTRAINT retrospective_time_overviews_sum_check CHECK (worked_seconds = billed_seconds + unbilled_seconds + non_billable_seconds)');
    }

    public function down(): void
    {
        foreach (['incident_causes', 'incident_timeline_entries', 'incident_actions', 'incident_follow_ups', 'retrospective_time_overviews'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Rolling back would drop incident entries or time overviews.');
            }
        }

        Schema::dropIfExists('retrospective_time_overviews');
        Schema::dropIfExists('incident_follow_ups');
        Schema::dropIfExists('incident_actions');
        Schema::dropIfExists('incident_timeline_entries');
        Schema::dropIfExists('incident_causes');
    }
};
