<?php

namespace Lir\Kit\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Models\Webhook;
use Lir\Kit\Models\WebhookDelivery;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Services\Webhooks;

/**
 * Pengaturan > Integrasi > API & Webhook: webhook milik perusahaan aktif. Butuh hak 'lir-kit.webhooks_ability' (lewat peran).
 */
class WebhooksController extends Controller
{
    private const MAX_PER_COMPANY = 20;

    public function __construct(private Webhooks $webhooks, private LoginHooks $hooks) {}

    public function index(): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());

        $rows = Webhook::query()->where('tenant_id', ApiTokens::scope())->latest('id')->get();

        return response()->json([
            'data' => $rows->map(fn (Webhook $webhook) => $this->present($webhook))->all(),
            'events' => collect($this->webhooks->events())->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());
        $data = $this->validated($request);

        if (Webhook::query()->where('tenant_id', ApiTokens::scope())->count() >= self::MAX_PER_COMPANY) {
            throw ValidationException::withMessages(['url' => __('Webhook paling banyak :max.', ['max' => self::MAX_PER_COMPANY])]);
        }

        $webhook = Webhook::query()->create($data + [
            'tenant_id' => ApiTokens::scope(),
            'secret' => Webhooks::secret(),
            'created_by' => (string) $request->user()->getAuthIdentifier(),
        ]);

        $this->hooks->audit('tambah_webhook', $request->user(), null, ['url' => $webhook->url, 'kejadian' => $webhook->events]);

        return response()->json(['data' => $this->present($webhook), 'secret' => $webhook->secret], 201);
    }

    /**
     * Secret penanda tangan, untuk yang perlu memasukkannya lagi di sisi lain. Setiap kali dilihat dicatat di log audit.
     */
    public function show(Request $request, string $webhook): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());
        $model = $this->find($webhook);
        $this->hooks->audit('lihat_rahasia_webhook', $request->user(), null, ['url' => $model->url]);

        return response()->json(['data' => $this->present($model), 'secret' => $model->secret])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, string $webhook): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());
        $model = $this->find($webhook);
        $before = ['url' => $model->url, 'kejadian' => $model->events, 'aktif' => $model->is_active];

        $model->update($this->validated($request));
        $this->hooks->audit('ubah_webhook', $request->user(), $before, ['url' => $model->url, 'kejadian' => $model->events, 'aktif' => $model->is_active]);

        return response()->json(['data' => $this->present($model)]);
    }

    public function regenerate(Request $request, string $webhook): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());
        $model = $this->find($webhook);
        $model->update(['secret' => Webhooks::secret()]);
        $this->hooks->audit('buat_ulang_rahasia_webhook', $request->user(), null, ['url' => $model->url]);

        return response()->json(['data' => $this->present($model), 'secret' => $model->secret]);
    }

    public function destroy(Request $request, string $webhook): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());
        $model = $this->find($webhook);
        $model->deliveries()->delete();
        $model->delete();
        $this->hooks->audit('hapus_webhook', $request->user(), ['url' => $model->url], null);

        return response()->json(['ok' => true]);
    }

    /**
     * Mengirim event uji seketika dan melaporkan balasannya.
     */
    public function test(string $webhook): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());
        $model = $this->find($webhook);
        $delivery = $this->webhooks->record($model, Webhooks::TEST_EVENT, ['message' => __('Ini percobaan.')]);

        if (! $this->webhooks->send($delivery)) {
            $delivery->update(['status' => WebhookDelivery::FAILED]);
        }

        return response()->json([
            'ok' => $delivery->status === WebhookDelivery::DELIVERED,
            'pesan' => $delivery->error ?? __('Terkirim, dijawab dengan status :status.', ['status' => $delivery->response_code]),
        ]);
    }

    public function deliveries(string $webhook): JsonResponse
    {
        Gate::authorize(Access::webhooksAbility());
        $rows = $this->find($webhook)->deliveries()->latest('id')->limit(20)->get();

        return response()->json(['data' => $rows->map(fn (WebhookDelivery $delivery) => [
            'id' => $delivery->getAttribute('ulid'),
            'event' => $delivery->event,
            'status' => $delivery->status,
            'attempts' => $delivery->attempts,
            'response_code' => $delivery->response_code,
            'error' => $delivery->error,
            'created_at' => $delivery->getAttribute('created_at')?->toIso8601String(),
        ])->all()]);
    }

    private function find(string $ulid): Webhook
    {
        return Webhook::query()->where('tenant_id', ApiTokens::scope())->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @return array{url: string, events: list<string>, is_active: bool}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail) {
                if (($refusal = $this->webhooks->refusal((string) $value)) !== null) {
                    $fail($refusal);
                }
            }],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(array_keys($this->webhooks->events()))],
            'is_active' => ['boolean'],
        ], [], ['url' => __('alamat'), 'events' => __('kejadian')]);

        return ['url' => $data['url'], 'events' => array_values($data['events']), 'is_active' => (bool) ($data['is_active'] ?? true)];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Webhook $webhook): array
    {
        return [
            'id' => $webhook->getAttribute('ulid'),
            'url' => $webhook->url,
            'events' => $webhook->events,
            'is_active' => $webhook->is_active,
            'last' => $webhook->deliveries()->latest('id')->first()?->only(['status', 'response_code']),
        ];
    }
}
