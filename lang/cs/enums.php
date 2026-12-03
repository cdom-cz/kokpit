<?php

declare(strict_types=1);

return [

    'role_name' => [
        'admin' => 'Administrátor',
        'partner' => 'Partner',
    ],

    'bank_account_format' => [
        'europe_1' => 'Evropa 1 (číslo účtu)',
        'europe_2' => 'Evropa 2 (pouze IBAN)',
        'world' => 'Svět',
    ],

    'document_kind' => [
        'invoice' => 'Faktura',
        'proforma' => 'Zálohová faktura',
        'credit_note' => 'Dobropis',
        'cash_receipt' => 'Příjmový pokladní doklad',
        'task' => 'Úkol',
    ],

    'document_owner_type' => [
        'client' => 'Klient',
        'project' => 'Projekt',
        'task' => 'Úkol',
        'task_comment' => 'Komentář',
        'transaction' => 'Transakce',
        'invoice' => 'Doklad',
        'cash_receipt' => 'Příjmový doklad',
    ],

    // DocumentTypeGroup: the file-type groups of the central documents listing (plan 09-14).
    'document_type_group' => [
        'image' => 'Obrázky',
        'pdf' => 'PDF',
        'text' => 'Textové dokumenty',
        'spreadsheet' => 'Tabulky',
        'presentation' => 'Prezentace',
        'archive' => 'Archivy',
        'other' => 'Ostatní',
    ],

    'vat_mode' => [
        'non_payer' => 'Neplátce DPH',
        'payer' => 'Plátce DPH',
    ],

    'invitation_state' => [
        'pending' => 'Čeká',
        'accepted' => 'Přijata',
        'revoked' => 'Zrušena',
        'expired' => 'Vypršela',
    ],

    'client_stage' => [
        'lead' => 'Zájemce',
        'active' => 'Aktivní',
        'paused' => 'Pozastavený',
        'ended' => 'Ukončený',
    ],

    'invoice_language' => [
        'cs' => 'Čeština',
        'en' => 'Angličtina',
    ],

    'project_status' => [
        'planned' => 'Plánovaný',
        'to_clarify' => 'K upřesnění',
        'in_progress' => 'V realizaci',
        'in_review' => 'Ke kontrole',
        'ready_to_release' => 'K vypuštění',
        'done' => 'Dokončeno',
    ],

    'project_priority' => [
        'low' => 'Nízká',
        'normal' => 'Normální',
        'high' => 'Vysoká',
        'urgent' => 'Naléhavá',
    ],

    'billing_type' => [
        'hourly' => 'Hodinová sazba',
        'fixed_price' => 'Pevná cena',
    ],

    'task_billing_type' => [
        'inherit' => 'Podle projektu',
        'hourly' => 'Hodinová sazba',
        'fixed_price' => 'Pevná cena',
        'non_billable' => 'Nefakturovat',
    ],

    'billing_source' => [
        'task' => 'Tento úkol',
        'parent_task' => 'Nadřazený úkol',
        'project' => 'Projekt',
        'client' => 'Klient',
    ],

    'time_billing_state' => [
        'unbilled' => 'Nevyfakturováno',
        'billed' => 'Vyfakturováno',
        'non_billable' => 'Nefakturovatelné',
    ],

    'activity_source_label' => [
        'web' => 'Web',
        'console' => 'Konzole',
        'job' => 'Úloha na pozadí',
        'webhook' => 'Webhook',
        'api' => 'API',
        'mcp' => 'MCP',
    ],

    'health_status' => [
        'ok' => 'V pořádku',
        'warning' => 'Varování',
        'error' => 'Chyba',
        'not_available' => 'Nedostupné',
    ],

    'health_slot' => [
        'failed_jobs' => 'Selhané úlohy',
        'oldest_pending_job' => 'Nejstarší čekající úloha',
        'scheduler_heartbeat' => 'Tep plánovače',
        'last_rate_date' => 'Datum posledního kurzu',
        'unprocessed_webhooks' => 'Nezpracované webhooky',
        'stripe' => 'Stripe',
        'unsent_invoice_emails' => 'Neodeslané e-maily s fakturou',
    ],

    'notification_event' => [
        'task_created' => 'Nový úkol od klienta',
        'comment' => 'Nový komentář',
        'escalation' => 'Eskalace úkolu',
        'assignment_change' => 'Změna úkolu',
    ],

    'notification_channel' => [
        'mail' => 'E-mail',
        'database' => 'Zvonek',
    ],

    'signal_category' => [
        'main' => 'Hlavní',
        'medium' => 'Střední',
        'other' => 'Ostatní',
        'extra' => 'Dodatečný',
    ],

    'report_export_status' => [
        'pending' => 'Připravuje se',
        'ready' => 'Hotovo',
        'failed' => 'Selhalo',
    ],

    'document_archive_status' => [
        'pending' => 'Připravuje se',
        'ready' => 'Hotovo',
        'failed' => 'Selhalo',
    ],

    'report_export_format' => [
        'csv' => 'CSV',
        'xlsx' => 'XLSX',
    ],

    'transaction_type' => [
        'income' => 'Příjem',
        'expense' => 'Výdaj',
    ],

    'czk_source' => [
        'identity' => 'Kč',
        'cnb' => 'Kurz ČNB',
        'manual' => 'Zadáno ručně',
        'custom' => 'Vlastní kurz',
    ],

    // Invoicing (plan 10-33): the document kinds, the stored state and the derived display status.
    'invoice_kind' => [
        'invoice' => 'Faktura',
        'proforma' => 'Zálohová faktura',
        'credit_note' => 'Dobropis',
    ],

    'invoice_state' => [
        'draft' => 'Koncept',
        'issued' => 'Vystaveno',
    ],

    'invoice_lock_state' => [
        'open' => 'Lze upravit',
        'locked' => 'Uzamčeno',
    ],

    // Phase 14 (D-01): how one invoice or proforma is paid.
    'document_payment_method' => [
        'transfer' => 'Bankovní převod',
        'online' => 'Online platba kartou',
        'cash' => 'Hotově',
    ],

    'invoice_status' => [
        'draft' => 'Koncept',
        'unpaid' => 'Nezaplaceno',
        'partially_paid' => 'Částečně zaplaceno',
        'overdue' => 'Po splatnosti',
        'paid' => 'Zaplaceno',
        'cancelled' => 'Stornováno',
        'converted' => 'Převedeno na fakturu',
        'awaiting_invoice' => 'Zaplacená záloha bez faktury',
        'credit_note' => 'Dobropis',
    ],

    // The Partner has no draft; a paid proforma reads as paid whether or not its invoice exists.
    'invoice_status_partner' => [
        'unpaid' => 'Čeká na úhradu',
        'partially_paid' => 'Částečně zaplaceno',
        'overdue' => 'Po splatnosti',
        'paid' => 'Zaplaceno',
        'cancelled' => 'Stornováno',
        'converted' => 'Zaplaceno',
        'awaiting_invoice' => 'Zaplaceno',
        'credit_note' => 'Dobropis',
    ],

    // The tabs of the invoice list (plan 10-19); the last one is the paid proforma still waiting for its invoice.
    'invoice_list_tab' => [
        'all' => 'Všechny',
        'drafts' => 'Koncepty',
        'unpaid' => 'Nezaplacené',
        'overdue' => 'Po splatnosti',
        'paid' => 'Zaplacené',
        'cancelled' => 'Stornované',
        'awaiting_invoice' => 'Zálohy k vyfakturování',
    ],

    'invoice_item_origin' => [
        'time' => 'Z času',
        'fixed_amount' => 'Pevná částka',
        'manual' => 'Ruční položka',
    ],

    'item_grouping' => [
        'project' => 'Podle projektu',
        'task' => 'Podle úkolu',
    ],

    'payment_method' => [
        'transfer' => 'Převodem',
        'cash' => 'Hotově',
        'card' => 'Kartou',
    ],

    'invoice_email_state' => [
        'queued' => 'Ve frontě',
        'sending' => 'Odesílá se',
        'sent' => 'Odesláno',
        'failed' => 'Odeslání selhalo',
        'skipped' => 'Neodesláno (vypnuto u klienta)',
    ],

    'payment_confirmation_state' => [
        'queued' => 'Čeká na odeslání',
        'sending' => 'Čeká na odeslání',
        'sent' => 'Odesláno',
        'failed' => 'Neodesláno',
        'skipped' => 'Bez e-mailu',
    ],

    'payment_link_state' => [
        'pending' => 'Připravuje se',
        'active' => 'Aktivní',
        'failed' => 'Vytvoření selhalo',
        'deactivated' => 'Deaktivován',
    ],

    'payment_link_deactivation' => [
        'paid' => 'Doklad je zaplacený.',
        'cancelled' => 'Doklad byl stornován.',
        'amount_changed' => 'Po částečné platbě se nabízená částka změnila.',
        'manual' => 'Deaktivován ručně.',
        'replaced' => 'Nahrazen novým odkazem.',
    ],

    'card_payment_type' => [
        'matched' => 'Spárovaná',
        'duplicate' => 'Duplicitní',
        'unmatched' => 'Nespárovaná',
        'refund' => 'Vrácení',
    ],

    'card_payment_reason' => [
        'amount' => 'Jiná částka než nabízel odkaz',
        'currency' => 'Jiná měna než nabízel odkaz',
        'already_paid' => 'Doklad už je zaplacený',
        'cancelled' => 'Doklad je stornovaný',
        'undetermined' => 'Doklad nelze určit',
    ],

    'card_payment_resolution' => [
        'none' => 'Nevyřešeno',
        'assigned' => 'Přiřazeno k dokladu',
        'noted' => 'Vyřešeno poznámkou',
        'returned' => 'Vrácení peněz zaevidováno',
    ],

    'card_payment_status' => [
        'booked' => 'Zapsáno k dokladu',
        'payment_deleted' => 'Smazaná platba',
        'unresolved' => 'Nevyřešeno',
        'resolved' => 'Vyřešeno',
    ],

    'article_kind' => [
        'general' => 'Obecný článek',
        'incident' => 'Incident',
        'incident_page' => 'Podstránka incidentu',
        'retrospective' => 'Retrospektiva',
    ],

    'incident_severity' => [
        'sev1' => 'SEV1',
        'sev2' => 'SEV2',
        'sev3' => 'SEV3',
        'sev4' => 'SEV4',
    ],

    'incident_status' => [
        'open' => 'Otevřený',
        'resolved' => 'Vyřešený',
        'closed' => 'Uzavřený',
    ],

    'incident_page_type' => [
        'overview' => 'Přehled',
        'report' => 'Zpráva',
        'changes' => 'Změny',
        'runbook' => 'Runbook',
        'monitoring' => 'Monitoring',
        'tasks' => 'Úkoly',
    ],

    'cause_state' => [
        'hypothesis' => 'Hypotéza',
        'confirmed' => 'Potvrzená',
        'ruled_out' => 'Vyloučená',
    ],

    'follow_up_status' => [
        'open' => 'Otevřený',
        'done' => 'Hotový',
        'cancelled' => 'Zrušený',
    ],

];
