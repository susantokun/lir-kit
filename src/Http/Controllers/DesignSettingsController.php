<?php

namespace Lir\Kit\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Support\ThemeColor;

/**
 * Pengaturan > Desain: how the application looks. Needs the ability in config 'lir-kit.design_ability' (or 'ability').
 */
class DesignSettingsController extends Controller
{
    public function __construct(private DesignSettings $design, private LoginHooks $hooks) {}

    public function show(): JsonResponse
    {
        Gate::authorize(Access::designAbility());

        return response()->json($this->payload());
    }

    /**
     * Only the settings sent are changed.
     */
    public function update(Request $request): JsonResponse
    {
        Gate::authorize(Access::designAbility());

        $data = $request->validate($this->rules());

        $before = $this->design->effective();
        $this->design->save($data);
        $this->hooks->audit('ubah_desain', $request->user(), $before, $this->design->effective());

        return response()->json($this->payload());
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        $rules = [
            'color' => ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (ThemeColor::normalize($value) === null) {
                    $fail(__('Warna harus salah satu pilihan atau kode seperti #1d4ed8.'));
                }
            }],
        ];

        foreach (DesignSettings::OPTIONS as $key => $values) {
            $rules[$key] = ['sometimes', 'nullable', 'string', Rule::in($values)];
        }

        return $rules;
    }

    /**
     * @return array{design: array<string, ?string>, chosen: array<string, ?string>, installed: array<string, ?string>}
     */
    private function payload(): array
    {
        return [
            'design' => $this->design->effective(),
            'chosen' => $this->design->chosen(),
            'installed' => $this->design->installed(),
        ];
    }
}
