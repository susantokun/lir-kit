<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\CommandCatalog;

/**
 * Pengaturan > Sistem > Perintah Artisan: daftar perintah beserta penjelasannya. Khusus superadmin, atau peran yang
 * diberi hak itu oleh superadmin (config 'lir-kit.commands_ability'). Halaman ini tidak menjalankan apa pun.
 */
class CommandsController extends Controller
{
    public function index(Request $request, Access $access, CommandCatalog $catalog): JsonResponse
    {
        abort_unless($access->canViewCommands($request->user()), 403);

        return response()->json(['groups' => $catalog->groups()]);
    }
}
