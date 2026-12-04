<?php

namespace Tests\Feature;

use App\Models\Reservasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReservasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_terima_reservasi()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $user = User::factory()->create();
        $reservasi = Reservasi::create([
            'id_user' => $user->id,
            'tanggal' => now()->addDay()->format('Y-m-d'),
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'total_harga' => 200000,
            'status' => 'pending',
        ]);

        $response = $this->post("/admin/reservasi/{$reservasi->id}/terima");

        $response->assertRedirect();
        $this->assertDatabaseHas('reservasis', [
            'id' => $reservasi->id,
            'status' => 'disetujui',
        ]);
    }

    public function test_admin_can_tolak_reservasi()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $user = User::factory()->create();
        $reservasi = Reservasi::create([
            'id_user' => $user->id,
            'tanggal' => now()->addDay()->format('Y-m-d'),
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'total_harga' => 200000,
            'status' => 'pending',
        ]);

        $response = $this->post("/admin/reservasi/{$reservasi->id}/tolak");

        $response->assertRedirect();
        $this->assertDatabaseHas('reservasis', [
            'id' => $reservasi->id,
            'status' => 'dibatalkan',
        ]);
    }

    public function test_admin_can_selesaikan_reservasi()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $user = User::factory()->create();
        $reservasi = Reservasi::create([
            'id_user' => $user->id,
            'tanggal' => now()->subDay()->format('Y-m-d'),
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'total_harga' => 200000,
            'status' => 'disetujui',
        ]);

        $response = $this->post("/admin/reservasi/{$reservasi->id}/selesai");

        $response->assertRedirect();
        $this->assertDatabaseHas('reservasis', [
            'id' => $reservasi->id,
            'status' => 'selesai',
        ]);
    }

    public function test_admin_reservasi_stat_cards_are_ordered_menunggu_pembayaran_then_menunggu_konfirmasi()
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin);

        $response = $this->get('/admin/reservasi');
        $response->assertStatus(200);
        $response->assertSeeInOrder([
            'Menunggu Pembayaran',
            'Menunggu Konfirmasi',
            'Reservasi Disetujui',
            'Selesai Bertanding',
        ]);
    }

    public function test_admin_kasir_can_create_walkin_guest_reservation_without_user_account()
    {
        $tanggal = now()->addDay()->format('Y-m-d');
        $lapangan = \App\Models\Lapangan::create([
            'nama' => 'Lapangan Kasir',
            'tipe_lantai' => 'Vinyl',
            'tarif_siang' => 60000,
            'tarif_malam' => 70000,
            'status' => 'aktif',
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'id_lapangan' => $lapangan->id,
        ]);
        $this->actingAs($admin);

        $initialUsers = User::count();

        $response = $this->post('/admin/reservasi/store', [
            'tipe_pelanggan' => 'tamu',
            'nama_pemesan' => 'Walk-in Futsal FC',
            'no_hp_pemesan' => '081333444555',
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'catatan' => 'Bayar di tempat',
        ]);

        $response->assertRedirect('/admin/reservasi');
        $this->assertEquals($initialUsers, User::count());
        $this->assertDatabaseHas('reservasis', [
            'id_user' => null,
            'nama_pemesan' => 'Walk-in Futsal FC',
            'no_hp_pemesan' => '081333444555',
            'status' => 'disetujui',
            'metode_pembayaran' => 'Cash',
        ]);
    }
}
