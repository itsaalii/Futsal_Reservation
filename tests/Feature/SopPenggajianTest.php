<?php

namespace Tests\Feature;

use App\Models\Penggajian;
use App\Models\SopPenggajian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SopPenggajianTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, array $overrides = []): User
    {
        return User::create(array_merge([
            'nama' => ucfirst($role) . ' Test',
            'no_hp' => '081234567890',
            'email' => $role . uniqid() . '@example.com',
            'role' => $role,
            'is_active' => true,
            'gaji_pokok' => 2500000,
            'tunjangan' => 300000,
            'tarif_per_shift' => 50000,
            'potongan_absen' => 60000,
            'password' => Hash::make('password123'),
        ], $overrides));
    }

    public function test_pegawai_admin_can_view_sop_penggajian_and_only_their_own_slips(): void
    {
        $pegawai = $this->createUser('admin', ['nama' => 'Bambang', 'potongan_absen' => 65000]);
        $pegawaiLain = $this->createUser('admin', ['nama' => 'Siti']);

        Penggajian::create([
            'id_user' => $pegawai->id,
            'periode' => '2026-11',
            'total_kehadiran' => 20,
            'total_tidak_masuk' => 1,
            'gaji_pokok' => 2500000,
            'tunjangan' => 1300000,
            'potongan' => 65000,
            'total_gaji' => 3735000,
            'status' => 'dibayar',
            'catatan' => 'Slip milik Bambang',
        ]);

        Penggajian::create([
            'id_user' => $pegawaiLain->id,
            'periode' => '2026-10',
            'total_kehadiran' => 15,
            'total_tidak_masuk' => 0,
            'gaji_pokok' => 2500000,
            'tunjangan' => 1050000,
            'potongan' => 0,
            'total_gaji' => 3550000,
            'status' => 'pending',
            'catatan' => 'Slip rahasia Siti',
        ]);

        $this->actingAs($pegawai);

        $response = $this->get(route('admin.sop-penggajian'));
        $response->assertStatus(200);
        $response->assertSee('SOP Penggajian & Ketentuan Absensi Pegawai');
        $response->assertSee('65.000');
        $response->assertSee('Slip milik Bambang');
        $response->assertDontSee('Slip rahasia Siti');
        $response->assertDontSee('Edit SOP Penggajian Pegawai');
    }

    public function test_regular_user_cannot_access_sop_penggajian(): void
    {
        $user = $this->createUser('user');
        $this->actingAs($user);

        $response = $this->get(route('admin.sop-penggajian'));
        $response->assertRedirect('/');
    }

    public function test_pegawai_admin_cannot_update_sop_penggajian(): void
    {
        $pegawai = $this->createUser('admin');
        $this->actingAs($pegawai);

        $response = $this->put(route('admin.sop-penggajian.update'), [
            'judul' => 'SOP Diubah Pegawai',
            'aturan_absensi' => 'Test',
            'aturan_komponen_gaji' => 'Test',
            'aturan_potongan' => 'Test',
            'jadwal_pembayaran' => 'Test',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseCount('sop_penggajians', 0);
    }

    public function test_superadmin_can_update_sop_penggajian_and_pegawai_sees_changes(): void
    {
        $superadmin = $this->createUser('superadmin');
        $pegawai = $this->createUser('admin');

        $this->actingAs($superadmin);

        $response = $this->put(route('admin.sop-penggajian.update'), [
            'judul' => 'SOP Penggajian Terbaru 2026',
            'aturan_absensi' => 'Wajib tap RFID masuk dan pulang.',
            'aturan_komponen_gaji' => 'Gaji pokok + tunjangan + insentif shift.',
            'aturan_potongan' => 'Alpha dipotong sesuai tarif potongan masing-masing.',
            'jadwal_pembayaran' => 'Dibayarkan setiap tanggal 1.',
            'catatan_tambahan' => 'Hubungi owner jika ada kendala.',
        ]);

        $response->assertRedirect(route('admin.sop-penggajian'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('sop_penggajians', [
            'judul' => 'SOP Penggajian Terbaru 2026',
            'updated_by' => $superadmin->id,
        ]);

        $this->actingAs($pegawai);
        $pegawaiView = $this->get(route('admin.sop-penggajian'));
        $pegawaiView->assertStatus(200);
        $pegawaiView->assertSee('SOP Penggajian Terbaru 2026');
        $pegawaiView->assertSee('Dibayarkan setiap tanggal 1.');
        $pegawaiView->assertSee('Hubungi owner jika ada kendala.');
    }

    public function test_pegawai_dashboard_and_shift_pages_link_to_sop_penggajian(): void
    {
        $pegawai = $this->createUser('admin');
        $this->actingAs($pegawai);

        $dashboard = $this->get('/admin/dashboard');
        $dashboard->assertStatus(200);
        $dashboard->assertSee(route('admin.sop-penggajian'));

        $shift = $this->get(route('admin.shift'));
        $shift->assertStatus(200);
        $shift->assertSee(route('admin.sop-penggajian'));
    }
}
