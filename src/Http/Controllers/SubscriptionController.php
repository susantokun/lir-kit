<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Contracts\LoginHooks;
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
    public function __construct(private Tenancy $tenancy, private Subscription $subscription, private LoginHooks $hooks) {}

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
        ]);

        $this->subscription->request($company, $request->user()->getAuthIdentifier(), (int) $data['months'], $data['note'] ?? null);
        $this->hooks->audit('ajukan_perpanjangan', $request->user(), null, ['perusahaan' => $company->name, 'bulan' => (int) $data['months']]);

        return response()->json($this->page($company), 201);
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
        $this->tenancy->actingAs((int) $model->tenant_id, fn () => $this->hooks->audit((bool) $data['approve'] ? 'setujui_perpanjangan' : 'tolak_perpanjangan', $request->user(), null, ['perusahaan' => $model->tenant->name, 'bulan' => $model->months]));

        return response()->json(['data' => $this->waiting()]);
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
            ->map(fn (SubscriptionRenewal $r) => ['company' => $r->tenant->name] + $this->row($r))->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(SubscriptionRenewal $renewal): array
    {
        return [
            'id' => $renewal->ulid,
            'months' => $renewal->months,
            'status' => $renewal->status,
            'note' => $renewal->note,
            'decision_note' => $renewal->decision_note,
            'requested_at' => $renewal->created_at->toDateString(),
            'decided_at' => $renewal->decided_at?->toDateString(),
        ];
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
            'renewals' => SubscriptionRenewal::query()->where('tenant_id', $company->getKey())->latest('id')->limit(10)->get()
                ->map(fn (SubscriptionRenewal $r) => $this->row($r))->all(),
        ];
    }
}
