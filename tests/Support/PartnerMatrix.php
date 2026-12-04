<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientInvitation;
use App\Domain\Clients\Models\Contact;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentArchive;
use App\Domain\ExchangeRates\Models\ExchangeRate;
use App\Domain\Finance\Models\Transaction;
use App\Domain\Finance\Models\TransactionCategory;
use App\Domain\Identity\ApiAbility;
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
use App\Domain\Shared\Models\SettingsProperty;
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
use App\Filament\Auth\EditProfile;
use App\Filament\Finance\Widgets\FinanceCategoryTable;
use App\Filament\Finance\Widgets\FinanceClientTable;
use App\Filament\Finance\Widgets\FinanceMonthsChart;
use App\Filament\Finance\Widgets\FinanceStats;
use App\Filament\Pages\Auth\AcceptInvitation;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FinanceOverviewPage;
use App\Filament\Pages\KnowledgeSearchPage;
use App\Filament\Pages\SettingsPage;
use App\Filament\Pages\Signal\SignalDashboardPage;
use App\Filament\Pages\Signal\SignalReflectionPage;
use App\Filament\Pages\Signal\SignalSettingsPage;
use App\Filament\Pages\Signal\SignalTodayPage;
use App\Filament\Pages\Signal\SignalWeekPage;
use App\Filament\Pages\SystemPage;
use App\Filament\Pages\TaskBoardPage;
use App\Filament\Pages\TimeReportPage;
use App\Filament\Pages\TimesheetPage;
use App\Filament\Partner\Resources\PartnerInvoiceResource;
use App\Filament\Partner\Resources\PartnerInvoiceResource\RelationManagers\PartnerCashReceiptsRelationManager;
use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use App\Filament\Partner\Resources\PartnerProjectResource;
use App\Filament\Partner\Resources\PartnerProjectResource\RelationManagers\PartnerProjectDocumentsRelationManager;
use App\Filament\Partner\Resources\PartnerTaskResource;
use App\Filament\Partner\Resources\PartnerTaskResource\RelationManagers\PartnerTaskCommentsRelationManager;
use App\Filament\Partner\Resources\PartnerTaskResource\RelationManagers\PartnerTaskDocumentsRelationManager;
use App\Filament\RelationManagers\CardPaymentHistoryRelationManager;
use App\Filament\RelationManagers\ClientDocumentsRelationManager;
use App\Filament\RelationManagers\ClientHistoryRelationManager;
use App\Filament\RelationManagers\InvoiceDocumentsRelationManager;
use App\Filament\RelationManagers\InvoiceHistoryRelationManager;
use App\Filament\RelationManagers\KnowledgeArticleHistoryRelationManager;
use App\Filament\RelationManagers\KnowledgeArticleImagesRelationManager;
use App\Filament\RelationManagers\ProjectDocumentsRelationManager;
use App\Filament\RelationManagers\ProjectHistoryRelationManager;
use App\Filament\RelationManagers\TaskDocumentsRelationManager;
use App\Filament\RelationManagers\TaskHistoryRelationManager;
use App\Filament\RelationManagers\TimeEntryHistoryRelationManager;
use App\Filament\RelationManagers\TransactionDocumentsRelationManager;
use App\Filament\RelationManagers\TransactionHistoryRelationManager;
use App\Filament\Resources\ActivityResource;
use App\Filament\Resources\ApiTokenResource;
use App\Filament\Resources\CardPaymentResource;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ClientResource\RelationManagers\ClientInvoicesRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\ClientKnowledgeRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\ClientProjectsRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\InvitationsRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\PartnerAccountsRelationManager;
use App\Filament\Resources\ClientResource\Widgets\ClientOverviewStats;
use App\Filament\Resources\DocumentArchiveResource;
use App\Filament\Resources\DocumentResource;
use App\Filament\Resources\DocumentResource\Widgets\DocumentStorageByClient;
use App\Filament\Resources\DocumentResource\Widgets\DocumentStorageStats;
use App\Filament\Resources\ExchangeRateResource;
use App\Filament\Resources\ExchangeRateResource\Widgets\ExchangeRateStats;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentActionsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentTimelineRelationManager;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\RelationManagers\InvoiceEmailsRelationManager;
use App\Filament\Resources\InvoiceResource\RelationManagers\InvoiceEntriesRelationManager;
use App\Filament\Resources\InvoiceResource\RelationManagers\InvoicePaymentsRelationManager;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\McpConnectionResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\ProjectBoard;
use App\Filament\Resources\ProjectResource\RelationManagers\ProjectKnowledgeRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ProjectTasksTimeRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ProjectTimeEntriesRelationManager;
use App\Filament\Resources\ProjectResource\Widgets\ProjectTimeStats;
use App\Filament\Resources\ReportExportResource;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\RelationManagers\SubtasksRelationManager;
use App\Filament\Resources\TaskResource\RelationManagers\TaskCommentsRelationManager;
use App\Filament\Resources\TimeEntryResource;
use App\Filament\Resources\TransactionCategoryResource;
use App\Filament\Resources\TransactionResource;
use App\Filament\Widgets\BirthdaysToday;
use App\Filament\Widgets\HoursStats;
use App\Filament\Widgets\PartnerProjects;
use App\Filament\Widgets\PartnerTasks;
use App\Filament\Widgets\TodayPlan;
use App\Filament\Widgets\UnbilledPerClient;
use App\Filament\Widgets\UnpaidInvoices;
use App\Filament\Widgets\UnresolvedPayments;
use App\Filament\Widgets\UpcomingDeadlines;
use App\Livewire\Signal\SignalDay;
use App\Livewire\TimeTracking\RecentEntriesPanel;
use App\Livewire\TimeTracking\TimerBar;
use Tests\Support\Filament\CanaryRecordResource;

/**
 * The permission matrix of the screens and endpoints (US-01, AUD-02; D-01, D-02, D-11, R-12-03-1).
 *
 * Pure data: the expected behaviour of the Admin and of a Partner with a client for every Filament Resource,
 * Page, Widget, cluster and relation manager of the admin panel, every /api/v1 route, every plain Livewire
 * component and the Horizon dashboard. It was drafted from PROJECT.md, REQUIREMENTS.md and the screens as they
 * were first described, for the owner to review and sign off (D-02); it is never derived from the code under
 * test (D-01), so a regression cannot change both sides. A new screen or endpoint is declared here in the same
 * pull request that adds it (D-11): the completeness tests in tests/Audit/AccessMatrixTest.php fail on a
 * discovered class or route without a row and on a row without one.
 *
 * Class keys are `::class` constants, which are identifiers and run no production code. This file refers to
 * nothing that decides access; tests/Audit/AccessMatrixTest.php fails if it ever does.
 *
 * Row shapes (R-12-03-1):
 *  - panelClasses():     class-string => ['admin' => bool, 'partner' => bool, 'reason' => string], plus
 *                        'testOnly' => true for a row that exists only while the canary harness is on.
 *  - apiEndpoints():     route name   => ['ability' => string, 'admin' => true, 'partner' => false, 'reason' => string]
 *  - livewireComponents(): class-string => ['admin' => bool, 'partner' => bool, 'reason' => string]
 *  - horizon():          ['dashboard' => route name, 'prefix' => route name prefix, 'admin' => bool, 'partner' => bool, 'reason' => string]
 *
 * "partner" is a Partner with a client. For a relation manager the observation is made on a record of the owning
 * resource's model that belongs to that client; for a Partner relation manager that record is an own visible
 * project or task. Where a row says admin false for a Partner screen, the Admin is refused there because the Admin
 * has the Admin resource or widget for the same data.
 *
 * Confirmed by the owner on 2026-10-24 in plan 12-08 (D-02); see .planning/phases/12-partner-audit/12-MATRIX-REVIEW.md.
 */
final class PartnerMatrix
{
    /**
     * Every screen of the admin panel, keyed by class.
     *
     * @return array<class-string, array{admin: bool, partner: bool, reason: string, testOnly?: bool}>
     */
    public static function panelClasses(): array
    {
        return [
            // Partner pages: both roles
            Dashboard::class => ['admin' => true, 'partner' => true, 'reason' => 'Landing page of both roles; a Partner sees neutral text and the Partner widgets only.'],
            EditProfile::class => ['admin' => true, 'partner' => true, 'reason' => 'Every signed-in account edits its own profile and notification switches.'],

            // Partner resources: the Admin uses the Admin resources instead
            PartnerProjectResource::class => ['admin' => false, 'partner' => true, 'reason' => 'Read-only list of the own client\'s visible projects; opens only for a Partner with a client.'],
            PartnerTaskResource::class => ['admin' => false, 'partner' => true, 'reason' => 'Tasks of the own client\'s visible projects; opens only for a Partner with a client.'],
            PartnerInvoiceResource::class => ['admin' => false, 'partner' => true, 'reason' => 'Issued documents of the own client, read-only; opens only for a Partner with a client.'],
            PartnerKnowledgeResource::class => ['admin' => false, 'partner' => true, 'reason' => 'Flat read-only list of the own client\'s shared general articles; opens only for a Partner with a client.'],

            // Partner relation managers: checked on an own visible project or task, or an own issued invoice
            PartnerCashReceiptsRelationManager::class => ['admin' => false, 'partner' => true, 'reason' => 'Cash receipts of an own issued invoice or proforma, read-only; opens only for a Partner with a client.'],
            PartnerProjectDocumentsRelationManager::class => ['admin' => true, 'partner' => true, 'reason' => 'Shared files of an own visible project, read-only.'],
            PartnerTaskCommentsRelationManager::class => ['admin' => true, 'partner' => true, 'reason' => 'Non-internal comments of an own task and adding a comment.'],
            PartnerTaskDocumentsRelationManager::class => ['admin' => true, 'partner' => true, 'reason' => 'Shared files of an own task.'],

            // Partner widgets: the Admin dashboard has its own widgets
            PartnerProjects::class => ['admin' => false, 'partner' => true, 'reason' => 'Own client\'s visible projects on the Partner dashboard; the widget refuses the Admin.'],
            PartnerTasks::class => ['admin' => false, 'partner' => true, 'reason' => 'Open tasks of the own client on the Partner dashboard; the widget refuses the Admin.'],

            // Guest pages: reached only by their own guest or signed route (covered by RouteRules), denied to everyone by the panel
            RequestPasswordReset::class => ['admin' => false, 'partner' => false, 'reason' => 'Public forgot-password page; never opened through the panel checks.'],
            AcceptInvitation::class => ['admin' => false, 'partner' => false, 'reason' => 'Invitation page; reached only through its own signed route.'],

            // Admin resources
            ActivityResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Audit trail of who changed what.'],
            ApiTokenResource::class => ['admin' => true, 'partner' => false, 'reason' => 'API tokens grant access to time and finance.'],
            McpConnectionResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Connected MCP clients read and write CRM and knowledge data.'],
            CardPaymentResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Card payments and their Stripe references are finance.'],
            ClientResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Clients carry rates, terms and billing data.'],
            DocumentArchiveResource::class => ['admin' => true, 'partner' => false, 'reason' => 'ZIP archives bundle files of every client.'],
            DocumentResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Central listing of the files of every client.'],
            ExchangeRateResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Exchange rates feed invoice amounts.'],
            IncidentPageResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Sub-pages of an incident of the Admin; a Partner never sees one.'],
            IncidentResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Incidents of the Admin and their post-mortem; a Partner never sees one.'],
            InvoiceResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Billing documents carry rates, payments and drafts.'],
            KnowledgeArticleResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Internal knowledge articles of the Admin; a Partner reads only the shared ones, through the Partner knowledge list.'],
            ProjectResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Projects carry rates, prices and billing terms.'],
            ReportExportResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Report exports hold measured time and rates.'],
            RetrospectiveResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Retrospectives and their time overview are internal to the Admin; a Partner never sees one.'],
            TaskResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Admin task screens carry people, billing and internal data.'],
            TimeEntryResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Measured time is closed to Partners.'],
            TransactionCategoryResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Categories of the finance module.'],
            TransactionResource::class => ['admin' => true, 'partner' => false, 'reason' => 'Income and expense are finance.'],

            // Admin pages
            FinanceOverviewPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Income, expense and balance.'],
            KnowledgeSearchPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Knowledge search covers internal articles, incidents, sub-pages and retrospectives.'],
            SettingsPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Operator settings: supplier data, bank accounts, numbering.'],
            SignalDashboardPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Overview of the personal planner of the Admin.'],
            SignalReflectionPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Personal recaps of the Admin.'],
            SignalSettingsPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Planner settings of the Admin.'],
            SignalTodayPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Daily planner of the Admin.'],
            SignalWeekPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Weekly goals and recap of the Admin.'],
            SystemPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Queue, scheduler and failure state.'],
            TaskBoardPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Board that moves cards across all clients.'],
            TimeReportPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Measured time, rates and amounts.'],
            TimesheetPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Measured time of the Admin.'],
            ProjectBoard::class => ['admin' => true, 'partner' => false, 'reason' => 'Board of one project; moves cards in the global column order.'],

            // Admin widgets (UnresolvedPayments shows only while at least one card payment is unresolved; the test seeds one)
            FinanceCategoryTable::class => ['admin' => true, 'partner' => false, 'reason' => 'Income and expense by category.'],
            FinanceClientTable::class => ['admin' => true, 'partner' => false, 'reason' => 'Income and expense by client.'],
            FinanceMonthsChart::class => ['admin' => true, 'partner' => false, 'reason' => 'Income and expense by month.'],
            FinanceStats::class => ['admin' => true, 'partner' => false, 'reason' => 'Income, expense and balance.'],
            ClientOverviewStats::class => ['admin' => true, 'partner' => false, 'reason' => 'Unbilled time and receivables of a client.'],
            DocumentStorageByClient::class => ['admin' => true, 'partner' => false, 'reason' => 'Stored volume per client.'],
            DocumentStorageStats::class => ['admin' => true, 'partner' => false, 'reason' => 'Stored volume across all clients.'],
            ExchangeRateStats::class => ['admin' => true, 'partner' => false, 'reason' => 'Whether the exchange rates are current.'],
            ProjectTimeStats::class => ['admin' => true, 'partner' => false, 'reason' => 'Worked and billed time of a project.'],
            HoursStats::class => ['admin' => true, 'partner' => false, 'reason' => 'Own measured time of the Admin.'],
            TodayPlan::class => ['admin' => true, 'partner' => false, 'reason' => 'Daily plan of the Admin.'],
            BirthdaysToday::class => ['admin' => true, 'partner' => false, 'reason' => 'Birthdays of client contacts.'],
            UnbilledPerClient::class => ['admin' => true, 'partner' => false, 'reason' => 'Unbilled time and amounts per client.'],
            UnpaidInvoices::class => ['admin' => true, 'partner' => false, 'reason' => 'Receivables, amounts and due dates.'],
            UnresolvedPayments::class => ['admin' => true, 'partner' => false, 'reason' => 'Unresolved card payments.'],
            UpcomingDeadlines::class => ['admin' => true, 'partner' => false, 'reason' => 'Task deadlines across all clients.'],

            // Admin relation managers
            CardPaymentHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a card payment.'],
            ClientDocumentsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'All files of a client, hidden ones included.'],
            ClientHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a client.'],
            InvoiceDocumentsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Files of a billing document, its PDF first.'],
            InvoiceHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a billing document.'],
            IncidentActionsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Actions taken during an incident, edited in place on its hub.'],
            IncidentCausesRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Causes of an incident, edited in place on its hub.'],
            IncidentFollowUpsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Follow-ups of an incident with due date and status, edited in place on its hub.'],
            IncidentTimelineRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Timeline of an incident, edited in place on its hub.'],
            KnowledgeArticleHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a knowledge article.'],
            KnowledgeArticleImagesRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Images of a knowledge article and their deletion for good.'],
            ProjectDocumentsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Admin management of every project file.'],
            ProjectHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a project.'],
            TaskDocumentsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Admin management of every task file.'],
            TaskHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a task.'],
            TimeEntryHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a time entry.'],
            TransactionDocumentsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Receipts of a transaction.'],
            TransactionHistoryRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Change history of a transaction.'],
            ClientInvoicesRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Documents and amounts owed by a client.'],
            ClientKnowledgeRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Knowledge articles linked to a client.'],
            ClientProjectsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Unbilled time and billing types of a client.'],
            ContactsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Personal data of the contacts of a client.'],
            InvitationsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Invitations that create Partner accounts.'],
            PartnerAccountsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Partner accounts of a client.'],
            InvoiceEmailsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Send log with recipients and bodies.'],
            InvoiceEntriesRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Time linked to a document, with rates and amounts.'],
            InvoicePaymentsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Payments of a document.'],
            ProjectKnowledgeRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Knowledge articles linked to a project.'],
            ProjectTasksTimeRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Worked time, estimates and billing state per task.'],
            ProjectTimeEntriesRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Measured time of a project.'],
            SubtasksRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Subtasks with the internal task fields.'],
            TaskCommentsRelationManager::class => ['admin' => true, 'partner' => false, 'reason' => 'Internal comments and the internal flag.'],

            // Test-only
            CanaryRecordResource::class => ['admin' => true, 'partner' => true, 'reason' => 'Canary resource of the isolation harness; registered only while the harness is on.', 'testOnly' => true],
        ];
    }

    /**
     * Every /api/v1 route, keyed by route name, with the one ability it demands. An Admin token carrying that
     * ability is not refused; a Partner token is answered 401 whatever its abilities.
     *
     * @return array<string, array{ability: string, admin: bool, partner: bool, reason: string}>
     */
    public static function apiEndpoints(): array
    {
        return [
            // ability time:read
            'api.v1.time-entries.index' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],
            'api.v1.time-entries.show' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],
            'api.v1.clients.index' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],
            'api.v1.clients.show' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],
            'api.v1.projects.index' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],
            'api.v1.projects.show' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],
            'api.v1.tasks.index' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],
            'api.v1.tasks.show' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of time and lookups.'],

            // ability time:write
            'api.v1.time-entries.store' => ['ability' => 'time:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of time entries.'],
            'api.v1.time-entries.batch' => ['ability' => 'time:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of time entries.'],
            'api.v1.time-entries.update' => ['ability' => 'time:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of time entries.'],
            'api.v1.time-entries.destroy' => ['ability' => 'time:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of time entries.'],

            // ability finance:read
            'api.v1.transactions.index' => ['ability' => 'finance:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of finance.'],
            'api.v1.transactions.show' => ['ability' => 'finance:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of finance.'],
            'api.v1.transaction-categories.index' => ['ability' => 'finance:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of finance.'],
            'api.v1.transaction-categories.show' => ['ability' => 'finance:read', 'admin' => true, 'partner' => false, 'reason' => 'Read of finance.'],

            // ability finance:write
            'api.v1.transactions.store' => ['ability' => 'finance:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of finance.'],
            'api.v1.transactions.batch' => ['ability' => 'finance:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of finance.'],
            'api.v1.transactions.update' => ['ability' => 'finance:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of finance.'],
            'api.v1.transactions.destroy' => ['ability' => 'finance:write', 'admin' => true, 'partner' => false, 'reason' => 'Write of finance.'],

            // ability contacts:read
            'api.v1.contacts.birthdays' => ['ability' => 'contacts:read', 'admin' => true, 'partner' => false, 'reason' => 'Personal data of client contacts.'],
        ];
    }

    /**
     * The one MCP endpoint of the AI clients (Phase 24, D-03, PD-24-14, PD-24-20). It is one URI with three HTTP
     * methods behind the OAuth guard and the scope gate; which tool a connection may call is decided by the tool.
     * An access token of an active Admin with the scope passes the gate, a Partner token is refused 401.
     *
     * @return array{uri: string, methods: list<string>, scope: string, admin: bool, partner: bool, reason: string}
     */
    public static function mcpEndpoint(): array
    {
        return [
            'uri' => 'mcp',
            'methods' => ['GET', 'POST', 'DELETE'],
            'scope' => 'mcp:use',
            'admin' => true,
            'partner' => false,
            'reason' => 'Admin-only MCP server for AI clients; the OAuth guard resolves no Partner, so a Partner token is refused 401.',
        ];
    }

    /**
     * Every tool of the MCP server, keyed by its MCP name, with the one ability a token needs to see and call it and
     * whether it writes (Phase 24, D-03, D-22, D-23, PD-24-14, PD-24-20). The tools sit behind the one endpoint of
     * mcpEndpoint(), so each is Admin-only like the endpoint: a Partner token never reaches the server. The audit
     * tests/Audit/McpAccessTest.php compares this list with the tools the server registers, in both directions, and
     * with the ability and the write flag of each tool class.
     *
     * @return array<string, array{ability: string, write: bool, admin: bool, partner: bool, reason: string}>
     */
    public static function mcpTools(): array
    {
        return [
            // ability knowledge:read
            'get_article' => ['ability' => 'knowledge:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Reads one visible article as Markdown; archived articles are not found and sensitive content is refused without any field.'],
            'search_knowledge' => ['ability' => 'knowledge:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Full-text search over the visible knowledge.'],
            'list_recent' => ['ability' => 'knowledge:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Recently edited visible knowledge.'],
            'list_folders_and_tags' => ['ability' => 'knowledge:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Folders and tags with counts of visible articles.'],

            // ability knowledge:write
            'create_article' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Creates a general article through the one save path.'],
            'update_article' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Changes a visible article through the one save path.'],
            'create_tag' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Creates a knowledge tag or returns the existing one.'],
            'create_incident' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Creates an incident hub with its rows.'],
            'add_incident_row' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Adds a row to a visible incident hub.'],
            'update_incident_row' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Changes a row of a visible incident hub.'],
            'remove_incident_row' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Removes a row of a visible incident hub for good.'],
            'add_incident_page' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Adds a typed sub-page to a visible incident hub.'],
            'open_retrospective' => ['ability' => 'knowledge:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Opens the retrospective of a selectable project.'],

            // ability crm:read
            'list_clients' => ['ability' => 'crm:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Lookup of clients by id and name only.'],
            'get_client' => ['ability' => 'crm:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Lookup of one client by id and name only.'],
            'list_projects' => ['ability' => 'crm:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Lookup of projects without rates or prices.'],
            'get_project' => ['ability' => 'crm:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Lookup of one project without rates or prices.'],
            'list_tasks' => ['ability' => 'crm:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Lookup of tasks without descriptions, dates or people.'],
            'get_task' => ['ability' => 'crm:read', 'write' => false, 'admin' => true, 'partner' => false, 'reason' => 'Lookup of one task with its description, without dates, people or prices.'],

            // ability crm:write
            'create_task' => ['ability' => 'crm:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Creates a task through the action of the panel.'],
            'update_task' => ['ability' => 'crm:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Changes only the given fields of a task.'],
            'add_task_comment' => ['ability' => 'crm:write', 'write' => true, 'admin' => true, 'partner' => false, 'reason' => 'Adds an internal comment that no client sees.'],
        ];
    }

    /**
     * Every plain Livewire component under app/Livewire. They sit outside the panel registry, so each refuses a
     * Partner on its own.
     *
     * @return array<class-string, array{admin: bool, partner: bool, reason: string}>
     */
    public static function livewireComponents(): array
    {
        return [
            SignalDay::class => ['admin' => true, 'partner' => false, 'reason' => 'Daily planner card of the Admin.'],
            RecentEntriesPanel::class => ['admin' => true, 'partner' => false, 'reason' => 'Recent measured time entries of the Admin.'],
            TimerBar::class => ['admin' => true, 'partner' => false, 'reason' => 'Timer of the Admin.'],
        ];
    }

    /**
     * The Horizon dashboard: the Admin opens it, a Partner is answered 403 on every Horizon GET route.
     *
     * @return array{dashboard: string, prefix: string, admin: bool, partner: bool, reason: string}
     */
    public static function horizon(): array
    {
        return [
            'dashboard' => 'horizon.index',
            'prefix' => 'horizon.',
            'admin' => true,
            'partner' => false,
            'reason' => 'The dashboard lists job payloads, so only the Admin may open it.',
        ];
    }

    /**
     * The record states an ability row may name (R-12-04-1): the record of the own client that the Partner may see
     * (own_visible), a second own visible record that differs in a way an ability cares about (own_visible_other:
     * a task of the Admin in a closed status), a file the Partner uploaded (own_upload), an own record that is
     * hidden from the Partner (own_hidden) and a record of the other client (foreign).
     *
     * @var list<string>
     */
    public const array STATES = ['own_visible', 'own_visible_other', 'own_upload', 'own_hidden', 'foreign'];

    /**
     * The abilities asked on a class (no record) and on a record.
     *
     * @var list<string>
     */
    public const array CLASS_ABILITIES = ['viewAny', 'create'];

    /** @var list<string> */
    public const array RECORD_ABILITIES = ['view', 'update', 'delete', 'comment', 'escalate', 'clearEscalation', 'editDescription', 'attach', 'share', 'export'];

    /**
     * What a Partner with a client may do with each entity a Partner can see (D-03, R-12-04-1). Per model class:
     * 'class' answers the abilities asked without a record, 'records' answers each record ability per record state.
     * The Admin may do everything. For `attach` the record is the task the file would hang on. KnowledgeArticle and
     * KnowledgeArticleImage are Partner-visible since Phase 23 (only the shared general article of the own client and
     * its images); `share` and `export` are declared false for a Partner in every record state (PD-23-6).
     *
     * @return array<class-string, array{class: array<string, bool>, records: array<string, array<string, bool>>}>
     */
    public static function partnerAbilities(): array
    {
        return [
            Project::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                ],
            ],
            Task::class => [
                'class' => ['viewAny' => true, 'create' => true],
                'records' => [
                    'view' => ['own_visible' => true, 'own_visible_other' => true, 'own_hidden' => false, 'foreign' => false],
                    'comment' => ['own_visible' => true, 'own_visible_other' => true, 'own_hidden' => false, 'foreign' => false],
                    'escalate' => ['own_visible' => true, 'own_visible_other' => true, 'own_hidden' => false, 'foreign' => false],
                    'editDescription' => ['own_visible' => true, 'own_visible_other' => false, 'own_hidden' => false, 'foreign' => false],
                    'clearEscalation' => ['own_visible' => true, 'own_visible_other' => false, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_visible_other' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_visible_other' => false, 'own_hidden' => false, 'foreign' => false],
                ],
            ],
            TaskComment::class => [
                'class' => ['viewAny' => true, 'create' => true],
                'records' => [
                    'view' => ['own_visible' => true, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                ],
            ],
            Document::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'own_upload' => true, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_upload' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_upload' => true, 'own_hidden' => false, 'foreign' => false],
                    'attach' => ['own_visible' => true, 'own_visible_other' => false, 'foreign' => false],
                ],
            ],
            Invoice::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                ],
            ],
            InvoiceItem::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                ],
            ],
            CashReceipt::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'foreign' => false],
                    'update' => ['own_visible' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'foreign' => false],
                ],
            ],
            KnowledgeArticle::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'share' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'export' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                ],
            ],
            KnowledgeArticleImage::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'own_hidden' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'own_hidden' => false, 'foreign' => false],
                ],
            ],
            Tag::class => [
                'class' => ['viewAny' => false, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => false, 'foreign' => false],
                    'update' => ['own_visible' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'foreign' => false],
                ],
            ],
            CanaryRecord::class => [
                'class' => ['viewAny' => true, 'create' => false],
                'records' => [
                    'view' => ['own_visible' => true, 'foreign' => false],
                    'update' => ['own_visible' => false, 'foreign' => false],
                    'delete' => ['own_visible' => false, 'foreign' => false],
                ],
            ],
        ];
    }

    /**
     * partnerAbilities() flattened for a dataset (R-12-04-1): "Model ability state" => [model, ability, state], where
     * the state of a class-level row is `class`. Plain arrays, so the dataset needs no booted application.
     *
     * @return array<string, array{0: class-string, 1: string, 2: string}>
     */
    public static function abilityRows(): array
    {
        $rows = [];

        foreach (self::partnerAbilities() as $model => $abilities) {
            $short = substr($model, (int) strrpos($model, '\\') + 1);

            foreach (array_keys($abilities['class']) as $ability) {
                $rows["{$short} {$ability} class"] = [$model, $ability, 'class'];
            }

            foreach ($abilities['records'] as $ability => $states) {
                foreach (array_keys($states) as $state) {
                    $rows["{$short} {$ability} {$state}"] = [$model, $ability, $state];
                }
            }
        }

        return $rows;
    }

    /**
     * Every other isolated entity of the canary registry: closed to a Partner on every action (D-03, D-07), each
     * with the one-line reason it stays closed.
     *
     * @return array<class-string, string>
     */
    public static function adminOnlyModels(): array
    {
        return [
            Client::class => 'Clients carry rates, terms and billing data.',
            Contact::class => 'Personal data of the people of a client.',
            ClientInvitation::class => 'An invitation holds the invitee address and a token hash.',
            ProjectBilling::class => 'Rates, prices, estimate and the internal note of a project.',
            TaskChecklistItem::class => 'The private working list of the Admin on a task.',
            TaskBilling::class => 'Rates, prices and the internal note of a task.',
            TimeEntry::class => 'Measured time is closed to a Partner.',
            InvoiceAdmin::class => 'Internal note, conversion snapshot and PDF link of a billing document.',
            InvoiceItemSource::class => 'Rates and seconds a printed line was generated from.',
            InvoicePayment::class => 'Payments received for a billing document.',
            PaymentLink::class => 'The card payment link of a document with its references.',
            CardPayment::class => 'Card payment records and their provider references.',
            InvoiceEmail::class => 'The send log of a document with recipients and bodies.',
            PaymentConfirmation::class => 'The confirmation sent for a payment.',
            ExchangeRate::class => 'Exchange rates feed the converted amounts.',
            TransactionCategory::class => 'Categories of the finance module.',
            Transaction::class => 'Income and expense are finance.',
            DocumentArchive::class => 'ZIP archives bundle the files of every client.',
            ReportExport::class => 'Report exports hold measured time and rates.',
            KnowledgeArticleVersion::class => 'Immutable versions of the knowledge articles of the Admin.',
            KnowledgeFolder::class => 'The folder tree of the knowledge articles of the Admin.',
            KnowledgeVersionRedaction::class => 'Redaction records of the knowledge versions of the Admin: version, actor, scope and the length of the reason, never its text.',
            KnowledgeArticleVersionImage::class => 'Which stored knowledge version references which image of the same article.',
            IncidentCause::class => 'Causes of an incident of the Admin: hypothesis, confirmed or ruled out.',
            IncidentTimelineEntry::class => 'Timeline entries of an incident of the Admin.',
            IncidentAction::class => 'Actions taken during an incident of the Admin.',
            IncidentFollowUp::class => 'Follow-ups of an incident of the Admin with due date, status and an optional task link.',
            RetrospectiveTimeOverview::class => 'Stored time overview of a retrospective: whole seconds only, no rates or amounts.',
            SignalTask::class => 'Personal planner of the Admin.',
            SignalRecurringTask::class => 'Personal planner of the Admin.',
            SignalSetting::class => 'Personal planner of the Admin.',
            SignalDeepWorkDay::class => 'Personal planner of the Admin.',
            SignalDayOverride::class => 'Personal planner of the Admin.',
            SignalWeeklyGoal::class => 'Personal planner of the Admin.',
            SignalWeeklyRecap::class => 'Personal planner of the Admin.',
            Media::class => 'Stored objects reach a Partner only through the document rows.',
            Activity::class => 'The audit trail of who changed what.',
            WebhookCall::class => 'Incoming webhook payloads from the payment provider.',
            SettingsProperty::class => 'Operator settings: supplier data, bank accounts, numbering.',
        ];
    }

    /**
     * What is wrong with the ability declaration itself; empty when it is fine: an unknown state, an unknown
     * ability, a value that is not a boolean, a model without the class and record abilities, an empty reason.
     *
     * @return list<string>
     */
    public static function abilityProblems(): array
    {
        $problems = [];

        foreach (self::partnerAbilities() as $model => $abilities) {
            foreach (self::CLASS_ABILITIES as $ability) {
                if (! array_key_exists($ability, $abilities['class'])) {
                    $problems[] = "{$model} declares no class ability {$ability}";
                }
            }

            foreach (['view', 'update', 'delete'] as $ability) {
                if (! array_key_exists($ability, $abilities['records'])) {
                    $problems[] = "{$model} declares no record ability {$ability}";
                }
            }

            foreach ($abilities['class'] as $ability => $allowed) {
                if (! in_array($ability, self::CLASS_ABILITIES, true)) {
                    $problems[] = "{$model} declares the unknown class ability {$ability}";
                }

                if (! is_bool($allowed)) {
                    $problems[] = "{$model} {$ability} class must be a boolean";
                }
            }

            foreach ($abilities['records'] as $ability => $states) {
                if (! in_array($ability, self::RECORD_ABILITIES, true)) {
                    $problems[] = "{$model} declares the unknown record ability {$ability}";
                }

                foreach ($states as $state => $allowed) {
                    if (! in_array($state, self::STATES, true)) {
                        $problems[] = "{$model} {$ability} declares the unknown state {$state}";
                    }

                    if (! is_bool($allowed)) {
                        $problems[] = "{$model} {$ability} {$state} must be a boolean";
                    }
                }
            }
        }

        foreach (self::adminOnlyModels() as $model => $reason) {
            if (trim($reason) === '') {
                $problems[] = "Admin-only {$model} has an empty reason";
            }
        }

        return $problems;
    }

    /**
     * The words of a name no Partner surface may carry (R-12-04-3): the finance words rate, price, estimate, billing,
     * billable, internal, cnb, czk, exchange, payment, source, cost, budget and unbilled, and the measured-time words
     * hours, duration, minute, seconds, tracked, measured, spent, worked, elapsed and time. One case-insensitive
     * expression, matched as a substring against the whole name (relationship dots and camelCase included). The
     * word time carries a lookbehind for `date` and a lookahead for `stamp` and `zone`, so tracked_time, total_time,
     * time_entries, timeEntries and time_entries_sum_minutes match, while datetime, timestamp and timezone do not;
     * created_at, updated_at, escalated_at, deadline and the *_date names contain no listed word and stay outside it.
     */
    public const string FORBIDDEN_FIELD_PATTERN = '/rate|price|estimate|billing|billable|internal|cnb|czk|exchange|payment|source|cost|budget|unbilled|hours|duration|minute|seconds|tracked|measured|spent|worked|elapsed|(?<!date)time(?!stamp|zone)/i';

    /**
     * The kinds of field surface a Partner screen can have (R-12-04-2): the columns of a table, the entries of a
     * detail, the fields of a form, the filters of a table and, for a widget that reads rows without a Filament
     * table, the columns it selects.
     *
     * @var list<string>
     */
    public const array SURFACE_KINDS = ['table', 'infolist', 'form', 'filters', 'rows'];

    /**
     * Every field a Partner sees in a table, detail, form or filter, per surface (D-03, R-12-04-2). The key is
     * `{ShortClass}.{kind}` of a Partner Resource, relation manager, widget or the profile page, the value the
     * names the Partner may see, taken from the draft field rules; the runtime names must equal it. Relation
     * manager tables and forms are read on an own visible project or task.
     *
     * @return array<string, list<string>>
     */
    public static function partnerFields(): array
    {
        return [
            // "Moje projekty": name, key, status, priority, dates, description and tags of a project
            'PartnerProjectResource.table' => ['name', 'key', 'status', 'priority', 'start_date', 'end_date', 'tags'],
            'PartnerProjectResource.infolist' => ['name', 'key', 'status', 'description', 'start_date', 'end_date', 'priority', 'tags'],
            'PartnerProjectResource.form' => [],
            'PartnerProjectResource.filters' => [],

            // "Moje úkoly": reference, title, project key, status, priority, dates, people, parent, description, escalation
            'PartnerTaskResource.table' => ['reference', 'title', 'project.key', 'status', 'priority', 'due_date', 'assignee.name'],
            'PartnerTaskResource.infolist' => ['reference', 'title', 'project.key', 'status', 'priority', 'start_date', 'due_date', 'assignee.name', 'requester.name', 'parent.reference', 'description', 'escalated_at'],
            'PartnerTaskResource.form' => ['project_id', 'title', 'description', 'files'],
            'PartnerTaskResource.filters' => [],

            // "Faktury": what an own issued document prints and its derived state (IN-09)
            'PartnerInvoiceResource.table' => ['number', 'kind', 'issue_date', 'due_date', 'total', 'remaining', 'status'],
            'PartnerInvoiceResource.infolist' => [
                'number', 'kind', 'issue_date', 'taxable_supply_date', 'due_date', 'variable_symbol', 'currency',
                'supplier', 'customer',
                'payment_method', 'bank_account', 'payment_variable_symbol', 'amount_due', 'payment_due_date',
                'lines', 'description', 'quantity', 'unit_price', 'line_total',
                'summary_total', 'summary_paid', 'summary_remaining',
                'note', 'related_credit_note', 'related_invoice',
            ],
            'PartnerInvoiceResource.form' => [],
            'PartnerInvoiceResource.filters' => ['kind', 'status'],

            // "Znalosti": title, project name and change date of a shared article; the detail is two View components, so no entry
            'PartnerKnowledgeResource.table' => ['title', 'project.name', 'edited_at'],
            'PartnerKnowledgeResource.infolist' => [],
            'PartnerKnowledgeResource.form' => [],
            'PartnerKnowledgeResource.filters' => ['title'],

            // Cash receipts of an own issued document: number, date received, the printed amount and whether cancelled (Phase 15, D-13)
            'PartnerCashReceiptsRelationManager.table' => ['number', 'received_on', 'amount', 'state'],
            'PartnerCashReceiptsRelationManager.filters' => [],
            'PartnerCashReceiptsRelationManager.form' => [],

            // Files of an own project and task: name, description, size and date
            'PartnerProjectDocumentsRelationManager.table' => ['name', 'description', 'size_bytes', 'created_at'],
            'PartnerProjectDocumentsRelationManager.filters' => [],
            'PartnerProjectDocumentsRelationManager.form' => [],
            'PartnerTaskDocumentsRelationManager.table' => ['name', 'description', 'size_bytes', 'created_at'],
            'PartnerTaskDocumentsRelationManager.filters' => [],
            'PartnerTaskDocumentsRelationManager.form' => [],

            // Comments of an own task: the thread replaces the table, so the table has no column; the form adds a comment
            'PartnerTaskCommentsRelationManager.table' => [],
            'PartnerTaskCommentsRelationManager.filters' => [],
            'PartnerTaskCommentsRelationManager.form' => ['body', 'files'],

            // The Partner dashboard widgets
            'PartnerProjects.table' => ['name', 'key', 'status', 'priority', 'end_date'],
            'PartnerProjects.filters' => [],
            // The row keys it selects with the name of the project and of the assignee; no time, estimate, billing or checklist column
            'PartnerTasks.rows' => ['id', 'reference', 'title', 'status', 'due_date', 'project_id', 'assignee_id', 'project.id', 'project.name', 'assignee.id', 'assignee.name'],

            // The profile page: the own name, e-mail, password and notification switches
            'EditProfile.form' => [
                'name', 'email', 'password', 'passwordConfirmation', 'currentPassword',
                'notifications.comment.mail', 'notifications.comment.database',
                'notifications.escalation.mail', 'notifications.escalation.database',
                'notifications.assignment_change.mail', 'notifications.assignment_change.database',
            ],
        ];
    }

    /**
     * An allowed name that matches FORBIDDEN_FIELD_PATTERN and is allowed all the same, each with the reason
     * (R-12-04-3). The key is `{surface}#{name}`. The amounts and payment instructions printed on the Partner's own
     * issued documents are allowed by IN-09; this reading of "prices" (research A5) goes to the owner in plan 12-08.
     *
     * @return array<string, string>
     */
    public static function fieldExceptions(): array
    {
        return [
            'PartnerInvoiceResource.infolist#unit_price' => 'The unit price of an item printed on the own issued document; the Partner reads the whole printed document (IN-09, research A5).',
            'PartnerInvoiceResource.infolist#payment_method' => 'The payment method printed on the own issued document (transfer or online); a payment instruction, not a payment record (IN-09).',
            'PartnerInvoiceResource.infolist#payment_variable_symbol' => 'The variable symbol printed in the payment instructions of the own issued document (IN-09).',
            'PartnerInvoiceResource.infolist#payment_due_date' => 'The due date printed in the payment instructions of the own issued document (IN-09).',
        ];
    }

    /**
     * The Partner screens that need no field surface, with the reason: the Dashboard holds only the widgets, which
     * are declared on their own, and the canary resource exists only for the isolation harness.
     *
     * @return array<class-string, string>
     */
    public static function fieldSurfaceExemptions(): array
    {
        return [
            Dashboard::class => 'The Dashboard shows neutral text and the Partner widgets only; the widgets carry their own surfaces.',
            CanaryRecordResource::class => 'Test-only canary resource of the isolation harness; it is no screen of the product.',
        ];
    }

    /**
     * What is wrong with the field declaration itself; empty when it is fine: a surface key that is not
     * `{ShortClass}.{kind}`, a value that is not a list of non-empty strings, an exception without a reason or
     * for no declared field, an exemption without a reason.
     *
     * @return list<string>
     */
    public static function fieldProblems(): array
    {
        $problems = [];

        foreach (self::partnerFields() as $surface => $names) {
            $parts = explode('.', $surface);

            if (count($parts) !== 2 || $parts[0] === '' || ! in_array($parts[1], self::SURFACE_KINDS, true)) {
                $problems[] = "Field surface {$surface} must be {ShortClass}.{kind} with a kind of ".implode(', ', self::SURFACE_KINDS);
            }

            foreach ($names as $name) {
                if (! is_string($name) || trim($name) === '') {
                    $problems[] = "Field surface {$surface} declares an empty name";
                }
            }

            if (count($names) !== count(array_unique($names))) {
                $problems[] = "Field surface {$surface} declares a name twice";
            }
        }

        foreach (self::fieldExceptions() as $key => $reason) {
            [$surface, $name] = array_pad(explode('#', $key, 2), 2, '');

            if (! in_array($name, self::partnerFields()[$surface] ?? [], true)) {
                $problems[] = "Field exception {$key} names a field that is not declared";
            } elseif (preg_match(self::FORBIDDEN_FIELD_PATTERN, $name) !== 1) {
                $problems[] = "Field exception {$key} excuses a name the pattern does not match";
            }

            if (trim($reason) === '') {
                $problems[] = "Field exception {$key} has an empty reason";
            }
        }

        foreach (self::fieldSurfaceExemptions() as $class => $reason) {
            if (trim($reason) === '') {
                $problems[] = "Field surface exemption {$class} has an empty reason";
            }
        }

        return $problems;
    }

    /**
     * What is wrong with the declaration itself; empty when it is fine. A row needs its keys, boolean answers and
     * a reason that is not empty or whitespace.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $problems = [];

        foreach (['panel class' => self::panelClasses(), 'Livewire component' => self::livewireComponents()] as $kind => $rows) {
            foreach ($rows as $class => $row) {
                $problems = [...$problems, ...self::rowProblems("{$kind} {$class}", $row, ['admin', 'partner', 'reason'])];
            }
        }

        foreach (self::apiEndpoints() as $route => $row) {
            $problems = [...$problems, ...self::rowProblems("API route {$route}", $row, ['ability', 'admin', 'partner', 'reason'])];

            if (($row['admin'] ?? null) !== true || ($row['partner'] ?? null) !== false) {
                $problems[] = "API route {$route} must declare admin true and partner false";
            }
        }

        return [
            ...$problems,
            ...self::mcpEndpointProblems(self::mcpEndpoint()),
            ...self::mcpToolProblems(self::mcpTools()),
            ...self::rowProblems('Horizon', self::horizon(), ['dashboard', 'prefix', 'admin', 'partner', 'reason']),
            ...self::abilityProblems(),
            ...self::fieldProblems(),
        ];
    }

    /**
     * What is wrong with the declaration of the MCP endpoint; empty when it is fine. The row needs its keys and a
     * reason, and must be Admin-only: admin true, partner false. Pure over the given row, so a planted row can be
     * checked.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    public static function mcpEndpointProblems(array $row): array
    {
        $problems = self::rowProblems('MCP endpoint', $row, ['uri', 'methods', 'scope', 'admin', 'partner', 'reason']);

        if (($row['admin'] ?? null) !== true || ($row['partner'] ?? null) !== false) {
            $problems[] = 'MCP endpoint must declare admin true and partner false';
        }

        return $problems;
    }

    /**
     * What is wrong with the declaration of the MCP tools; empty when it is fine. Every row needs its keys, a reason,
     * a boolean write flag, one of the abilities of the endpoint gate and the Admin-only answers (admin true, partner
     * false). Pure over the given rows, so a planted row can be checked.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return list<string>
     */
    public static function mcpToolProblems(array $rows): array
    {
        $problems = [];

        foreach ($rows as $tool => $row) {
            $label = "MCP tool {$tool}";

            $problems = [...$problems, ...self::rowProblems($label, $row, ['ability', 'write', 'admin', 'partner', 'reason'])];

            if (array_key_exists('write', $row) && ! is_bool($row['write'])) {
                $problems[] = "{$label} must declare write as a boolean";
            }

            if (array_key_exists('ability', $row) && ! in_array($row['ability'], array_map(static fn (ApiAbility $ability): string => $ability->value, ApiAbility::mcp()), true)) {
                $problems[] = "{$label} names an ability the endpoint does not gate";
            }

            if (($row['admin'] ?? null) !== true || ($row['partner'] ?? null) !== false) {
                $problems[] = "{$label} must declare admin true and partner false";
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keys
     * @return list<string>
     */
    private static function rowProblems(string $label, array $row, array $keys): array
    {
        $problems = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $row)) {
                $problems[] = "{$label} has no {$key}";
            }
        }

        foreach (['admin', 'partner'] as $key) {
            if (array_key_exists($key, $row) && ! is_bool($row[$key])) {
                $problems[] = "{$label} must declare {$key} as a boolean";
            }
        }

        if (array_key_exists('reason', $row) && (! is_string($row['reason']) || trim($row['reason']) === '')) {
            $problems[] = "{$label} has an empty reason";
        }

        return $problems;
    }
}
