<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Lir\Kit\Services\UserPreferences;

/**
 * Tema, sidebar, animasi, dan susunan kartu milik seseorang, agar ikut ke perangkat lain. Tanpa ability: hanya menulis baris
 * milik orang yang masuk.
 */
class PreferenceController
{
    public function update(Request $request, UserPreferences $preferences): Response
    {
        $data = $request->validate([
            'appearance' => ['sometimes', 'required', Rule::in(UserPreferences::APPEARANCES)],
            'sidebar_open' => ['sometimes', 'required', 'boolean'],
            'reduce_motion' => ['sometimes', 'required', 'boolean'],
            'layout' => ['sometimes', 'required', 'array:key,items'],
            'layout.key' => ['required_with:layout', 'string', 'regex:/^[a-z0-9][a-z0-9._-]{0,59}$/'],
            'layout.items' => ['present_with:layout', 'nullable', 'array', 'max:100'],
            'layout.items.*' => ['array:id,size,hidden'],
            'layout.items.*.id' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/', 'distinct'],
            'layout.items.*.size' => ['sometimes', 'nullable', Rule::in(UserPreferences::LAYOUT_SIZES)],
            'layout.items.*.hidden' => ['sometimes', 'boolean'],
        ]);
        $user = Auth::guard(config('lir-kit.guard'))->user();

        if (isset($data['layout'])) {
            $items = $data['layout']['items'] === null ? null : array_map(fn (array $item): array => array_filter([
                'id' => $item['id'],
                'size' => $item['size'] ?? null,
                'hidden' => isset($item['hidden']) ? (bool) $item['hidden'] : null,
            ], fn (mixed $value): bool => $value !== null), array_values($data['layout']['items']));

            $preferences->saveLayout($user, $data['layout']['key'], $items);
            unset($data['layout']);
        }

        foreach (['sidebar_open', 'reduce_motion'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = (bool) $data[$flag];
            }
        }

        $preferences->save($user, $data);

        return response()->noContent();
    }
}
