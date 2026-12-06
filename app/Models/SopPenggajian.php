<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SopPenggajian extends Model
{
    use HasFactory;

    protected $table = 'sop_penggajians';

    protected $fillable = [
        'judul',
        'aturan_absensi',
        'aturan_komponen_gaji',
        'aturan_potongan',
        'jadwal_pembayaran',
        'catatan_tambahan',
        'updated_by',
    ];

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    /**
     * Ambil SOP aktif dari database, atau kembalikan template bawaan bila belum dikustomisasi.
     */
    public static function current(): self
    {
        return static::first() ?? new static(static::defaultAttributes());
    }

    /**
     * Konten SOP bawaan yang selaras dengan logika sistem penggajian & absensi RFID.
     *
     * @return array<string, string>
     */
    public static function defaultAttributes(): array
    {
        return [
            'judul' => 'SOP Penggajian & Ketentuan Absensi Pegawai',
            'aturan_absensi' => "1. Pegawai wajib melakukan tap kartu RFID di Kiosk Absensi saat mulai shift (jam masuk) dan selesai shift (jam pulang).\n2. Kehadiran dihitung berdasarkan rekaman absensi RFID pada tanggal shift terjadwal (Default Shift Mingguan maupun Penyesuaian Shift Harian).\n3. Jika berhalangan hadir atau tukar shift, pegawai wajib melapor sebelum jadwal dimulai agar status shift diubah menjadi Izin, Libur, atau Tukar.",
            'aturan_komponen_gaji' => "1. Gaji Pokok: Nominal tetap bulanan sesuai kesepakatan kerja masing-masing pegawai.\n2. Tunjangan Tetap: Tunjangan operasional bulanan.\n3. Insentif Kehadiran Shift: Dihitung dari jumlah kehadiran shift terverifikasi RFID dikalikan Tarif per Shift.\n4. Rumus Gaji Bersih = (Gaji Pokok - Potongan Alpha) + Tunjangan Tetap + (Jumlah Hadir x Tarif per Shift).",
            'aturan_potongan' => "1. Pegawai yang terjadwal bertugas (status shift aktif) namun tidak memiliki catatan absensi RFID pada hari tersebut dinyatakan tidak masuk shift (alpha).\n2. Setiap ketidakhadiran tanpa status Izin/Libur akan memotong Gaji Pokok sesuai nominal Potongan Alpha per shift yang berlaku (default Rp 50.000/hari tidak masuk, sesuai pengaturan masing-masing akun).\n3. Shift dengan status Izin, Libur, atau tanggal yang belum berjalan tidak dikenakan potongan.",
            'jadwal_pembayaran' => "1. Rekapitulasi penggajian dihitung oleh Owner/Superadmin pada akhir periode bulan berjalan.\n2. Pembayaran gaji dilakukan setelah status rekap diverifikasi dan ditandai LUNAS pada slip gaji pegawai.\n3. Apabila terdapat ketidaksesuaian catatan absensi atau slip gaji, segera hubungi Owner/Superadmin sebelum status gaji ditandai lunas.",
            'catatan_tambahan' => 'Akun pegawai yang dinonaktifkan tetap berhak menerima perhitungan gaji untuk periode bulan di mana pegawai masih memiliki catatan kehadiran kerja.',
        ];
    }
}
