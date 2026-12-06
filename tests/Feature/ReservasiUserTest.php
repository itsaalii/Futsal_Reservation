<?php

namespace Tests\Feature;

use App\Models\DefaultShift;
use App\Models\Lapangan;
use App\Models\Reservasi;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReservasiUserTest extends TestCase
{
    use RefreshDatabase;

    private function createOpenLapangan(string $tanggal): Lapangan
    {
        $lapangan = Lapangan::create([
            'nama' => 'Lapangan 1',
            'tipe_lantai' => 'Rumput Sintetis',
            'tarif_siang' => 60000,
            'tarif_malam' => 70000,
            'status' => 'aktif',
        ]);

        $staff = User::factory()->create([
            'role' => 'admin',
            'id_lapangan' => $lapangan->id,
        ]);

        DefaultShift::create([
            'id_user' => $staff->id,
            'id_lapangan' => $lapangan->id,
            'hari' => ShiftService::getHariIndonesia($tanggal),
            'shift' => 'pagi - siang',
        ]);

        return $lapangan;
    }

    public function test_guest_can_view_reservasi_without_account()
    {
        $response = $this->get('/reservasi');
        $response->assertStatus(200);
        $response->assertSee('Booking Tanpa Akun');
    }

    public function test_guest_can_create_reservasi_without_creating_user_account()
    {
        $tanggal = now()->addDay()->format('Y-m-d');
        $lapangan = $this->createOpenLapangan($tanggal);
        $initialUserCount = User::count();

        $response = $this->post('/reservasi', [
            'nama_pemesan' => 'Tamu Sekali Pesan',
            'no_hp_pemesan' => '081234567899',
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'catatan' => 'Main santai',
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $this->assertEquals($initialUserCount, User::count());
        $this->assertDatabaseHas('reservasis', [
            'id_user' => null,
            'nama_pemesan' => 'Tamu Sekali Pesan',
            'no_hp_pemesan' => '081234567899',
            'status' => 'menunggu',
            'total_harga' => 120000,
        ]);
    }

    public function test_user_can_create_reservasi()
    {
        $tanggal = now()->addDay()->format('Y-m-d');
        $lapangan = $this->createOpenLapangan($tanggal);

        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->post('/reservasi', [
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'catatan' => 'Test Booking',
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('reservasis', [
            'id_user' => $user->id,
            'status' => 'menunggu',
        ]);
    }

    public function test_user_can_pay_with_transfer_bank_and_qris_statis()
    {
        Storage::fake('public');
        $tanggal = now()->addDay()->format('Y-m-d');
        $lapangan = $this->createOpenLapangan($tanggal);
        $user = User::factory()->create();
        $this->actingAs($user);

        $r1 = Reservasi::create([
            'kode_booking' => 'JF-TEST-001',
            'id_user' => $user->id,
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'total_harga' => 120000,
            'status' => 'menunggu',
        ]);

        $resTransfer = $this->post("/reservasi/{$r1->id}/bayar", [
            'metode_pembayaran' => 'Transfer Bank',
            'bukti_pembayaran' => UploadedFile::fake()->image('transfer.jpg'),
        ], ['Accept' => 'application/json']);

        $resTransfer->assertStatus(200)->assertJson(['auto_approved' => false]);
        $this->assertDatabaseHas('reservasis', [
            'id' => $r1->id,
            'metode_pembayaran' => 'Transfer Bank',
            'biaya_admin' => 0,
            'total_harga' => 120000,
            'status' => 'pending',
        ]);

        $r2 = Reservasi::create([
            'kode_booking' => 'JF-TEST-002',
            'id_user' => $user->id,
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '13:00',
            'jam_selesai' => '14:00',
            'total_harga' => 60000,
            'status' => 'menunggu',
        ]);

        $resStatis = $this->post("/reservasi/{$r2->id}/bayar", [
            'metode_pembayaran' => 'QRIS Statis',
            'bukti_pembayaran' => UploadedFile::fake()->image('qris_statis.jpg'),
        ], ['Accept' => 'application/json']);

        $resStatis->assertStatus(200)->assertJson(['auto_approved' => false]);
        $this->assertDatabaseHas('reservasis', [
            'id' => $r2->id,
            'metode_pembayaran' => 'QRIS Statis',
            'biaya_admin' => 0,
            'total_harga' => 60000,
            'status' => 'pending',
        ]);
    }

    public function test_qris_dinamis_adds_1000_tax_and_auto_approves_without_proof()
    {
        $tanggal = now()->addDay()->format('Y-m-d');
        $lapangan = $this->createOpenLapangan($tanggal);

        // Guest booking membayar dengan QRIS Dinamis tanpa upload bukti
        $createRes = $this->post('/reservasi', [
            'nama_pemesan' => 'Tamu QRIS Dinamis',
            'no_hp_pemesan' => '081999888777',
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '14:00',
            'jam_selesai' => '16:00',
        ], ['Accept' => 'application/json']);

        $createRes->assertStatus(200);
        $reservasiId = $createRes->json('reservasi.id');

        $payRes = $this->post("/reservasi/{$reservasiId}/bayar", [
            'metode_pembayaran' => 'QRIS Dinamis',
        ], ['Accept' => 'application/json']);

        $payRes->assertStatus(200)->assertJson(['auto_approved' => true]);
        $this->assertDatabaseHas('reservasis', [
            'id' => $reservasiId,
            'metode_pembayaran' => 'QRIS Dinamis',
            'biaya_admin' => 1000,
            'total_harga' => 121000,
            'status' => 'disetujui',
        ]);

        // Guest dapat langsung cetak tiket tanpa login
        $cetakRes = $this->get("/reservasi/{$reservasiId}/cetak");
        $cetakRes->assertStatus(200);
        $cetakRes->assertSee('Tamu QRIS Dinamis');
    }

    public function test_user_history_action_column_has_no_bayar_button()
    {
        $tanggal = now()->addDay()->format('Y-m-d');
        $lapangan = $this->createOpenLapangan($tanggal);
        $user = User::factory()->create();
        $this->actingAs($user);

        Reservasi::create([
            'kode_booking' => 'JF-TEST-003',
            'id_user' => $user->id,
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'total_harga' => 120000,
            'status' => 'menunggu',
        ]);

        $response = $this->get('/reservasi');
        $response->assertStatus(200);
        $response->assertDontSee('btn-bayar-riwayat');
        $response->assertDontSee('Bayar Sekarang</button>', false);
    }

    public function test_user_can_cancel_reservasi()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $reservasi = Reservasi::create([
            'kode_booking' => 'JF-TEST-004',
            'id_user' => $user->id,
            'tanggal' => now()->addDay()->format('Y-m-d'),
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'total_harga' => 200000,
            'status' => 'menunggu',
        ]);

        $response = $this->post("/reservasi/{$reservasi->id}/batal", [], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('reservasis', [
            'id' => $reservasi->id,
            'status' => 'dibatalkan',
        ]);
    }

    public function test_guest_can_lookup_booking_by_kode_and_phone()
    {
        $tanggal = now()->addDay()->format('Y-m-d');
        $lapangan = $this->createOpenLapangan($tanggal);

        $reservasi = Reservasi::create([
            'kode_booking' => 'JF-LOOKUP-01',
            'id_user' => null,
            'nama_pemesan' => 'Tamu Lookup',
            'no_hp_pemesan' => '081234500001',
            'id_lapangan' => $lapangan->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '15:00',
            'jam_selesai' => '16:00',
            'total_harga' => 60000,
            'status' => 'disetujui',
            'metode_pembayaran' => 'QRIS Dinamis',
            'biaya_admin' => 1000,
        ]);

        // Salah nomor HP ditolak
        $failRes = $this->post('/reservasi/cari', [
            'kode_booking' => 'JF-LOOKUP-01',
            'no_hp_pemesan' => '089999999999',
        ]);
        $failRes->assertSessionHas('error');

        // Cocok kode + nomor HP -> masuk ke session & bisa cetak tiket
        $okRes = $this->post('/reservasi/cari', [
            'kode_booking' => 'JF-LOOKUP-01',
            'no_hp_pemesan' => '081234500001',
        ]);
        $okRes->assertRedirect('/reservasi');
        $okRes->assertSessionHas('success');

        $this->get("/reservasi/{$reservasi->id}/cetak")
            ->assertStatus(200)
            ->assertSee('Tamu Lookup');
    }
}
