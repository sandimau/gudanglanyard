<?php

namespace App\Http\Controllers\Cron;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class AbsensiJamPulangController extends Controller
{
    public function __invoke(Request $request)
    {
        $expected = (string) config('app.cron_token');
        $token = $request->query('token');
        abort_unless($expected !== '' && is_string($token) && hash_equals($expected, $token), 403, 'Token cron tidak valid.');

        $apiUrls = config('services.absensi.api_urls', []);
        if ($apiUrls === []) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada URL API absensi yang dikonfigurasi (ABSENSI_API_URLS)',
                'updated' => 0,
            ], 500);
        }

        $attendances = [];
        $errors = [];

        foreach ($apiUrls as $url) {
            try {
                $response = Http::timeout(30)->get($url);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                $errors[] = "{$url}: {$e->getMessage()}";
                continue;
            }

            if (! $response->successful()) {
                $errors[] = "{$url}: HTTP {$response->status()}";
                continue;
            }

            $rows = $response->json('attendances');
            if (! is_array($rows)) {
                $errors[] = "{$url}: response bukan JSON absensi (key 'attendances' tidak ada)";
                continue;
            }

            $attendances = array_merge($attendances, $rows);
        }

        if (count($errors) === count($apiUrls)) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data dari semua API absensi',
                'errors' => $errors,
                'updated' => 0,
            ], 502);
        }

        // Ambil checkout terakhir per email dan tanggal, termasuk ketika ada beberapa sumber.
        $jamPulangPerMember = [];
        foreach ($attendances as $row) {
            $email = $row['user']['email'] ?? null;
            $tanggal = $row['attendance_date'] ?? null;
            $type = strtolower((string) ($row['type'] ?? ''));
            $jamPulang = $row['clock_out'] ?? $row['jam_pulang'] ?? null;
            if ($jamPulang === null && in_array($type, Absensi::TIPE_PULANG_API, true)) {
                $jamPulang = $row['attendance_time'] ?? null;
            }

            if (! $email || ! $tanggal || ! is_string($jamPulang)
                || ! preg_match('/^(?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $jamPulang)) {
                continue;
            }

            try {
                $tanggal = Carbon::parse($tanggal)->toDateString();
            } catch (\Carbon\Exceptions\InvalidFormatException) {
                continue;
            }

            $jamPulang = Carbon::parse($jamPulang)->toTimeString();
            $latest = $jamPulangPerMember[$email][$tanggal] ?? '';
            $jamPulangPerMember[$email][$tanggal] = max($latest, $jamPulang);
        }

        $updated = 0;
        $emailTanpaMember = [];
        $absensiTidakDitemukan = [];

        foreach ($jamPulangPerMember as $email => $jamPerTanggal) {
            $member = Member::whereHas('user', function ($query) use ($email) {
                $query->where('email', $email);
            })->first();

            if (! $member) {
                $emailTanpaMember[] = $email;
                continue;
            }

            foreach ($jamPerTanggal as $tanggal => $jamPulang) {
                $absensi = Absensi::where('member_id', $member->id)->whereDate('tanggal', $tanggal)->first();

                if (! $absensi) {
                    $absensiTidakDitemukan[] = $email.' ('.$tanggal.')';
                    continue;
                }

                $updated += Absensi::whereKey($absensi->id)
                    ->where(function ($query) use ($jamPulang) {
                        $query->whereNull('jam_pulang')->orWhere('jam_pulang', '<', $jamPulang);
                    })
                    ->update(['jam_pulang' => $jamPulang]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => "{$updated} jam pulang berhasil diperbarui",
            'updated' => $updated,
            'sources' => count($apiUrls),
            'dilewati' => [
                'email_tidak_terhubung_member' => $emailTanpaMember,
                'absensi_tidak_ditemukan' => $absensiTidakDitemukan,
            ],
            'errors' => $errors,
        ]);
    }
}
