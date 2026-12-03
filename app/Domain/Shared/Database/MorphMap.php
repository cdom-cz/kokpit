<?php

declare(strict_types=1);

namespace App\Domain\Shared\Database;

use App\Domain\Api\Models\IdempotencyKey;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientInvitation;
use App\Domain\Clients\Models\Contact;
use App\Domain\Dashboard\Models\DashboardWidgetPreference;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentArchive;
use App\Domain\ExchangeRates\Models\ExchangeRate;
use App\Domain\Finance\Models\Transaction;
use App\Domain\Finance\Models\TransactionCategory;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Invoicing\Models\CashReceipt;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceAdmin;
use App\Domain\Invoicing\Models\InvoiceEmail;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Invoicing\Models\InvoiceItemSource;
use App\Domain\Invoicing\Models\InvoicePayment;
use App\Domain\Invoicing\Models\PaymentConfirmation;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeArticleVersionImage;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Models\KnowledgeVersionRedaction;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Payments\Models\CardPayment;
use App\Domain\Payments\Models\PaymentLink;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectBilling;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Shared\Models\Activity;
use App\Domain\Shared\Models\Media;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Models\WebhookCall;
use App\Domain\Signal\Models\SignalDayOverride;
use App\Domain\Signal\Models\SignalDeepWorkDay;
use App\Domain\Signal\Models\SignalRecurringTask;
use App\Domain\Signal\Models\SignalSetting;
use App\Domain\Signal\Models\SignalTask;
use App\Domain\Signal\Models\SignalWeeklyGoal;
use App\Domain\Signal\Models\SignalWeeklyRecap;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskBilling;
use App\Domain\Tasks\Models\TaskChecklistItem;
use App\Domain\Tasks\Models\TaskComment;
use App\Domain\TimeTracking\Models\TimeEntry;

/**
 * The single source of morph aliases.
 *
 * Aliases are short singular snake_case table nouns and are what the `*_type`
 * columns store, so renaming one later needs a data migration of every morph
 * column. Later phases add one line each (`client`, `project`, `task`, ...).
 */
final class MorphMap
{
    /** @var array<string, class-string> */
    public const array MAP = [
        'user' => User::class,
        'role' => Role::class,
        'permission' => Permission::class,
        'personal_access_token' => PersonalAccessToken::class,
        'api_idempotency_key' => IdempotencyKey::class,
        'media' => Media::class,
        'tag' => Tag::class,
        'activity' => Activity::class,
        'webhook_call' => WebhookCall::class,
        'client' => Client::class,
        'client_invitation' => ClientInvitation::class,
        'contact' => Contact::class,
        'project' => Project::class,
        'project_billing' => ProjectBilling::class,
        'task' => Task::class,
        'task_billing' => TaskBilling::class,
        'task_checklist_item' => TaskChecklistItem::class,
        'task_comment' => TaskComment::class,
        'time_entry' => TimeEntry::class,
        'transaction' => Transaction::class,
        'transaction_category' => TransactionCategory::class,
        'invoice' => Invoice::class,
        'invoice_item' => InvoiceItem::class,
        'invoice_admin' => InvoiceAdmin::class,
        'invoice_item_source' => InvoiceItemSource::class,
        'invoice_payment' => InvoicePayment::class,
        'invoice_email' => InvoiceEmail::class,
        'payment_confirmation' => PaymentConfirmation::class,
        'cash_receipt' => CashReceipt::class,
        'payment_link' => PaymentLink::class,
        'card_payment' => CardPayment::class,
        'dashboard_widget_preference' => DashboardWidgetPreference::class,
        'document' => Document::class,
        'document_archive' => DocumentArchive::class,
        'exchange_rate' => ExchangeRate::class,
        'report_export' => ReportExport::class,
        'knowledge_folder' => KnowledgeFolder::class,
        'knowledge_article' => KnowledgeArticle::class,
        'knowledge_article_version' => KnowledgeArticleVersion::class,
        'knowledge_version_redaction' => KnowledgeVersionRedaction::class,
        'knowledge_article_image' => KnowledgeArticleImage::class,
        'knowledge_article_version_image' => KnowledgeArticleVersionImage::class,
        'incident_cause' => IncidentCause::class,
        'incident_timeline_entry' => IncidentTimelineEntry::class,
        'incident_action' => IncidentAction::class,
        'incident_follow_up' => IncidentFollowUp::class,
        'retrospective_time_overview' => RetrospectiveTimeOverview::class,
        'signal_day_override' => SignalDayOverride::class,
        'signal_deep_work_day' => SignalDeepWorkDay::class,
        'signal_recurring_task' => SignalRecurringTask::class,
        'signal_setting' => SignalSetting::class,
        'signal_task' => SignalTask::class,
        'signal_weekly_goal' => SignalWeeklyGoal::class,
        'signal_weekly_recap' => SignalWeeklyRecap::class,
    ];
}
