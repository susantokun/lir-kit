<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Lir\Kit\Features;
use Lir\Kit\Models\JobRun;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\AuditTrail;
use Lir\Kit\Services\JobRecorder;
use Lir\Kit\Services\QueueMonitor;
use Lir\Kit\Services\TaskControl;

/**
 * Pengaturan > Sistem > Antrean & Jadwal: worker, antrean, riwayat job, job gagal, dan tugas terjadwal. Butuh ability
 * yang sama dengan Kesiapan Sistem (config 'lir-kit.health_ability', atau 'ability'). Mengulang dan menghapus job
 * gagal, serta menjalankan dan menonaktifkan tugas terjadwal, dicatat di log audit.
 */
class QueueMonitorController extends Controller
{
    public function __construct(private QueueMonitor $monitor, private TaskControl $control) {}

    public function overview(): JsonResponse
    {
        Gate::authorize(Access::queueAbility());

        return response()->json($this->monitor->overview());
    }

    public function runs(Request $request): JsonResponse
    {
        Gate::authorize(Access::queueAbility());
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['job', 'task'])],
            'status' => ['nullable', Rule::in([JobRun::RUNNING, JobRun::DONE, JobRun::FAILED, JobRun::RELEASED, JobRun::SKIPPED])],
            'search' => ['nullable', 'string', 'max:100'],
            'before' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $this->monitor->runs([
            ...$filters,
            'before' => isset($filters['before']) ? (int) $filters['before'] : null,
        ])]);
    }

    public function failed(): JsonResponse
    {
        Gate::authorize(Access::queueAbility());

        return response()->json($this->monitor->failed());
    }

    public function tasks(): JsonResponse
    {
        Gate::authorize(Access::queueAbility());

        return response()->json(['data' => $this->monitor->tasks()]);
    }

    public function runTask(Request $request, string $key): JsonResponse
    {
        Gate::authorize(Access::queueAbility());
        $task = $this->task($key);
        abort_unless($this->control->canRun($task), 422, __('Tugas ini tidak bisa dijalankan dari sini.'));

        $this->audit($request, 'jalankan_jadwal', $key, JobRecorder::taskName($task));
        ['status' => $status, 'code' => $code] = $this->control->run($key);

        [$http, $message] = match ($status) {
            'done' => [200, __('Tugas selesai dijalankan.')],
            'running' => [202, __('Tugas masih berjalan di latar belakang. Hasilnya tampil di sini setelah selesai.')],
            'overlapping' => [409, __('Tugas ini sedang berjalan. Tunggu sampai selesai.')],
            'failed' => [422, __('Tugas dijalankan tetapi gagal. Lihat galatnya di daftar jadwal atau log aplikasi.')],
            default => [500, __('Tugas tidak bisa dijalankan dari server web (kode: :code). Pastikan PHP CLI tersedia dan proc_open tidak dimatikan.', ['code' => $code ?? '-'])],
        };

        return response()->json(['status' => $status, 'message' => $message], $http);
    }

    public function pauseTask(Request $request, string $key): JsonResponse
    {
        Gate::authorize(Access::queueAbility());
        $task = $this->task($key);
        abort_unless($this->control->canPause($task), 422, __('Tugas ini tidak bisa dinonaktifkan.'));

        $this->control->pause($task, $request->user()?->name);
        $this->audit($request, 'nonaktifkan_jadwal', $key, JobRecorder::taskName($task));

        return response()->json(['message' => __('Jadwal dinonaktifkan.')]);
    }

    public function resumeTask(Request $request, string $key): JsonResponse
    {
        Gate::authorize(Access::queueAbility());
        $task = $this->task($key);

        $this->control->resume($key);
        $this->audit($request, 'aktifkan_jadwal', $key, JobRecorder::taskName($task));

        return response()->json(['message' => __('Jadwal diaktifkan lagi.')]);
    }

    public function retry(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::queueAbility());
        abort_unless($this->monitor->failedExists($id), 404, __('Job gagal tidak ditemukan.'));

        $this->monitor->retry($id);
        $this->audit($request, 'ulang_job_gagal', $id);

        return response()->json(['message' => __('Job dimasukkan lagi ke antrean.')]);
    }

    public function retryAll(Request $request): JsonResponse
    {
        Gate::authorize(Access::queueAbility());

        $this->monitor->retry('all');
        $this->audit($request, 'ulang_job_gagal', 'all');

        return response()->json(['message' => __('Semua job gagal dimasukkan lagi ke antrean.')]);
    }

    public function forget(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::queueAbility());
        abort_unless($this->monitor->forget($id), 404, __('Job gagal tidak ditemukan.'));

        $this->audit($request, 'hapus_job_gagal', $id);

        return response()->json(['message' => __('Job gagal dihapus.')]);
    }

    public function flush(Request $request): JsonResponse
    {
        Gate::authorize(Access::queueAbility());

        $this->monitor->flush();
        $this->audit($request, 'hapus_job_gagal', 'all');

        return response()->json(['message' => __('Semua job gagal dihapus.')]);
    }

    private function task(string $key): ScheduledEvent
    {
        return $this->control->find($key) ?? abort(404, __('Tugas terjadwal tidak ditemukan.'));
    }

    private function audit(Request $request, string $action, string $id, ?string $note = null): void
    {
        if (Features::enabled(Features::AUDIT)) {
            app(AuditTrail::class)->log($action, $request->user(), null, null, 'queue', $id, $note);
        }
    }
}
