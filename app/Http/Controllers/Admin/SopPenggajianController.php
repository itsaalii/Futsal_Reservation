<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Penggajian;
use App\Models\SopPenggajian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SopPenggajianController extends Controller
{
    /**
     * Tampilkan SOP Penggajian & ringkasan gaji pribadi untuk pegawai (admin) maupun superadmin
     */
    public function index()
    {
        $user = Auth::user();
        $sop = SopPenggajian::current();

        $riwayatGajiSaya = Penggajian::where('id_user', $user->id)
            ->orderByDesc('periode')
            ->get();

        return view('pages.admin.sop-penggajian', compact('user', 'sop', 'riwayatGajiSaya'));
    }

    /**
     * Perbarui konten SOP Penggajian (khusus Superadmin)
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'aturan_absensi' => ['required', 'string'],
            'aturan_komponen_gaji' => ['required', 'string'],
            'aturan_potongan' => ['required', 'string'],
            'jadwal_pembayaran' => ['required', 'string'],
            'catatan_tambahan' => ['nullable', 'string'],
        ], [
            'judul.required' => 'Judul SOP wajib diisi.',
            'aturan_absensi.required' => 'Aturan absensi wajib diisi.',
            'aturan_komponen_gaji.required' => 'Aturan komponen gaji wajib diisi.',
            'aturan_potongan.required' => 'Aturan potongan wajib diisi.',
            'jadwal_pembayaran.required' => 'Jadwal & prosedur pembayaran wajib diisi.',
        ]);

        $sop = SopPenggajian::first() ?? new SopPenggajian();
        $sop->fill($validated);
        $sop->updated_by = Auth::id();
        $sop->save();

        return redirect()->route('admin.sop-penggajian')
            ->with('success', 'SOP Penggajian berhasil diperbarui.');
    }
}
