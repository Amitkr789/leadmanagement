<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Contact;
use App\Models\Integration;
use App\Models\IntegrationEmail;
use App\Models\Lead;
use App\Services\Integrations\HtmlSanitizer;
use App\Services\Integrations\MailGateway;
use App\Services\Integrations\MailGatewayException;
use App\Services\Integrations\MailProviders;
use App\Support\Modules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class IntegrationController extends Controller
{
    private const BLOCKED_EXT = ['exe', 'bat', 'cmd', 'com', 'scr', 'js', 'jse', 'vbs', 'vbe', 'msi', 'jar', 'ps1', 'sh', 'dll', 'lnk', 'apk'];

    private function admin(): Admin
    {
        return auth('admin')->user();
    }

    private function find(int $id, Admin $admin): Integration
    {
        return Integration::visibleTo($admin)->with('owner:id,name')->findOrFail($id);
    }

    private function manageable(int $id, Admin $admin): Integration
    {
        $i = $this->find($id, $admin);
        abort_unless($i->canBeManagedBy($admin), 403, 'Only the person who connected this account (or a super admin) can change it.');

        return $i;
    }

    /** Provider list in the shape the hub JS needs. */
    private function providersForClient(): array
    {
        $allowed = Modules::providers($this->admin());

        return collect(MailProviders::all())
            ->map(fn ($p, $key) => ['key' => $key, 'locked' => ! in_array($key, $allowed, true)] + $p)
            ->values()->all();
    }

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }

    /* ==================================================================== hub page ==== */

    public function index()
    {
        $admin   = $this->admin();
        $enabled = Modules::enabled(Modules::INTEGRATIONS, $admin);

        return view('pages.integrations', [
            'enabled'      => $enabled,
            'isSuperAdmin' => $admin->isSuperAdmin(),
            'boot'         => $enabled ? [
                'providers' => $this->providersForClient(),
                'accounts'  => $this->accountList($admin),
                'me'        => ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email ?? null, 'super' => $admin->isSuperAdmin()],
            ] : null,
        ]);
    }

    private function accountList(Admin $admin): array
    {
        return Integration::visibleTo($admin)->with('owner:id,name')
            ->orderByDesc('is_default')->orderBy('id')->get()
            ->map(fn (Integration $i) => $i->toClient($admin))->all();
    }

    public function data(): JsonResponse
    {
        return response()->json(['success' => true, 'accounts' => $this->accountList($this->admin())]);
    }

    /* ================================================================ connect / edit ==== */

    public function store(Request $request): JsonResponse
    {
        $admin = $this->admin();

        $v = Validator::make($request->all(), [
            'provider'     => ['required', Rule::in(MailProviders::keys())],
            'email'        => 'required|email:rfc|max:190',
            'password'     => 'required|string|min:4|max:255',
            'username'     => 'nullable|string|max:190',
            'display_name' => 'nullable|string|max:120',
            'host'         => 'nullable|string|max:190',
            'port'         => 'nullable|integer',
            'encryption'   => ['nullable', Rule::in(['tls', 'ssl'])],
            'is_shared'    => 'boolean',
            'make_default' => 'boolean',
        ]);

        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }

        $d      = $v->validated();

        if (! in_array($d['provider'], Modules::providers($admin), true)) {
            return $this->fail(MailProviders::get($d['provider'])['name'] . ' is not included in your plan. Upgrade your plan to connect it.', 403);
        }

        $preset = MailProviders::get($d['provider']);
        $email  = strtolower(trim($d['email']));

        $exists = Integration::where('tenant_id', $admin->tenant_id)->where('admin_id', $admin->id)->where('email', $email)->exists();
        if ($exists) {
            return $this->fail("{$email} is already connected. Open it from the Connected tab to update its password.");
        }

        $cfg = [
            'provider'   => $d['provider'],
            'host'       => trim($d['host'] ?? '') ?: $preset['host'],
            'port'       => (int) ($d['port'] ?? 0) ?: $preset['port'],
            'encryption' => $d['encryption'] ?? $preset['encryption'],
            'username'   => trim($d['username'] ?? '') ?: $email,
            'password'   => $d['password'],
        ];

        if ($cfg['host'] === '') {
            return $this->fail('Enter your SMTP server (for example smtp.yourdomain.com).');
        }

        try {
            MailGateway::test($cfg);
        } catch (MailGatewayException $e) {
            return $this->fail($e->getMessage());
        }

        $integration = DB::transaction(function () use ($admin, $d, $cfg, $email, $request) {
            $hasAny  = Integration::where('tenant_id', $admin->tenant_id)->where('admin_id', $admin->id)->exists();
            $default = $request->boolean('make_default') || ! $hasAny;

            if ($default) {
                Integration::where('tenant_id', $admin->tenant_id)->where('admin_id', $admin->id)->update(['is_default' => false]);
            }

            return Integration::create([
                'tenant_id'      => $admin->tenant_id,
                'admin_id'       => $admin->id,
                'kind'           => 'email',
                'provider'       => $d['provider'],
                'email'          => $email,
                'display_name'   => trim($d['display_name'] ?? '') ?: $admin->name,
                'status'         => 'connected',
                'is_default'     => $default,
                'is_shared'      => $request->boolean('is_shared'),
                'credentials'    => ['username' => $cfg['username'], 'password' => $cfg['password']],
                'settings'       => ['host' => $cfg['host'], 'port' => $cfg['port'], 'encryption' => $cfg['encryption'], 'signature' => ''],
                'last_tested_at' => now(),
            ]);
        });

        return response()->json([
            'success'     => true,
            'message'     => "{$email} is connected.",
            'integration' => $integration->load('owner:id,name')->toClient($admin),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $admin = $this->admin();
        $i     = $this->manageable($id, $admin);

        $v = Validator::make($request->all(), [
            'display_name' => 'nullable|string|max:120',
            'signature'    => 'nullable|string|max:2000',
            'is_shared'    => 'sometimes|boolean',
            'password'     => 'nullable|string|min:4|max:255',
            'username'     => 'nullable|string|max:190',
            'host'         => 'nullable|string|max:190',
            'port'         => 'nullable|integer',
            'encryption'   => ['nullable', Rule::in(['tls', 'ssl'])],
        ]);

        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }

        $d        = $v->validated();
        $settings = $i->settings ?? [];
        $creds    = $i->credentials ?? [];
        $retest   = false;

        foreach (['host', 'port', 'encryption'] as $k) {
            if (! empty($d[$k]) && ($settings[$k] ?? null) != $d[$k]) {
                $settings[$k] = $k === 'port' ? (int) $d[$k] : $d[$k];
                $retest = true;
            }
        }
        if (! empty($d['username']) && ($creds['username'] ?? null) !== $d['username']) {
            $creds['username'] = $d['username'];
            $retest = true;
        }
        if (! empty($d['password'])) {
            $creds['password'] = $d['password'];
            $retest = true;
        }
        if (array_key_exists('signature', $d)) {
            $settings['signature'] = trim((string) $d['signature']);
        }

        $attrs = ['settings' => $settings, 'credentials' => $creds];

        if (array_key_exists('display_name', $d)) {
            $attrs['display_name'] = trim((string) $d['display_name']) ?: $admin->name;
        }
        if (array_key_exists('is_shared', $d)) {
            $attrs['is_shared'] = (bool) $d['is_shared'];
        }

        if ($retest) {
            $i->settings    = $settings;
            $i->credentials = $creds;

            try {
                MailGateway::test(MailGateway::configFor($i));
            } catch (MailGatewayException $e) {
                return $this->fail($e->getMessage());
            }

            $attrs += ['status' => 'connected', 'last_error' => null, 'last_tested_at' => now()];
        }

        $i->update($attrs);

        return response()->json(['success' => true, 'message' => $retest ? 'Connection updated and verified.' : 'Settings saved.', 'integration' => $i->fresh('owner:id,name')->toClient($admin)]);
    }

    public function test(int $id): JsonResponse
    {
        $admin = $this->admin();
        $i     = $this->manageable($id, $admin);

        try {
            MailGateway::test(MailGateway::configFor($i));
            $i->update(['status' => 'connected', 'last_error' => null, 'last_tested_at' => now()]);
        } catch (MailGatewayException $e) {
            $i->update(['status' => 'error', 'last_error' => $e->getMessage(), 'last_tested_at' => now()]);

            return response()->json(['success' => false, 'message' => $e->getMessage(), 'integration' => $i->fresh('owner:id,name')->toClient($admin)], 422);
        }

        return response()->json(['success' => true, 'message' => 'Connection is working.', 'integration' => $i->fresh('owner:id,name')->toClient($admin)]);
    }

    public function testSend(int $id): JsonResponse
    {
        $admin = $this->admin();
        $i     = $this->manageable($id, $admin);
        $to    = $i->email;   // always to the mailbox itself — a test can never reach anybody else

        try {
            MailGateway::send($i, [
                'to'      => [$to],
                'subject' => 'LeadFlow test email',
                'html'    => '<p>This is a test email from <b>LeadFlow</b>.</p><p>Your mailbox is connected and ready to send.</p>',
            ]);
        } catch (MailGatewayException $e) {
            if ($e->authFailed) {
                $i->update(['status' => 'error', 'last_error' => $e->getMessage()]);
            }

            return $this->fail($e->getMessage());
        }

        $i->update(['status' => 'connected', 'last_error' => null]);

        return response()->json(['success' => true, 'message' => "Test email sent to {$to}."]);
    }

    public function makeDefault(int $id): JsonResponse
    {
        $admin = $this->admin();
        $i     = $this->find($id, $admin);
        abort_unless($i->admin_id === $admin->id, 403, 'You can only set your own account as default.');

        DB::transaction(function () use ($admin, $i) {
            Integration::where('tenant_id', $admin->tenant_id)->where('admin_id', $admin->id)->update(['is_default' => false]);
            $i->update(['is_default' => true]);
        });

        return response()->json(['success' => true, 'message' => 'Default account updated.', 'accounts' => $this->accountList($admin)]);
    }

    public function destroy(int $id): JsonResponse
    {
        $admin = $this->admin();
        $i     = $this->manageable($id, $admin);
        $owner = $i->admin_id;
        $was   = $i->is_default;

        $i->delete();

        if ($was) {   // hand the default to the owner's next account, if any
            Integration::where('tenant_id', $admin->tenant_id)->where('admin_id', $owner)->orderBy('id')->first()?->update(['is_default' => true]);
        }

        return response()->json(['success' => true, 'message' => 'Account disconnected.', 'accounts' => $this->accountList($admin)]);
    }

    public function emails(int $id): JsonResponse
    {
        $admin = $this->admin();
        $i     = $this->manageable($id, $admin);

        $rows = IntegrationEmail::where('integration_id', $i->id)->with('sender:id,name')->latest('id')->limit(25)->get()
            ->map(fn (IntegrationEmail $m) => [
                'id'      => $m->id,
                'to'      => $m->to,
                'subject' => $m->subject ?: '(no subject)',
                'status'  => $m->status,
                'error'   => $m->error,
                'sent_at' => ($m->sent_at ?? $m->created_at)?->toIso8601String(),
                'by'      => $m->sender?->name,
                'lead_id' => $m->lead_id,
                'files'   => count($m->attachments ?? []),
            ]);

        return response()->json(['success' => true, 'emails' => $rows]);
    }

    /* ======================================================================= composer ==== */

    public function mailAccounts(): JsonResponse
    {
        $admin = $this->admin();

        $accounts = Integration::usableBy($admin)->with('owner:id,name')->where('kind', 'email')->whereIn('provider', Modules::providers($admin))
            ->orderByDesc('is_default')->orderBy('id')->get()
            ->sortBy(fn (Integration $i) => [$i->admin_id === $admin->id ? 0 : 1, $i->is_default ? 0 : 1, $i->id])->values();

        return response()->json([
            'success'  => true,
            'accounts' => $accounts->map(function (Integration $i) use ($admin) {
                $c = $i->toClient($admin);

                return [
                    'id' => $c['id'], 'email' => $c['email'], 'display_name' => $c['display_name'], 'provider' => $c['provider'],
                    'status' => $c['status'], 'is_default' => $c['is_default'], 'is_shared' => $c['is_shared'],
                    'mine' => $c['mine'], 'owner_name' => $c['owner_name'], 'signature' => $c['signature'],
                ];
            })->all(),
            'me' => ['name' => $admin->name],
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        $admin = $this->admin();

        // the composer posts arrays as to[]=… ; also accept a comma separated string
        foreach (['to', 'cc', 'bcc'] as $f) {
            if (is_string($request->input($f))) {
                $request->merge([$f => array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $request->input($f)))))]);
            }
        }

        $v = Validator::make($request->all(), [
            'integration_id' => 'required|integer',
            'to'             => 'required|array|min:1|max:50',
            'to.*'           => 'required|email:rfc|max:190',
            'cc'             => 'nullable|array|max:50',
            'cc.*'           => 'email:rfc|max:190',
            'bcc'            => 'nullable|array|max:50',
            'bcc.*'          => 'email:rfc|max:190',
            'subject'        => 'nullable|string|max:300',
            'body'           => 'nullable|string|max:300000',
            'attachments'    => 'nullable|array|max:5',
            'attachments.*'  => 'file|max:10240',
            'lead_id'        => 'nullable|integer',
            'contact_id'     => 'nullable|integer',
            'company_id'     => 'nullable|integer',
            'deal_id'        => 'nullable|integer',
        ], [
            'to.required'         => 'Add at least one recipient.',
            'to.*.email'          => 'One of the recipient addresses is not valid.',
            'cc.*.email'          => 'One of the Cc addresses is not valid.',
            'bcc.*.email'         => 'One of the Bcc addresses is not valid.',
            'attachments.*.max'   => 'Each attachment can be up to 10 MB.',
            'attachments.max'     => 'You can attach up to 5 files.',
        ]);

        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }

        $integration = Integration::usableBy($admin)->where('kind', 'email')->whereIn('provider', Modules::providers($admin))->find((int) $request->input('integration_id'));
        if (! $integration) {
            return $this->fail('That sending account is not available. Pick another one.', 403);
        }

        $to  = $this->uniqueEmails($request->input('to', []));
        $cc  = array_values(array_diff($this->uniqueEmails($request->input('cc', [])), $to));
        $bcc = array_values(array_diff($this->uniqueEmails($request->input('bcc', [])), $to, $cc));

        if (count($to) + count($cc) + count($bcc) > 50) {
            return $this->fail('You can send to at most 50 people at once.');
        }

        $subject = trim(preg_replace('/[\r\n]+/', ' ', (string) $request->input('subject', '')));
        $html    = HtmlSanitizer::clean((string) $request->input('body', ''));
        $files   = [];
        $total   = 0;

        foreach ((array) $request->file('attachments', []) as $f) {
            $name = preg_replace('/[\x00-\x1F\x7F\\\\\/]+/', '_', $f->getClientOriginalName()) ?: 'attachment';
            if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::BLOCKED_EXT, true)) {
                return $this->fail("\"{$name}\" cannot be attached — this file type is blocked by mail providers.");
            }
            $total += $f->getSize();
            $files[] = ['path' => $f->getRealPath(), 'name' => $name, 'mime' => $f->getMimeType(), 'size' => $f->getSize()];
        }

        if ($total > 15 * 1024 * 1024) {
            return $this->fail('Attachments are too large — keep the total under 15 MB.');
        }

        if ($html === '' && ! $files && $subject === '') {
            return $this->fail('Write a message, a subject or attach a file before sending.');
        }

        // CRM context: only keep ids the admin is allowed to see, so a forged id can't attach mail to someone else's record
        $lead    = $request->filled('lead_id') ? Lead::visibleTo($admin)->whereKey((int) $request->input('lead_id'))->value('id') : null;
        $contact = $request->filled('contact_id') ? Contact::visibleTo($admin)->whereKey((int) $request->input('contact_id'))->value('id') : null;
        $company = $request->filled('company_id') && class_exists(\App\Models\Company::class)
            ? \App\Models\Company::whereKey((int) $request->input('company_id'))->value('id') : null;
        $deal    = $request->filled('deal_id') && class_exists(\App\Models\Deal::class)
            ? \App\Models\Deal::whereKey((int) $request->input('deal_id'))->value('id') : null;

        $log = [
            'tenant_id' => $admin->tenant_id, 'integration_id' => $integration->id, 'admin_id' => $admin->id,
            'lead_id' => $lead, 'contact_id' => $contact, 'company_id' => $company, 'deal_id' => $deal,
            'from_email' => $integration->email, 'to' => $to, 'cc' => $cc ?: null, 'bcc' => $bcc ?: null,
            'subject' => $subject, 'body_html' => $html,
            'attachments' => $files ? array_map(fn ($f) => ['name' => $f['name'], 'size' => $f['size']], $files) : null,
        ];

        try {
            MailGateway::send($integration, [
                'to' => $to, 'cc' => $cc, 'bcc' => $bcc, 'subject' => $subject, 'html' => $html !== '' ? $html : '<p></p>',
                'attachments' => array_map(fn ($f) => ['path' => $f['path'], 'name' => $f['name'], 'mime' => $f['mime']], $files),
            ]);
        } catch (MailGatewayException $e) {
            IntegrationEmail::create($log + ['status' => 'failed', 'error' => $e->getMessage()]);

            if ($e->authFailed) {
                $integration->update(['status' => 'error', 'last_error' => $e->getMessage()]);
            }

            return $this->fail($e->getMessage());
        }

        $mail = IntegrationEmail::create($log + ['status' => 'sent', 'sent_at' => now()]);
        $integration->increment('sent_count');
        $integration->update(['last_used_at' => now(), 'status' => 'connected', 'last_error' => null]);

        return response()->json([
            'success'  => true,
            'message'  => 'Email sent to ' . $to[0] . (count($to) + count($cc) + count($bcc) > 1 ? ' and ' . (count($to) + count($cc) + count($bcc) - 1) . ' more' : '') . '.',
            'email_id' => $mail->id,
        ]);
    }

    /** @param  array<int,mixed> $list */
    private function uniqueEmails(array $list): array
    {
        $seen = [];
        foreach ($list as $e) {
            $e = strtolower(trim((string) $e));
            if ($e !== '') {
                $seen[$e] = true;
            }
        }

        return array_keys($seen);
    }
}