<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Integrations\Payments;
use Lir\Kit\Services\Tenancy;

/**
 * Alamat yang dipanggil payment gateway untuk mengabarkan status pembayaran. Tanpa login dan tanpa CSRF (gateway tidak
 * punya sesi): kepercayaannya dari tanda tangan atau token di Payments::receive(). Jawabannya tidak membeberkan sebabnya.
 * Kabar untuk perusahaan lain datang di alamat bersufiks slug perusahaannya, dan diperiksa dengan kunci perusahaan itu.
 */
class PaymentNotificationController extends Controller
{
    public function __invoke(Request $request, Payments $payments, string $provider, ?string $company = null): JsonResponse
    {
        // Alamat bersufiks perusahaan hanya ada selama pengaturan dipisah per perusahaan.
        abort_if($company !== null && ! Tenancy::isolates(), 404);

        if (! Tenancy::isolates()) {
            abort_unless($payments->receive($provider, $request), 403);

            return response()->json(['ok' => true]);
        }

        // Tanpa slug selalu perusahaan utama, apa pun sesi yang terbawa.
        $tenant = $company === null ? app(Tenancy::class)->main() : (Tenant::query()->where('slug', $company)->first() ?? abort(404));
        abort_unless(app(Tenancy::class)->actingAs((int) $tenant->getKey(), fn () => $payments->receive($provider, $request)), 403);

        return response()->json(['ok' => true]);
    }
}
