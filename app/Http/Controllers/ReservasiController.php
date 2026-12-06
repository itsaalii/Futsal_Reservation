<?php

namespace App\Http\Controllers;

use App\Models\Lapangan;
use App\Models\Reservasi;
use App\Services\ShiftService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ReservasiController extends Controller
{
    /**
     * Terapkan filter kepemilikan reservasi (User login atau Tamu via session).
     */
    private function scopeOwnedReservasis($query)
    {
        $guestIds = session('guest_reservasi_ids', []);

        if (Auth::check()) {
            $userId = Auth::id();
            return $query->where(function ($q) use ($userId, $guestIds) {
                $q->where('id_user', $userId);
                if (!empty($guestIds)) {
                    $q->orWhere(function ($gq) use ($guestIds) {
                        $gq->whereNull('id_user')->whereIn('id', $guestIds);
                    });
                }
            });
        }

        if (empty($guestIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereNull('id_user')->whereIn('id', $guestIds);
    }

    /**
     * Pastikan pemanggil berhak mengakses reservasi ini (pemilik akun atau tamu dalam session).
     */
    private function canAccessReservasi(Reservasi $reservasi): bool
    {
        if (Auth::check() && $reservasi->id_user === Auth::id()) {
            return true;
        }

        $guestIds = session('guest_reservasi_ids', []);
        return is_null($reservasi->id_user) && in_array($reservasi->id, $guestIds);
    }

    /**
     * Generate kode booking unik untuk setiap reservasi.
     */
    private function generateKodeBooking(): string
    {
        do {
            $kode = 'JF-' . now()->format('ymd') . '-' . strtoupper(Str::random(4));
        } while (Reservasi::where('kode_booking', $kode)->exists());

        return $kode;
    }

    public function tampilRiwayatBooking()
    {
        $unpaidReservasi = $this->scopeOwnedReservasis(Reservasi::with('lapangan'))
            ->where('status', 'menunggu')
            ->whereNull('bukti_pembayaran')
            ->first();

        // Cek apakah reservasi yang belum dibayar sudah melewati batas waktu 1 jam
        $expiredMessage = null;
        if ($unpaidReservasi && Carbon::parse($unpaidReservasi->created_at)->addHour()->isPast()) {
            $unpaidReservasi->update([
                'status' => 'dibatalkan',
                'catatan' => 'Dibatalkan otomatis: batas waktu upload bukti pembayaran (1 jam) telah habis.',
            ]);
            $expiredMessage = 'Reservasi sebelumnya telah dibatalkan otomatis karena batas waktu pembayaran (1 jam) telah habis. Silakan buat reservasi baru.';
            $unpaidReservasi = null;
        }

        // Auto-selesaikan reservasi yang waktu mainnya sudah lewat
        $now = now();
        $this->scopeOwnedReservasis(Reservasi::query())
            ->whereIn('status', ['disetujui', 'dibayar'])
            ->where(function ($query) use ($now) {
                $query->where('tanggal', '<', $now->toDateString())
                    ->orWhere(function ($q) use ($now) {
                        $q->where('tanggal', '=', $now->toDateString())
                            ->where('jam_selesai', '<=', $now->format('H:i:s'));
                    });
            })
            ->update(['status' => 'selesai']);

        $riwayat = $this->scopeOwnedReservasis(Reservasi::with('lapangan'))
            ->latest()
            ->take(3)
            ->get();

        $lapangans = Lapangan::where('status', 'aktif')->get();
        $lastReservasiId = session('last_reservasi_id');

        return view('pages.user.reservasi', compact('riwayat', 'lastReservasiId', 'unpaidReservasi', 'expiredMessage', 'lapangans'));
    }

    public function riwayatLengkap()
    {
        // Auto-selesaikan reservasi yang waktu mainnya sudah lewat
        $now = now();
        $this->scopeOwnedReservasis(Reservasi::query())
            ->whereIn('status', ['disetujui', 'dibayar'])
            ->where(function ($query) use ($now) {
                $query->where('tanggal', '<', $now->toDateString())
                    ->orWhere(function ($q) use ($now) {
                        $q->where('tanggal', '=', $now->toDateString())
                            ->where('jam_selesai', '<=', $now->format('H:i:s'));
                    });
            })
            ->update(['status' => 'selesai']);

        $semuaRiwayat = $this->scopeOwnedReservasis(Reservasi::with('lapangan'))
            ->latest()
            ->get();

        return view('pages.user.riwayat-lengkap', compact('semuaRiwayat'));
    }

    /**
     * Lacak reservasi tamu berdasarkan Kode Booking dan No. HP tanpa perlu login/akun.
     */
    public function cariBookingTamu(Request $request)
    {
        $validated = $request->validate([
            'kode_booking' => 'required|string|max:32',
            'no_hp_pemesan' => 'required|string|max:20',
        ]);

        $kode = strtoupper(trim($validated['kode_booking']));
        $noHp = trim($validated['no_hp_pemesan']);

        $reservasi = Reservasi::whereNull('id_user')
            ->where('kode_booking', $kode)
            ->where('no_hp_pemesan', $noHp)
            ->first();

        if (!$reservasi) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Booking tidak ditemukan. Periksa kembali Kode Booking dan No. WhatsApp Anda.');
        }

        $guestIds = session('guest_reservasi_ids', []);
        if (!in_array($reservasi->id, $guestIds)) {
            $guestIds[] = $reservasi->id;
            session(['guest_reservasi_ids' => $guestIds]);
        }

        return redirect()->route('reservasi.index')
            ->with('success', "Booking {$reservasi->kode_booking} ditemukan dan dimuat ke riwayat sesi Anda.");
    }

    public function buatPesanan(Request $request)
    {
        // Auto-cancel expired reservations milik user/tamu sebelum cek tanggungan
        $limitTime = Carbon::now()->subHour();
        $this->scopeOwnedReservasis(Reservasi::query())
            ->where('status', 'menunggu')
            ->whereNull('bukti_pembayaran')
            ->where('created_at', '<', $limitTime)
            ->update([
                'status' => 'dibatalkan',
                'catatan' => 'Dibatalkan otomatis: batas waktu upload bukti pembayaran (1 jam) telah habis.',
            ]);

        // Cek apakah pemesan memiliki tanggungan pembayaran yang masih aktif
        $unpaidCount = $this->scopeOwnedReservasis(Reservasi::query())
            ->where('status', 'menunggu')
            ->whereNull('bukti_pembayaran')
            ->count();

        if ($unpaidCount > 0) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Selesaikan pembayaran di jadwal sebelumnya terlebih dahulu.'], 400);
            }
            return redirect()->back()->with('error', 'Selesaikan pembayaran di jadwal sebelumnya terlebih dahulu.');
        }

        $rules = [
            'id_lapangan' => 'required|exists:lapangans,id',
            'tanggal' => 'required|date',
            'jam_mulai' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$|^24:00(:00)?$/'],
            'jam_selesai' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$|^24:00(:00)?$/', 'after:jam_mulai'],
            'catatan' => 'nullable|string|max:500',
        ];

        // Jika tamu (tidak login), wajib isi nama & nomor HP tanpa membuat akun
        if (!Auth::check()) {
            $rules['nama_pemesan'] = 'required|string|max:255';
            $rules['no_hp_pemesan'] = 'required|string|max:20';
        }

        $validatedData = $request->validate($rules, [
            'nama_pemesan.required' => 'Nama pemesan wajib diisi untuk booking tanpa akun.',
            'no_hp_pemesan.required' => 'Nomor WhatsApp / HP wajib diisi untuk konfirmasi jadwal.',
        ]);

        $lapangan = Lapangan::findOrFail($validatedData['id_lapangan']);

        // CEK APAKAH LAPANGAN BUKA (ADA PEGAWAI BERTUGAS) PADA TANGGAL INI
        $isBuka = ShiftService::isLapanganBuka($lapangan->id, $validatedData['tanggal']);
        if (!$isBuka) {
            $msg = 'Maaf, ' . $lapangan->nama . ' TUTUP pada tanggal ini karena tidak ada pegawai yang bertugas.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg], 400);
            }
            return redirect()->back()->with('error', $msg);
        }

        $jamMulai = Carbon::parse($validatedData['jam_mulai']);
        $jamSelesai = Carbon::parse($validatedData['jam_selesai']);

        // CEK BENTROK JADWAL DI LAPANGAN YANG DIPILIH
        $bentrok = Reservasi::where('id_lapangan', $lapangan->id)
            ->where('tanggal', $validatedData['tanggal'])
            ->whereNotIn('status', ['dibatalkan'])
            ->where(function ($query) use ($jamMulai, $jamSelesai) {
                $query->where(function ($q) use ($jamMulai) {
                    $q->whereTime('jam_mulai', '<=', $jamMulai->format('H:i:s'))
                        ->whereTime('jam_selesai', '>', $jamMulai->format('H:i:s'));
                })
                    ->orWhere(function ($q) use ($jamSelesai) {
                        $q->whereTime('jam_mulai', '<', $jamSelesai->format('H:i:s'))
                            ->whereTime('jam_selesai', '>=', $jamSelesai->format('H:i:s'));
                    })
                    ->orWhere(function ($q) use ($jamMulai, $jamSelesai) {
                        $q->whereTime('jam_mulai', '>=', $jamMulai->format('H:i:s'))
                            ->whereTime('jam_mulai', '<', $jamSelesai->format('H:i:s'));
                    });
            })->exists();

        if ($bentrok) {
            $msg = 'Maaf, ' . $lapangan->nama . ' sudah dibooking pada jam tersebut.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg], 400);
            }
            return redirect()->back()->with('error', $msg);
        }

        // === HARGA BERDASARKAN TARIF LAPANGAN ===
        $jamMulaiInt = (int) $jamMulai->format('H');
        $jamSelesaiInt = (int) $jamSelesai->format('H');
        $tarifSiang = $lapangan->tarif_siang ?: 60000;
        $tarifMalam = $lapangan->tarif_malam ?: 70000;

        $totalHarga = 0;
        for ($jam = $jamMulaiInt; $jam < $jamSelesaiInt; $jam++) {
            $totalHarga += ($jam < 17) ? $tarifSiang : $tarifMalam;
        }

        // === CEK MEMBERSHIP: FREE 1 JAM + DISKON 15% (Hanya untuk akun login) ===
        $user = Auth::user();
        $freeHourApplied = false;
        $discountAmount = 0;

        if ($user && $user->membership_status === 'active' && $user->status_member == '1') {
            if ($user->membership_expires_at && Carbon::parse($user->membership_expires_at)->isFuture()) {
                if (!$user->membership_free_hour_used) {
                    $jamTerMahal = 0;
                    for ($jam = $jamMulaiInt; $jam < $jamSelesaiInt; $jam++) {
                        $hargaJam = ($jam < 17) ? $tarifSiang : $tarifMalam;
                        if ($hargaJam > $jamTerMahal) {
                            $jamTerMahal = $hargaJam;
                        }
                    }
                    $totalHarga -= $jamTerMahal;
                    if ($totalHarga < 0) {
                        $totalHarga = 0;
                    }
                    $freeHourApplied = true;
                }

                if ($totalHarga > 0) {
                    $discountAmount = round($totalHarga * 0.15);
                    $totalHarga -= $discountAmount;
                }
            } else {
                $user->membership_status = 'expired';
                $user->status_member = '0';
                $user->save();
            }
        }

        $reservasi = Reservasi::create([
            'kode_booking' => $this->generateKodeBooking(),
            'id_user' => Auth::id(), // null jika tamu tanpa akun
            'nama_pemesan' => Auth::check() ? $user->nama : trim($validatedData['nama_pemesan']),
            'no_hp_pemesan' => Auth::check() ? $user->no_hp : trim($validatedData['no_hp_pemesan']),
            'id_lapangan' => $lapangan->id,
            'tanggal' => $validatedData['tanggal'],
            'jam_mulai' => $validatedData['jam_mulai'],
            'jam_selesai' => $validatedData['jam_selesai'],
            'total_harga' => $totalHarga,
            'discount_amount' => $discountAmount,
            'biaya_admin' => 0,
            'status' => 'menunggu',
            'catatan' => $validatedData['catatan'] ?? null,
        ]);

        if (!Auth::check()) {
            $guestIds = session('guest_reservasi_ids', []);
            $guestIds[] = $reservasi->id;
            session(['guest_reservasi_ids' => array_values(array_unique($guestIds))]);
        }

        if ($user && $user->membership_status === 'active' && $user->status_member == '1') {
            $user->membership_last_booking_at = now();
            if ($freeHourApplied) {
                $user->membership_free_hour_used = true;
            }
            $user->save();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Pesanan berhasil dibuat. Silakan lanjutkan pembayaran.',
                'reservasi' => $reservasi
            ], 200);
        }

        return redirect()
            ->route('reservasi.index')
            ->with('success', 'Pesanan berhasil dibuat. Silakan lanjutkan pembayaran.')
            ->with('last_reservasi_id', $reservasi->id);
    }

    public function prosesPembayaran(Request $request, $id)
    {
        $reservasi = Reservasi::findOrFail($id);

        if (!$this->canAccessReservasi($reservasi)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($reservasi->status !== 'menunggu') {
            return response()->json(['message' => 'Reservasi ini sudah tidak dalam status menunggu pembayaran.'], 400);
        }

        if (Carbon::parse($reservasi->created_at)->addHour()->isPast()) {
            $reservasi->update([
                'status' => 'dibatalkan',
                'catatan' => 'Dibatalkan otomatis: batas waktu upload bukti pembayaran (1 jam) telah habis.',
            ]);
            return response()->json(['message' => 'Maaf, batas waktu pembayaran sudah habis. Reservasi dibatalkan otomatis.'], 400);
        }

        $validatedData = $request->validate([
            'metode_pembayaran' => 'required|string|in:Transfer Bank,QRIS Statis,QRIS Dinamis,QRIS',
        ]);

        $metode = $validatedData['metode_pembayaran'];
        if ($metode === 'QRIS') {
            $metode = 'QRIS Statis';
        }

        // QRIS Dinamis: tidak perlu upload bukti / tidak butuh double cek admin, namun ada tax Rp1.000
        if ($metode === 'QRIS Dinamis') {
            $tax = 1000;
            $reservasi->metode_pembayaran = 'QRIS Dinamis';
            $reservasi->biaya_admin = $tax;
            $reservasi->total_harga = $reservasi->total_harga + $tax;
            $reservasi->status = 'disetujui';
            $reservasi->save();

            return response()->json([
                'message' => 'Pembayaran QRIS Dinamis berhasil diverifikasi otomatis! Reservasi Anda langsung disetujui.',
                'auto_approved' => true,
                'cetak_url' => route('reservasi.cetak', $reservasi->id),
                'reservasi' => $reservasi
            ], 200);
        }

        // Transfer Bank & QRIS Statis: wajib upload bukti dan menunggu konfirmasi admin
        $request->validate([
            'bukti_pembayaran' => 'required|file|mimes:jpeg,png,jpg,gif,pdf|max:2048',
        ], [
            'bukti_pembayaran.required' => 'Harap unggah bukti pembayaran terlebih dahulu.',
        ]);

        $reservasi->metode_pembayaran = $metode;
        $reservasi->biaya_admin = 0;
        $reservasi->bukti_pembayaran = $request->file('bukti_pembayaran')->store('bukti_pembayaran', 'public');
        $reservasi->status = 'pending';
        $reservasi->save();

        return response()->json([
            'message' => 'Pembayaran berhasil dikirim. Silakan tunggu konfirmasi dari admin.',
            'auto_approved' => false,
            'reservasi' => $reservasi
        ], 200);
    }

    public function batalkanPesanan(Request $request, $id)
    {
        $reservasi = Reservasi::findOrFail($id);

        if (!$this->canAccessReservasi($reservasi)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (!in_array($reservasi->status, ['menunggu', 'dibatalkan'])) {
            return response()->json(['message' => 'Reservasi ini tidak dapat dibatalkan dari status saat ini.'], 400);
        }

        $reservasi->status = 'dibatalkan';
        $reservasi->save();

        return response()->json([
            'message' => 'Pesanan berhasil dibatalkan',
            'reservasi' => $reservasi
        ], 200);
    }

    public function selesaikanPesanan(Request $request, $id)
    {
        $reservasi = Reservasi::findOrFail($id);

        if (!$this->canAccessReservasi($reservasi)) {
            abort(403, 'Unauthorized');
        }

        if (!in_array($reservasi->status, ['disetujui', 'dibayar'])) {
            return redirect()->back()->with('error', 'Hanya sesi yang sudah disetujui yang dapat diselesaikan.');
        }

        if ($reservasi->isBelumBerjalan()) {
            return redirect()->back()->with('error', 'Sesi pertandingan belum dimulai.');
        }

        $reservasi->status = 'selesai';
        $reservasi->save();

        return redirect()->back()->with('success', 'Sesi bermain telah berhasil ditandai selesai.');
    }

    public function cetakTiket($id)
    {
        $reservasi = Reservasi::with(['user', 'lapangan'])
            ->where('id', $id)
            ->whereIn('status', ['disetujui', 'dibayar', 'selesai'])
            ->firstOrFail();

        if (!$this->canAccessReservasi($reservasi)) {
            abort(403, 'Anda tidak memiliki akses ke tiket reservasi ini.');
        }

        return view('pages.user.cetak-tiket', compact('reservasi'));
    }

    public function cekJadwalTersedia(Request $request)
    {
        $tanggal = $request->query('tanggal', now()->format('Y-m-d'));
        $idLapangan = $request->query('id_lapangan');

        if (!$idLapangan) {
            $defaultLapangan = Lapangan::where('status', 'aktif')->first();
            $idLapangan = $defaultLapangan ? $defaultLapangan->id : null;
        }

        if (!$idLapangan) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data lapangan belum tersedia.'
            ], 404);
        }

        $lapangan = Lapangan::findOrFail($idLapangan);

        // Auto-batalkan reservasi 'menunggu' yang sudah expired (>1 jam)
        $limitTime = Carbon::now()->subHour();
        Reservasi::where('status', 'menunggu')
            ->whereNull('bukti_pembayaran')
            ->where('created_at', '<', $limitTime)
            ->update([
                'status' => 'dibatalkan',
                'catatan' => 'Dibatalkan otomatis oleh sistem (melebihi batas waktu upload bukti pembayaran 1 jam)',
            ]);

        // CEK APAKAH LAPANGAN BUKA PADA TANGGAL TERSEBUT
        $isBuka = ShiftService::isLapanganBuka($lapangan->id, $tanggal);
        if (!$isBuka) {
            return response()->json([
                'status' => 'tutup',
                'message' => $lapangan->nama . ' TUTUP pada hari/tanggal ini karena tidak ada pegawai bertugas.',
                'lapangan' => $lapangan,
                'data' => []
            ]);
        }

        // Ambil data booking lapangan yang dipilih pada tanggal tersebut
        $bookingHariIni = Reservasi::where('id_lapangan', $lapangan->id)
            ->where('tanggal', $tanggal)
            ->whereNotIn('status', ['dibatalkan'])
            ->get();

        $jamOperasional = [];
        $start = 7;
        $end = 22;

        $today = now()->format('Y-m-d');
        $currentHour = (int) now()->format('H');

        $tarifSiang = $lapangan->tarif_siang ?: 60000;
        $tarifMalam = $lapangan->tarif_malam ?: 70000;

        for ($i = $start; $i <= $end; $i++) {
            $jamFormat = sprintf('%02d:00', $i);
            $status = 'Tersedia';
            $keterangan = '';
            $harga = ($i < 17) ? $tarifSiang : $tarifMalam;

            if ($tanggal === $today && $i <= $currentHour) {
                $status = 'Waktu Berlalu';
                $keterangan = 'Jam ini sudah terlewat';
            } else {
                foreach ($bookingHariIni as $booking) {
                    $jamMulaiBooking = (int) substr($booking->jam_mulai, 0, 2);
                    $jamSelesaiBooking = (int) substr($booking->jam_selesai, 0, 2);

                    if ($i >= $jamMulaiBooking && $i < $jamSelesaiBooking) {
                        $status = 'Sudah Dibooking';
                        $keterangan = "Sudah ada yang booking dari jam " . substr($booking->jam_mulai, 0, 5) . " sampai " . substr($booking->jam_selesai, 0, 5);
                    }
                }
            }

            $jamOperasional[] = [
                'jam' => $jamFormat,
                'status' => $status,
                'keterangan' => $keterangan,
                'harga' => $harga
            ];
        }

        return response()->json([
            'status' => 'success',
            'lapangan' => $lapangan,
            'data' => $jamOperasional
        ]);
    }
}
