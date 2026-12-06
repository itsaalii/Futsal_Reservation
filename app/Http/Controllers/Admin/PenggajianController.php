<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\DefaultShift;
use App\Models\JadwalShift;
use App\Models\Lapangan;
use App\Models\Penggajian;
use App\Models\User;
use App\Services\ShiftService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PenggajianController extends Controller
{
    public function index(Request $request)
    {
        $periode = $request->query('periode', now()->format('Y-m'));

        // Ambil data penggajian pada periode terpilih
        $penggajians = Penggajian::with('user.lapangan')
            ->where('periode', $periode)
            ->get();

        // Jika belum ada data untuk periode ini, sediakan opsi kalkulasi otomatis
        $totalPengeluaranGaji = $penggajians->sum('total_gaji');
        $totalPegawaiTergaji = $penggajians->count();
        $totalSudahDibayar = $penggajians->where('status', 'dibayar')->sum('total_gaji');
        $totalMenungguBayar = $penggajians->where('status', 'pending')->sum('total_gaji');
        $defaultPotonganAbsen = User::where('role', 'admin')->where('is_active', true)->value('potongan_absen')
            ?? User::where('role', 'admin')->value('potongan_absen')
            ?? 50000;

        // Available periods
        $availablePeriodes = Penggajian::distinct()->orderByDesc('periode')->pluck('periode');
        if ($availablePeriodes->doesntContain($periode)) {
            $availablePeriodes->prepend($periode);
        }

        return view('pages.admin.penggajian', compact(
            'penggajians',
            'periode',
            'totalPengeluaranGaji',
            'totalPegawaiTergaji',
            'totalSudahDibayar',
            'totalMenungguBayar',
            'defaultPotonganAbsen',
            'availablePeriodes'
        ));
    }

    /**
     * Hitung Ulang & Sinkronisasi Rekapitulasi Gaji dari Data Absensi & Shift
     */
    public function generate(Request $request)
    {
        $periode = $request->input('periode', now()->format('Y-m'));
        $startOfMonth = Carbon::createFromFormat('Y-m', $periode)->startOfMonth()->toDateString();
        $endOfMonth = Carbon::createFromFormat('Y-m', $periode)->endOfMonth()->toDateString();

        // Ambil semua pegawai aktif dengan role 'admin' atau yang punya absensi di periode ini
        $pegawaiList = User::where('role', 'admin')
            ->where(function ($query) use ($startOfMonth, $endOfMonth) {
                $query->where('is_active', true)
                    ->orWhereHas('absensis', function ($absensiQuery) use ($startOfMonth, $endOfMonth) {
                        $absensiQuery->whereBetween('tanggal', [$startOfMonth, $endOfMonth]);
                    });
            })
            ->get();

        $missedDaysByUser = $this->calculateMissedShiftDays($startOfMonth, $endOfMonth);

        foreach ($pegawaiList as $pegawai) {
            // Hitung jumlah kehadiran pegawai di bulan tersebut
            $kehadiran = Absensi::where('id_user', $pegawai->id)
                ->whereBetween('tanggal', [$startOfMonth, $endOfMonth])
                ->count();

            $tidakMasuk = $missedDaysByUser[$pegawai->id] ?? 0;

            $gajiPokok = $pegawai->gaji_pokok ?: 2500000;
            $tunjanganTetap = $pegawai->tunjangan ?: 300000;
            $tarifShift = $pegawai->tarif_per_shift ?: 50000;
            $potonganPerShift = $pegawai->potongan_absen ?? 50000;

            $tunjanganKehadiran = $kehadiran * $tarifShift;
            $totalTunjangan = $tunjanganTetap + $tunjanganKehadiran;
            $potongan = min($gajiPokok, $tidakMasuk * $potonganPerShift);
            $totalGaji = ($gajiPokok - $potongan) + $totalTunjangan;

            $catatan = 'Dihitung otomatis: ' . $kehadiran . ' shift hadir x Rp ' . number_format($tarifShift, 0, ',', '.') . ' + tunjangan tetap.';
            if ($tidakMasuk > 0) {
                $catatan .= ' Potongan tidak masuk shift: ' . $tidakMasuk . 'x Rp ' . number_format($potonganPerShift, 0, ',', '.') . ' (-Rp ' . number_format($potongan, 0, ',', '.') . ' dari gaji pokok).';
            }

            $penggajian = Penggajian::firstOrNew([
                'id_user' => $pegawai->id,
                'periode' => $periode,
            ]);

            // Hanya update jika belum berstatus dibayar (agar histori bayar tidak tertimpa)
            if ($penggajian->status !== 'dibayar') {
                $penggajian->total_kehadiran = $kehadiran;
                $penggajian->total_tidak_masuk = $tidakMasuk;
                $penggajian->gaji_pokok = $gajiPokok;
                $penggajian->tunjangan = $totalTunjangan;
                $penggajian->potongan = $potongan;
                $penggajian->total_gaji = $totalGaji;
                $penggajian->status = 'pending';
                $penggajian->catatan = $catatan;
                $penggajian->save();
            }
        }

        return redirect()->route('admin.penggajian', ['periode' => $periode])
            ->with('success', 'Rekapitulasi penggajian untuk periode ' . Carbon::createFromFormat('Y-m', $periode)->translatedFormat('F Y') . ' berhasil diperbarui.');
    }

    /**
     * Perbarui nominal potongan tidak masuk shift untuk seluruh akun pegawai
     */
    public function updatePotonganSetting(Request $request)
    {
        $validated = $request->validate([
            'potongan_absen' => ['required', 'numeric', 'min:0'],
            'periode' => ['nullable', 'string'],
        ], [
            'potongan_absen.required' => 'Nominal potongan wajib diisi.',
            'potongan_absen.numeric' => 'Nominal potongan harus berupa angka.',
            'potongan_absen.min' => 'Nominal potongan tidak boleh kurang dari 0.',
        ]);

        $nominal = (int) $validated['potongan_absen'];
        User::where('role', 'admin')->update(['potongan_absen' => $nominal]);

        return redirect()->route('admin.penggajian', ['periode' => $validated['periode'] ?? now()->format('Y-m')])
            ->with('success', 'Pengaturan potongan tidak masuk shift diperbarui menjadi Rp ' . number_format($nominal, 0, ',', '.') . ' untuk semua pegawai. Klik "Hitung Ulang Kehadiran & Gaji" untuk menerapkan.');
    }

    /**
     * Tandai Penggajian sebagai Dibayar (Lunas)
     */
    public function bayar(Request $request, $id)
    {
        $penggajian = Penggajian::findOrFail($id);
        $penggajian->status = 'dibayar';
        $penggajian->tanggal_bayar = now()->toDateString();
        $penggajian->save();

        return redirect()->back()->with('success', 'Gaji untuk ' . $penggajian->user->nama . ' berhasil ditandai LUNAS.');
    }

    /**
     * Export Rekapitulasi Gaji ke CSV/Excel
     */
    public function export(Request $request)
    {
        $periode = $request->input('periode', now()->format('Y-m'));
        $data = Penggajian::with('user.lapangan')
            ->where('periode', $periode)
            ->get();

        $filename = 'rekap_gaji_' . $periode . '_' . now()->format('His') . '.csv';

        $response = new StreamedResponse(function () use ($data, $periode) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'ID Pegawai',
                'Nama Pegawai',
                'Lapangan Penugasan',
                'Periode',
                'Total Kehadiran',
                'Tidak Masuk Shift',
                'Gaji Pokok',
                'Tunjangan (Kehadiran & Tetap)',
                'Potongan',
                'Total Gaji Bersih',
                'Status Pembayaran',
                'Tanggal Bayar',
            ], ';');

            foreach ($data as $item) {
                fputcsv($handle, [
                    '#PEG-' . $item->user->id,
                    $item->user->nama ?? '-',
                    $item->user->lapangan->nama ?? 'Semua Lapangan',
                    $item->periode,
                    $item->total_kehadiran . ' Shift',
                    ($item->total_tidak_masuk ?? 0) . ' Shift',
                    $item->gaji_pokok,
                    $item->tunjangan,
                    $item->potongan,
                    $item->total_gaji,
                    strtoupper($item->status),
                    $item->tanggal_bayar ? Carbon::parse($item->tanggal_bayar)->format('d/m/Y') : '-',
                ], ';');
            }

            fclose($handle);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }

    /**
     * Hitung jumlah hari jadwal shift yang tidak dihadiri per pegawai dalam periode sampai hari ini.
     *
     * @return array<int, int>
     */
    private function calculateMissedShiftDays(string $startOfMonth, string $endOfMonth): array
    {
        $start = Carbon::parse($startOfMonth)->startOfDay();
        $end = Carbon::parse($endOfMonth)->startOfDay();
        $today = Carbon::today();

        if ($start->gt($today)) {
            return [];
        }

        $evaluationEnd = $end->lt($today) ? $end : $today;
        $evalEndStr = $evaluationEnd->toDateString();

        $lapanganIds = Lapangan::pluck('id');
        if ($lapanganIds->isEmpty()) {
            return [];
        }

        $overridesByDateLapangan = JadwalShift::whereBetween('tanggal', [$startOfMonth, $evalEndStr])
            ->get()
            ->groupBy(fn ($item) => Carbon::parse($item->tanggal)->toDateString() . '|' . $item->id_lapangan);

        $defaultsByDayLapangan = DefaultShift::all()
            ->groupBy(fn ($item) => $item->hari . '|' . $item->id_lapangan);

        $absensiDatesByUser = Absensi::whereBetween('tanggal', [$startOfMonth, $evalEndStr])
            ->get()
            ->groupBy('id_user')
            ->map(fn ($items) => $items->map(fn ($a) => Carbon::parse($a->tanggal)->toDateString())->unique()->flip());

        $missedDaysByUser = [];

        foreach (CarbonPeriod::create($start, $evaluationEnd) as $date) {
            $dateStr = $date->toDateString();
            $hari = ShiftService::getHariIndonesia($dateStr);
            $scheduledUserIds = [];

            foreach ($lapanganIds as $lapanganId) {
                $overrideKey = $dateStr . '|' . $lapanganId;
                if ($overridesByDateLapangan->has($overrideKey)) {
                    foreach ($overridesByDateLapangan->get($overrideKey)->where('status', 'aktif') as $shift) {
                        $scheduledUserIds[$shift->id_user] = true;
                    }
                    continue;
                }

                $defaultKey = $hari . '|' . $lapanganId;
                if ($defaultsByDayLapangan->has($defaultKey)) {
                    foreach ($defaultsByDayLapangan->get($defaultKey) as $shift) {
                        $scheduledUserIds[$shift->id_user] = true;
                    }
                }
            }

            foreach (array_keys($scheduledUserIds) as $userId) {
                $attendedDates = $absensiDatesByUser->get($userId);
                if (!$attendedDates || !$attendedDates->has($dateStr)) {
                    $missedDaysByUser[$userId] = ($missedDaysByUser[$userId] ?? 0) + 1;
                }
            }
        }

        return $missedDaysByUser;
    }
}
