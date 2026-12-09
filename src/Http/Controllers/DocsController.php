<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\DocsLibrary;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Support\KitVersion;

/**
 * Pengaturan > Sistem > Dokumentasi: panduan dan riwayat perubahan yang ikut dalam paket. Tiap topik punya haknya sendiri:
 * panduan pengguna 'docs_ability' (atau 'ability'), riwayat perubahan 'changelog_ability' (atau mengikuti panduan), dan
 * cara pakai, penerapan, serta pengaturan .env masing-masing 'docs_usage_ability', 'docs_setup_ability', dan
 * 'docs_env_ability', yang hanya bisa diberikan superadmin. Tiap hak hanya membuka topiknya sendiri.
 */
class DocsController extends Controller
{
    public function __construct(private DocsLibrary $library) {}

    public function index(Request $request, Access $access): JsonResponse
    {
        return response()->json(['version' => KitVersion::current(), 'topics' => $this->library->topics($this->readers($request, $access))]);
    }

    public function show(Request $request, Access $access, string $topic): JsonResponse
    {
        $superadmin = app(SuperadminVisibility::class)->isSuperadmin($request->user());

        return response()->json($this->library->find($topic, $this->readers($request, $access), $superadmin) ?? abort(404));
    }

    /**
     * Topik yang boleh dibaca orang ini; 403 bila tidak satu pun.
     *
     * @return list<string>
     */
    private function readers(Request $request, Access $access): array
    {
        $readable = $access->readableDocs($request->user());

        abort_if($readable === [], 403);

        return $readable;
    }
}
