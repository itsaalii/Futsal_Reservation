<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\DefaultShift;
use App\Models\JadwalShift;
use App\Models\Lapangan;
use App\Models\Penggajian;
use App\Models\User;
use App\Services\ShiftService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PenggajianPotonganTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperadmin(): User
    {
        return User::create([
            'nama' => 'Owner Superadmin',
            'no_hp' => '081111111111',
            'email' => 'owner@example.com',
            'role' => 'superadmin',
            'is_active' => true,
            'password' => Hash::make('password123'),
        ]);
    }

    private function createPegawai(array $overrides = []): User
    {
        return User::create(array_merge([
            'nama' => 'Pegawai Shift',
            'no_hp' => '081222222221',
            'email' => 'pegawai@example.com',
            'role' => 'admin',
            'is_active' => true,
            'rfid_uid' => 'RFID-001',
            'gaji_pokok' => 2500000,
            'tunjangan' => 300000,
            'tarif_per_shift' => 50000,
            'potongan_absen' => 50000,
            'password' => Hash::make('password123'),
        ], $overrides));
    }

    private function createLapangan(): Lapangan
    {
        return Lapangan::create([
            'nama' => 'Lapangan 1',
            'tipe_lantai' => 'Rumput Sintetis',
            'tarif_siang' => 60000,
            'tarif_malam' => 70000,
            'status' => 'aktif',
        ]);
    }

    public function test_missed_scheduled_shift_deducts_50000_from_base_salary_by_default(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 12, 0, 0));

        try {
            $superadmin = $this->createSuperadmin();
            $lapangan = $this->createLapangan();
            $pegawai = $this->createPegawai(['id_lapangan' => $lapangan->id]);

            // Jadwal di tanggal 2, 5 (hadir), 7 (alfa), 8 (alfa), dan 15 (masa depan - tidak boleh dihitung alfa)
            foreach (['2026-12-02', '2026-12-05', '2026-12-07', '2026-12-08', '2026-12-15'] as $tgl) {
                JadwalShift::create([
                    'id_user' => $pegawai->id,
                    'id_lapangan' => $lapangan->id,
                    'tanggal' => $tgl,
                    'shift' => 'pagi - siang',
                    'status' => 'aktif',
                ]);
            }

            // Tanggal 6 izin (tidak dihitung alfa)
            JadwalShift::create([
                'id_user' => $pegawai->id,
                'id_lapangan' => $lapangan->id,
                'tanggal' => '2026-12-06',
                'shift' => 'pagi - siang',
                'status' => 'izin',
            ]);

            // Hadir pada 2026-12-02 dan 2026-12-05
            foreach (['2026-12-02', '2026-12-05'] as $tglHadir) {
                Absensi::create([
                    'id_user' => $pegawai->id,
                    'id_lapangan' => $lapangan->id,
                    'tanggal' => $tglHadir,
                    'jam_masuk' => '07:00:00',
                    'rfid_uid' => $pegawai->rfid_uid,
                    'shift' => 'pagi - siang',
                    'status' => 'hadir',
                ]);
            }

            $this->actingAs($superadmin);
            $response = $this->post(route('admin.penggajian.generate'), ['periode' => '2026-12']);
            $response->assertRedirect(route('admin.penggajian', ['periode' => '2026-12']));

            $penggajian = Penggajian::where('id_user', $pegawai->id)->where('periode', '2026-12')->firstOrFail();

            // 2 hadir -> tunjangan = 300.000 + (2 * 50.000) = 400.000
            // 2 tidak masuk (tgl 7 & 8) -> potongan = 2 * 50.000 = 100.000
            // total_gaji = (2.500.000 - 100.000) + 400.000 = 2.800.000
            $this->assertEquals(2, $penggajian->total_kehadiran);
            $this->assertEquals(2, $penggajian->total_tidak_masuk);
            $this->assertEquals(2500000, $penggajian->gaji_pokok);
            $this->assertEquals(400000, $penggajian->tunjangan);
            $this->assertEquals(100000, $penggajian->potongan);
            $this->assertEquals(2800000, $penggajian->total_gaji);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_default_shift_missed_days_are_counted_unless_overridden_by_izin(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 12, 0, 0));

        try {
            $superadmin = $this->createSuperadmin();
            $lapangan = $this->createLapangan();
            $pegawai = $this->createPegawai(['id_lapangan' => $lapangan->id]);

            // Desember 2026: tanggal 1 = Selasa, tanggal 8 = Selasa (ada 2 Selasa s/d hari ini)
            $selasa = ShiftService::getHariIndonesia('2026-12-01');
            DefaultShift::create([
                'id_user' => $pegawai->id,
                'id_lapangan' => $lapangan->id,
                'hari' => $selasa,
                'shift' => 'pagi - siang',
            ]);

            // Tanggal 8 di-override jadi libur -> hanya tanggal 1 yang alfa
            JadwalShift::create([
                'id_user' => $pegawai->id,
                'id_lapangan' => $lapangan->id,
                'tanggal' => '2026-12-08',
                'shift' => 'pagi - siang',
                'status' => 'libur',
            ]);

            $this->actingAs($superadmin);
            $this->post(route('admin.penggajian.generate'), ['periode' => '2026-12']);

            $penggajian = Penggajian::where('id_user', $pegawai->id)->where('periode', '2026-12')->firstOrFail();

            $this->assertEquals(1, $penggajian->total_tidak_masuk);
            $this->assertEquals(50000, $penggajian->potongan);
            $this->assertEquals(2750000, $penggajian->total_gaji);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_potongan_absen_can_be_configured_per_pegawai_and_globally(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 12, 0, 0));

        try {
            $superadmin = $this->createSuperadmin();
            $lapangan = $this->createLapangan();

            $this->actingAs($superadmin);

            // Buat pegawai via PegawaiController dengan potongan khusus 75.000
            $this->post(route('admin.pegawai.store'), [
                'nama' => 'Pegawai Custom',
                'email' => 'custom@example.com',
                'no_hp' => '081234567890',
                'password' => 'secret123',
                'id_lapangan' => $lapangan->id,
                'rfid_uid' => 'RFID-CUSTOM',
                'gaji_pokok' => 2500000,
                'tunjangan' => 300000,
                'tarif_per_shift' => 50000,
                'potongan_absen' => 75000,
            ])->assertRedirect(route('admin.pegawai'));

            $pegawai = User::where('email', 'custom@example.com')->firstOrFail();
            $this->assertEquals(75000, $pegawai->potongan_absen);

            JadwalShift::create([
                'id_user' => $pegawai->id,
                'id_lapangan' => $lapangan->id,
                'tanggal' => '2026-12-03',
                'shift' => 'pagi - siang',
                'status' => 'aktif',
            ]);

            $this->post(route('admin.penggajian.generate'), ['periode' => '2026-12']);
            $penggajian = Penggajian::where('id_user', $pegawai->id)->where('periode', '2026-12')->firstOrFail();

            $this->assertEquals(75000, $penggajian->potongan);
            $this->assertEquals(2725000, $penggajian->total_gaji);

            // Ubah pengaturan potongan secara global dari halaman penggajian ke 100.000 (atau 0)
            $this->post(route('admin.penggajian.setting-potongan'), [
                'potongan_absen' => 100000,
                'periode' => '2026-12',
            ])->assertRedirect(route('admin.penggajian', ['periode' => '2026-12']));

            $this->assertEquals(100000, $pegawai->fresh()->potongan_absen);

            $this->post(route('admin.penggajian.generate'), ['periode' => '2026-12']);
            $penggajian->refresh();

            $this->assertEquals(100000, $penggajian->potongan);
            $this->assertEquals(2700000, $penggajian->total_gaji);

            // Dapat juga diset ke 0 melalui edit pegawai
            $this->put(route('admin.pegawai.update', $pegawai->id), [
                'nama' => $pegawai->nama,
                'email' => $pegawai->email,
                'no_hp' => $pegawai->no_hp,
                'id_lapangan' => $lapangan->id,
                'rfid_uid' => $pegawai->rfid_uid,
                'gaji_pokok' => 2500000,
                'tunjangan' => 300000,
                'tarif_per_shift' => 50000,
                'potongan_absen' => 0,
            ])->assertRedirect(route('admin.pegawai'));

            $this->assertEquals(0, $pegawai->fresh()->potongan_absen);
            $this->post(route('admin.penggajian.generate'), ['periode' => '2026-12']);
            $this->assertEquals(0, $penggajian->fresh()->potongan);
        } finally {
            Carbon::setTestNow();
        }
    }
}
