<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanModule extends Model
{
    protected $guarded = [];

    /** Availability of a module. Coming soon = can be put in a plan and shown, but cannot be used yet. */
    public const STATUSES = ['live' => 'Live', 'beta' => 'Beta', 'coming_soon' => 'Coming soon'];

    private static ?array $soonCache = null;

    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    public static function flushCache(): void
    {
        static::$soonCache = null;
    }

    /** Keys of modules that are announced but not usable yet (cached for the request). */
    public static function comingSoonKeys(): array
    {
        return static::$soonCache ??= static::where('status', 'coming_soon')->pluck('key')->all();
    }

    /** Turns a starter-pack meta array into column values. */
    public static function metaAttributes(array $meta): array
    {
        $i = $meta['integration'] ?? null;

        return array_filter([
            'status' => $meta['status'] ?? null,
            'is_integration' => $i ? true : null,
            'integration_category' => $i['category'] ?? null,
            'integration_provider' => $i['provider'] ?? null,
            'brand_bg' => $i['bg'] ?? null,
            'brand_fg' => $i['fg'] ?? null,
        ], fn ($v) => $v !== null);
    }

    /**
     * Icon picker, grouped. icon => search keywords.
     * Bootstrap Icons has no Gmail / Outlook logo, so those use the closest icon and are findable by name.
     * bi-twitter-x and bi-threads need Bootstrap Icons 1.11+; bi-twitter works on older versions.
     */
    public const ICON_GROUPS = [
        'Social media' => [
            'bi-facebook' => 'facebook meta fb', 'bi-instagram' => 'instagram insta', 'bi-linkedin' => 'linkedin',
            'bi-twitter-x' => 'x twitter', 'bi-twitter' => 'twitter tweet', 'bi-youtube' => 'youtube video',
            'bi-whatsapp' => 'whatsapp wa', 'bi-telegram' => 'telegram', 'bi-tiktok' => 'tiktok',
            'bi-pinterest' => 'pinterest', 'bi-reddit' => 'reddit', 'bi-snapchat' => 'snapchat',
            'bi-discord' => 'discord', 'bi-slack' => 'slack', 'bi-messenger' => 'messenger facebook chat',
            'bi-threads' => 'threads', 'bi-wechat' => 'wechat', 'bi-skype' => 'skype', 'bi-line' => 'line',
        ],
        'Email & messages' => [
            'bi-envelope' => 'email mail', 'bi-envelope-at' => 'gmail email address mail', 'bi-envelope-open' => 'email open read',
            'bi-envelope-paper' => 'newsletter email', 'bi-envelope-check' => 'email verified', 'bi-inbox' => 'inbox email',
            'bi-mailbox' => 'mailbox email', 'bi-send' => 'send email message', 'bi-reply' => 'reply email',
            'bi-google' => 'google gmail workspace', 'bi-microsoft' => 'microsoft outlook office 365',
            'bi-chat-dots' => 'chat message', 'bi-chat-left-text' => 'chat message', 'bi-chat-square-text' => 'sms text message',
            'bi-megaphone' => 'campaign marketing announce', 'bi-bell' => 'notification alert', 'bi-broadcast' => 'broadcast bulk',
        ],
        'Calls & meetings' => [
            'bi-telephone' => 'call phone', 'bi-telephone-inbound' => 'incoming call', 'bi-telephone-outbound' => 'outgoing call',
            'bi-headset' => 'support helpdesk call center', 'bi-camera-video' => 'video meeting zoom meet', 'bi-mic' => 'voice audio',
            'bi-voicemail' => 'voicemail', 'bi-phone' => 'mobile app phone',
        ],
        'Calendar & time' => [
            'bi-calendar' => 'calendar', 'bi-calendar2' => 'calendar', 'bi-calendar3' => 'calendar', 'bi-calendar-check' => 'calendar booking appointment',
            'bi-calendar-event' => 'calendar event meeting', 'bi-calendar-plus' => 'calendar add schedule', 'bi-calendar-week' => 'calendar week google calendar',
            'bi-calendar-date' => 'calendar date', 'bi-alarm' => 'reminder alarm', 'bi-clock' => 'time clock', 'bi-clock-history' => 'history follow up',
            'bi-hourglass-split' => 'trial waiting', 'bi-stopwatch' => 'timer sla',
        ],
        'Sales & CRM' => [
            'bi-people' => 'contacts people team', 'bi-person-lines-fill' => 'leads contacts list', 'bi-person-plus' => 'new lead add contact',
            'bi-person-badge' => 'id badge employee', 'bi-person-vcard' => 'contact card', 'bi-building' => 'company organisation', 'bi-buildings' => 'companies accounts',
            'bi-kanban' => 'pipeline deals board', 'bi-funnel' => 'funnel pipeline filter', 'bi-bullseye' => 'goal target', 'bi-trophy' => 'won deals win',
            'bi-diagram-2' => 'partners relationship', 'bi-pin-map' => 'location map', 'bi-geo-alt' => 'location address', 'bi-tags' => 'tags labels',
            'bi-star' => 'favourite score', 'bi-bookmark-star' => 'priority', 'bi-clipboard-check' => 'qualified checklist',
        ],
        'Marketing & analytics' => [
            'bi-graph-up' => 'analytics growth report', 'bi-graph-up-arrow' => 'analytics growth sales report', 'bi-bar-chart' => 'chart report', 'bi-bar-chart-line' => 'chart report',
            'bi-pie-chart' => 'chart report', 'bi-speedometer2' => 'dashboard', 'bi-clipboard-data' => 'report data', 'bi-eye' => 'tracking views',
            'bi-search' => 'seo search', 'bi-globe' => 'website web', 'bi-link-45deg' => 'link url', 'bi-qr-code' => 'qr code',
            'bi-input-cursor-text' => 'form web form', 'bi-file-earmark-richtext' => 'landing page content', 'bi-postcard' => 'postcard mailer',
        ],
        'Finance' => [
            'bi-credit-card' => 'payment card billing', 'bi-wallet2' => 'wallet payments', 'bi-cash-coin' => 'cash money revenue', 'bi-currency-rupee' => 'rupee inr price',
            'bi-receipt' => 'invoice bill receipt', 'bi-receipt-cutoff' => 'invoice bill', 'bi-bank' => 'bank', 'bi-piggy-bank' => 'savings',
            'bi-percent' => 'discount tax gst', 'bi-file-earmark-text' => 'quotation document quote',
        ],
        'Automation, AI & security' => [
            'bi-robot' => 'ai chatbot bot', 'bi-stars' => 'ai assistant', 'bi-lightning-charge' => 'automation fast', 'bi-diagram-3' => 'workflow automation',
            'bi-magic' => 'automation magic', 'bi-cpu' => 'ai', 'bi-plug' => 'integration api', 'bi-code-slash' => 'api developer code',
            'bi-gear' => 'settings', 'bi-sliders' => 'settings controls', 'bi-cloud' => 'cloud', 'bi-cloud-arrow-up' => 'import upload sync',
            'bi-database' => 'data', 'bi-shield-check' => 'security verified', 'bi-shield-lock' => 'security roles permission', 'bi-key' => 'access key',
        ],
        'Work & general' => [
            'bi-check2-square' => 'tasks todo', 'bi-list-check' => 'tasks checklist', 'bi-card-checklist' => 'checklist form', 'bi-journal-text' => 'notes',
            'bi-book' => 'knowledge base docs', 'bi-folder2-open' => 'documents files', 'bi-file-earmark-pdf' => 'pdf', 'bi-paperclip' => 'attachment',
            'bi-pencil-square' => 'edit notes', 'bi-puzzle' => 'module addon', 'bi-grid-1x2' => 'module layout', 'bi-lightbulb' => 'idea',
            'bi-box-seam' => 'product inventory', 'bi-boxes' => 'inventory stock', 'bi-truck' => 'delivery fleet vehicle', 'bi-fuel-pump' => 'fuel',
            'bi-patch-check' => 'verified', 'bi-heart' => 'favourite', 'bi-flag' => 'flag', 'bi-shop' => 'store shop',
        ],
    ];

    /**
     * One-click CRM modules (HubSpot-style). key => [label, icon, description, meta?]
     * meta = ['status' => live|beta|coming_soon, 'integration' => [category, provider, bg, fg]]
     * An integration module is listed in the Integrations hub. "provider" links it to a connector that exists in code.
     */
    public const STARTER_PACK = [
        'integrations' => ['Integrations', 'bi-plug', 'Connect your mailbox, calendar and other apps'],
        'leads' => ['Leads', 'bi-person-lines-fill', 'Capture, score and track every lead'],
        'contacts' => ['Contacts', 'bi-people', 'Contact directory with full history'],
        'companies' => ['Companies', 'bi-buildings', 'Accounts and organisations'],
        'deals' => ['Deals & Pipeline', 'bi-kanban', 'Drag-and-drop sales pipeline'],
        'tasks' => ['Tasks & Reminders', 'bi-check2-square', 'Follow-up tasks with due dates'],
        'chat' => ['Chat Inbox', 'bi-chat-dots', 'WhatsApp and team chat inbox'],
        'calendar' => ['Calendar', 'bi-calendar-event', 'Meetings, follow-ups and scheduling'],
        'google_calendar' => ['Google Calendar Sync', 'bi-calendar-week', 'Sync follow-ups and meetings with your calendar', ['status' => 'coming_soon', 'integration' => ['category' => 'calendar', 'provider' => null, 'bg' => '#E8F0FE', 'fg' => '#1A73E8']]],
        'email' => ['Email', 'bi-envelope', 'Send and track emails from the CRM'],
        'gmail' => ['Gmail', 'bi-envelope-at', 'Send email from your Gmail account and log it on the lead', ['integration' => ['category' => 'email', 'provider' => 'gmail', 'bg' => '#FDECEA', 'fg' => '#D93025']]],
        'yahoo' => ['Yahoo Mail', 'bi-envelope-paper', 'Send email from your Yahoo account', ['integration' => ['category' => 'email', 'provider' => 'yahoo', 'bg' => '#F1E9FF', 'fg' => '#6001D2']]],
        'outlook' => ['Outlook', 'bi-microsoft', 'Send email from Outlook or Hotmail', ['integration' => ['category' => 'email', 'provider' => 'outlook', 'bg' => '#E3F0FC', 'fg' => '#0A64C8']]],
        'microsoft365' => ['Microsoft 365', 'bi-building', 'Send email from your work Microsoft 365 mailbox', ['integration' => ['category' => 'email', 'provider' => 'microsoft365', 'bg' => '#FFF1E5', 'fg' => '#D2530A']]],
        'zoho_mail' => ['Zoho Mail', 'bi-envelope-at', 'Send email from your Zoho mailbox', ['integration' => ['category' => 'email', 'provider' => 'zoho', 'bg' => '#E8F6EE', 'fg' => '#1B8A4B']]],
        'smtp' => ['Custom SMTP', 'bi-hdd-network', 'Connect any mail server with SMTP details', ['integration' => ['category' => 'email', 'provider' => 'custom', 'bg' => '#EEF0F8', 'fg' => '#4338CA']]],
        'email_campaigns' => ['Email Campaigns', 'bi-megaphone', 'Bulk email campaigns and templates'],
        'sms' => ['SMS', 'bi-chat-square-text', 'Send SMS to leads and customers'],
        'calls' => ['Call Logging', 'bi-telephone', 'Log and record calls on the lead'],
        'video_meetings' => ['Video Meetings', 'bi-camera-video', 'Schedule and join video meetings'],
        'slack' => ['Slack', 'bi-slack', 'Get new-lead and reminder alerts in a channel', ['status' => 'coming_soon', 'integration' => ['category' => 'messaging', 'provider' => null, 'bg' => '#F4E8F7', 'fg' => '#8A2BA8']]],
        'facebook' => ['Facebook', 'bi-facebook', 'Facebook Lead Ads and Messenger', ['status' => 'coming_soon', 'integration' => ['category' => 'social', 'provider' => null, 'bg' => '#E7F0FF', 'fg' => '#1877F2']]],
        'instagram' => ['Instagram', 'bi-instagram', 'Instagram DMs and lead capture', ['status' => 'coming_soon', 'integration' => ['category' => 'social', 'provider' => null, 'bg' => '#FDE8F1', 'fg' => '#C13584']]],
        'linkedin' => ['LinkedIn', 'bi-linkedin', 'LinkedIn lead forms and outreach', ['status' => 'coming_soon', 'integration' => ['category' => 'social', 'provider' => null, 'bg' => '#E5F1F8', 'fg' => '#0A66C2']]],
        'twitter_x' => ['X (Twitter)', 'bi-twitter-x', 'X mentions and DMs', ['status' => 'coming_soon', 'integration' => ['category' => 'social', 'provider' => null, 'bg' => '#EEF0F4', 'fg' => '#111111']]],
        'youtube' => ['YouTube', 'bi-youtube', 'YouTube channel leads', ['status' => 'coming_soon', 'integration' => ['category' => 'social', 'provider' => null, 'bg' => '#FDEAEA', 'fg' => '#FF0000']]],
        'telegram' => ['Telegram', 'bi-telegram', 'Telegram chat inbox', ['status' => 'coming_soon', 'integration' => ['category' => 'social', 'provider' => null, 'bg' => '#E5F4FC', 'fg' => '#229ED9']]],
        'meta_leads' => ['Meta Lead Ads', 'bi-facebook', 'Auto-import Facebook and Instagram lead forms'],
        'web_forms' => ['Web Forms', 'bi-input-cursor-text', 'Embed forms that create leads'],
        'workflows' => ['Workflow Automation', 'bi-diagram-3', 'Automate assignment, follow-ups and alerts'],
        'reports' => ['Reports & Analytics', 'bi-graph-up-arrow', 'Sales and team performance reports'],
        'dashboards' => ['Custom Dashboards', 'bi-speedometer2', 'Build your own dashboards'],
        'quotes_invoices' => ['Quotes & Invoices', 'bi-receipt', 'Create quotes and invoices as PDF'],
        'products' => ['Product Catalog', 'bi-box-seam', 'Products and price lists'],
        'knowledge_base' => ['Knowledge Base', 'bi-book', 'Articles used by the team and the AI'],
        'ai_chatbot' => ['AI Chatbot', 'bi-robot', 'Reply to customers automatically'],
        'ai_lead_scoring' => ['AI Lead Scoring', 'bi-stars', 'Rank leads by how likely they are to buy'],
        'documents' => ['Documents', 'bi-folder2-open', 'Files attached to leads and deals'],
        'support_tickets' => ['Support Tickets', 'bi-headset', 'Customer support helpdesk'],
        'import_export' => ['Import & Export', 'bi-cloud-arrow-up', 'Bulk import and export of data'],
        'api_webhooks' => ['API & Webhooks', 'bi-plug', 'Push lead events to any URL or automation tool', ['status' => 'coming_soon', 'integration' => ['category' => 'developer', 'provider' => null, 'bg' => '#EAF6F4', 'fg' => '#0F766E']]],
        'team_roles' => ['Teams & Roles', 'bi-shield-lock', 'Permissions per user and team'],
    ];

    /** Flat list of every icon in the picker. */
    public static function icons(): array
    {
        return array_keys(array_merge(...array_values(self::ICON_GROUPS)));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_integration' => 'boolean'];
    }

    /**
     * Names of the plans that include this module.
     * Done in PHP on purpose: whereJsonContains is not supported the same way on every database.
     */
    public function plansUsing()
    {
        return Plan::orderBy('sort_order')->get(['id', 'name', 'features'])
            ->filter(fn ($p) => in_array($this->key, $p->features ?? [], true))
            ->pluck('name')->values();
    }

    public function isInUse(): bool
    {
        return $this->plansUsing()->isNotEmpty();
    }
}