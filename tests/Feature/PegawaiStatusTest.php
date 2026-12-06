<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\DefaultShift;
use App\Models\Lapangan;
use App\Models\Penggajian;
use App\Models\User;
use App\Services\ShiftService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PegawaiStatusTest extends TestCase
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
            'nama' => 'Pegawai Satu',
            'no_hp' => '081222222221',
            'email' => 'pegawai1@example.com',
            'role' => 'admin',
            'is_active' => true,
            'rfid_uid' => 'RFID-PEG-001',
            'gaji_pokok' => 2500000,
            'tunjangan' => 300000,
            'tarif_per_shift' => 50000,
            'password' => Hash::make('password123'),
        ], $overrides));
    }

    public function test_superadmin_can_deactivate_and_reactivate_pegawai(): void
    {
        $superadmin = $this->createSuperadmin();
        $pegawai = $this->createPegawai();

        $this->actingAs($superadmin);

        // Nonaktifkan akun pegawai
        $response = $this->patch(route('admin.pegawai.toggle-status', $pegawai->id));
        $response->assertRedirect(route('admin.pegawai'));
        $response->assertSessionHas('success');

        $this->assertFalse($pegawai->fresh()->isActive());
        $this->assertDatabaseHas('users', [
            'id' => $pegawai->id,
            'is_active' => false,
        ]);

        // Aktifkan kembali akun pegawai
        $reactivate = $this->patch(route('admin.pegawai.toggle-status', $pegawai->id));
        $reactivate->assertRedirect(route('admin.pegawai'));
        $reactivate->assertSessionHas('success');

        $this->assertTrue($pegawai->fresh()->isActive());
    }

    public function test_superadmin_can_filter_pegawai_by_status(): void
    {
        $superadmin = $this->createSuperadmin();
        $aktif = $this->createPegawai(['nama' => 'Pegawai Aktif', 'email' => 'aktif@example.com', 'rfid_uid' => 'RFID-A', 'is_active' => true]);
        $nonaktif = $this->createPegawai(['nama' => 'Pegawai Nonaktif', 'email' => 'nonaktif@example.com', 'rfid_uid' => 'RFID-N', 'is_active' => false]);

        $this->actingAs($superadmin);

        $respAktif = $this->get(route('admin.pegawai', ['status' => 'aktif']));
        $respAktif->assertStatus(200);
        $respAktif->assertSee($aktif->nama);
        $respAktif->assertDontSee($nonaktif->nama);

        $respNonaktif = $this->get(route('admin.pegawai', ['status' => 'nonaktif']));
        $respNonaktif->assertStatus(200);
        $respNonaktif->assertSee($nonaktif->nama);
        $respNonaktif->assertDontSee($aktif->nama);
    }

    public function test_non_superadmin_cannot_toggle_pegawai_status(): void
    {
        $admin = $this->createPegawai(['email' => 'admin@example.com', 'rfid_uid' => 'RFID-1']);
        $otherPegawai = $this->createPegawai(['email' => 'other@example.com', 'rfid_uid' => 'RFID-2']);

        $this->actingAs($admin);

        $response = $this->patch(route('admin.pegawai.toggle-status', $otherPegawai->id));
        $response->assertRedirect();
        $this->assertTrue($otherPegawai->fresh()->isActive());
    }

    public function test_deactivated_pegawai_cannot_login(): void
    {
        $pegawai = $this->createPegawai(['is_active' => false]);

        $response = $this->post('/admin/login', [
            'email' => $pegawai->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_logged_in_pegawai_is_logged_out_by_admin_middleware(): void
    {
        $pegawai = $this->createPegawai(['is_active' => true]);
        $this->actingAs($pegawai);

        // Nonaktifkan di database saat sesi masih aktif
        $pegawai->update(['is_active' => false]);

        $response = $this->get('/admin/dashboard');
        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_pegawai_cannot_scan_rfid_attendance(): void
    {
        $pegawai = $this->createPegawai(['is_active' => false, 'rfid_uid' => 'RFID-OFF-1']);

        $response = $this->postJson(route('absensi.scan'), [
            'rfid_uid' => 'RFID-OFF-1',
        ]);

        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
        ]);
        $this->assertDatabaseCount('absensis', 0);
    }

    public function test_deactivated_pegawai_excluded_from_shift_assignment_and_open_status(): void
    {
        $superadmin = $this->createSuperadmin();
        $lapangan = Lapangan::create([
            'nama' => 'Lapangan 1',
            'tipe_lantai' => 'Rumput Sintetis',
            'tarif_siang' => 60000,
            'tarif_malam' => 70000,
            'status' => 'aktif',
        ]);

        $pegawai = $this->createPegawai([
            'id_lapangan' => $lapangan->id,
            'is_active' => false,
        ]);

        $today = Carbon::today()->toDateString();
        $hari = ShiftService::getHariIndonesia($today);

        DefaultShift::create([
            'id_user' => $pegawai->id,
            'id_lapangan' => $lapangan->id,
            'hari' => $hari,
            'shift' => 'pagi - siang',
        ]);

        // Karena satu-satunya petugas nonaktif, lapangan dianggap tutup
        $this->assertFalse(ShiftService::isLapanganBuka($lapangan->id, $today));

        // Tidak dapat dijadwalkan oleh superadmin
        $this->actingAs($superadmin);
        $response = $this->post(route('admin.shift.override.store'), [
            'id_lapangan' => $lapangan->id,
            'id_user' => $pegawai->id,
            'tanggal' => $today,
            'shift' => 'pagi - siang',
            'status' => 'aktif',
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('jadwal_shifts', 0);
    }

    public function test_payroll_skips_inactive_pegawai_without_attendance_but_includes_if_attended(): void
    {
        $superadmin = $this->createSuperadmin();
        $periode = Carbon::now()->format('Y-m');
        $today = Carbon::today()->toDateString();

        $aktif = $this->createPegawai(['email' => 'a@example.com', 'rfid_uid' => 'R1', 'is_active' => true]);
        $nonaktifTanpaAbsen = $this->createPegawai(['email' => 'b@example.com', 'rfid_uid' => 'R2', 'is_active' => false]);
        $nonaktifDenganAbsen = $this->createPegawai(['email' => 'c@example.com', 'rfid_uid' => 'R3', 'is_active' => false]);

        Absensi::create([
            'id_user' => $nonaktifDenganAbsen->id,
            'tanggal' => $today,
            'jam_masuk' => '07:00:00',
            'rfid_uid' => 'R3',
            'shift' => 'pagi - siang',
            'status' => 'hadir',
        ]);

        $this->actingAs($superadmin);
        $response = $this->post(route('admin.penggajian.generate'), [
            'periode' => $periode,
        ]);

        $response->assertRedirect(route('admin.penggajian', ['periode' => $periode]));

        $this->assertDatabaseHas('penggajians', ['id_user' => $aktif->id, 'periode' => $periode]);
        $this->assertDatabaseHas('penggajians', ['id_user' => $nonaktifDenganAbsen->id, 'periode' => $periode]);
        $this->assertDatabaseMissing('penggajians', ['id_user' => $nonaktifTanpaAbsen->id, 'periode' => $periode]);
    }

    public function test_superadmin_can_update_pegawai_status_via_edit_form(): void
    {
        $superadmin = $this->createSuperadmin();
        $pegawai = $this->createPegawai(['is_active' => true]);

        $this->actingAs($superadmin);

        $response = $this->put(route('admin.pegawai.update', $pegawai->id), [
            'nama' => $pegawai->nama,
            'email' => $pegawai->email,
            'no_hp' => $pegawai->no_hp,
            'is_active' => '0',
        ]);

        $response->assertRedirect(route('admin.pegawai'));
        $this->assertFalse($pegawai->fresh()->isActive());
    }
}
