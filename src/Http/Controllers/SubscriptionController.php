<?php

namespace Lir\Kit\Http\Controllers;

use Lir\Kit\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\SubscriptionRenewal;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;

/**
 * The Langganan page of the current company (its owners and admins ask for an extension) and, for the superadmin,
 * the requests waiting for a decision. These routes stay open while a company is read-only.
 */
class SubscriptionController extends Controller
{
    public function __construct(private Tenancy $tenancy, private Subscription $subscription, private LoginHooks $hooks, private UserDirectory $users) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->page($this->company($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $data = $request->validate([
            'months' => ['required', 'integer', 'min:1', 'max:'.Subscription::MAX_MONTHS],
            'note' => ['nullable', 'string', 'max:255'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $this->subscription->request($company, $request->user()->getAuthIdentifier(), (int) $data['months'], $data['note'] ?? null, $request->file('proof'));
        app(Notifier::class)->send(
            app(Notifier::class)->superadmins(),
            'Pengajuan perpanjangan baru',
            ':company mengajukan perpanjangan :months bulan.',
            '/settings/companies',
            ['company' => $company->name, 'months' => (int) $data['months']],
            'subscription',
        );
        $this->hooks->audit('ajukan_perpanjangan', $request->user(), null, ['perusahaan' => $company->name, 'bulan' => (int) $data['months']]);

        return response()->json($this->page($company), 201);
    }

    /**
     * Earlier requests of the company in use.
     */
    public function history(Request $request): JsonResponse
    {
        return response()->json($this->historyOf($request, $this->company($request)));
    }

    /**
     * The same for one company, on its page: for the superadmin.
     */
    public function historyOfCompany(Request $request, string $tenant): JsonResponse
    {
        abort_unless($this->tenancy->isSuperadmin($request->user()), 403);

        return response()->json($this->historyOf($request, Tenant::query()->where('ulid', $tenant)->firstOrFail()));
    }

    /**
     * @return array<string, mixed>
     */
    private function historyOf(Request $request, Tenant $company): array
    {
        $filter = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,approved,rejected'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->subscription->historyPage($company, $filter['search'] ?? null, $filter['status'] ?? null);
    }

    public function pending(Request $request): JsonResponse
    {
        abort_unless($this->tenancy->isSuperadmin($request->user()), 403);

        return response()->json(['data' => $this->waiting()]);
    }

    public function decide(Request $request, string $renewal): JsonResponse
    {
        abort_unless($this->tenancy->isSuperadmin($request->user()), 403);
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $model = SubscriptionRenewal::query()->where('ulid', $renewal)->firstOrFail();

        $this->subscription->decide($model, $request->user()->getAuthIdentifier(), (bool) $data['approve'], $data['note'] ?? null);
        $this->noticeRequester($model->refresh(), (bool) $data['approve']);
        $this->tenancy->actingAs((int) $model->tenant_id, fn () => $this->hooks->audit((bool) $data['approve'] ? 'setujui_perpanjangan' : 'tolak_perpanjangan', $request->user(), null, ['perusahaan' => $model->tenant->name, 'bulan' => $model->months]));

        return response()->json(['data' => $this->waiting()]);
    }

    private function noticeRequester(SubscriptionRenewal $renewal, bool $approved): void
    {
        if ($renewal->getAttribute('requested_by') === null) {
            return;
        }

        $company = $renewal->tenant->refresh();

        app(Notifier::class)->send(
            $renewal->getAttribute('requested_by'),
            $approved ? 'Perpanjangan disetujui' : 'Perpanjangan ditolak',
            match (true) {
                $approved => 'Langganan :company berlaku sampai :end_date.',
                filled($renewal->getAttribute('decision_note')) => 'Pengajuan perpanjangan :company ditolak: :reason',
                default => 'Pengajuan perpanjangan :company ditolak.',
            },
            "/{$company->slug}/settings/subscription",
            ['company' => $company->name, 'end_date' => (string) $company->subscription_expires_at?->toDateString(), 'reason' => (string) $renewal->getAttribute('decision_note')],
            $approved ? 'approved' : 'rejected',
        );
    }

    /**
     * The proof of payment of one request, for the superadmin and whoever runs that company.
     */
    public function proof(Request $request, string $renewal): StreamedResponse
    {
        $model = SubscriptionRenewal::query()->with('tenant')->where('ulid', $renewal)->firstOrFail();
        $user = $request->user();
        $runs = $this->tenancy->isSuperadmin($user) || $this->tenancy->managesAll($user)
            || in_array($this->tenancy->levelOf($user->getAuthIdentifier(), $model->tenant), [Tenant::OWNER, Tenant::ADMIN], true);
        $disk = $this->subscription->proofDisk();

        abort_unless($runs && $model->proof_path !== null && $disk->exists($model->proof_path), 404);

        return $disk->response($model->proof_path, $model->proof_name === null ? null : str_replace(['/', '\\', '%'], '-', $model->proof_name), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function company(Request $request): Tenant
    {
        $company = $this->tenancy->current($request->user()) ?? abort(404);
        $level = $this->tenancy->levelOf($request->user()->getAuthIdentifier(), $company);

        abort_unless($this->tenancy->managesAll($request->user()) || $this->tenancy->isSuperadmin($request->user()) || in_array($level, [Tenant::OWNER, Tenant::ADMIN], true), 403);

        return $company;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function waiting(): array
    {
        return SubscriptionRenewal::query()->with('tenant')->where('status', SubscriptionRenewal::PENDING)->oldest('id')->get()
            ->map(fn (SubscriptionRenewal $r) => [
                'company' => $r->tenant->name,
                'expires_at' => $r->tenant->subscription_expires_at?->toDateString(),
                'extends_to' => $this->subscription->extendedUntil($r->tenant, $r->months)->toDateString(),
                'requester' => $r->requested_by === null ? null : $this->users->find($r->requested_by)?->getAttribute('name'),
            ] + $this->subscription->present($r))->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function page(Tenant $company): array
    {
        $company = $company->refresh();

        return [
            'company' => $company->name,
            'package' => $company->package === null ? null : ($this->subscription->packages()[$company->package]['name'] ?? $company->package),
            'expires_at' => $company->subscription_expires_at?->toDateString(),
            'max_users' => $company->max_users,
            'status' => $this->subscription->status($company),
            'days_left' => $this->subscription->daysLeft($company),
            'grace_days' => $this->subscription->graceDays(),
            'terms' => Subscription::TERMS,
            'max_months' => Subscription::MAX_MONTHS,
            'renewals' => $this->subscription->history($company),
        ];
    }
}
