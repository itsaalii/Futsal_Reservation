<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_login_form()
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function test_admin_can_view_admin_login_form()
    {
        $response = $this->get('/admin/login');
        $response->assertStatus(200);
        $response->assertSee('Login Admin / Superadmin');
    }

    public function test_user_can_view_register_form()
    {
        $response = $this->get('/register');
        $response->assertStatus(200);
    }

    public function test_user_can_register()
    {
        $response = $this->post('/proses-register', [
            'nama' => 'Test User',
            'no_hp' => '081234567890',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/login');
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'role' => 'user',
        ]);
    }

    public function test_user_can_login_on_user_portal()
    {
        $user = User::factory()->create([
            'password' => bcrypt($password = 'password123'),
            'role' => 'user',
        ]);

        $response = $this->post('/proses-login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertRedirect('/reservasi');
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_and_superadmin_cannot_login_on_user_portal()
    {
        $admin = User::factory()->create([
            'password' => bcrypt($password = 'password123'),
            'role' => 'admin',
        ]);

        $response = $this->post('/proses-login', [
            'email' => $admin->email,
            'password' => $password,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $superadmin = User::factory()->create([
            'password' => bcrypt($password),
            'role' => 'superadmin',
        ]);

        $responseSuper = $this->post('/proses-login', [
            'email' => $superadmin->email,
            'password' => $password,
        ]);

        $responseSuper->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_and_superadmin_can_login_on_admin_portal()
    {
        $admin = User::factory()->create([
            'password' => bcrypt($password = 'password123'),
            'role' => 'admin',
        ]);

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => $password,
        ]);

        $response->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($admin);

        $this->post('/logout')->assertRedirect('/admin/login');
        $this->assertGuest();

        $superadmin = User::factory()->create([
            'password' => bcrypt($password),
            'role' => 'superadmin',
        ]);

        $responseSuper = $this->post('/admin/login', [
            'email' => $superadmin->email,
            'password' => $password,
        ]);

        $responseSuper->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($superadmin);
    }

    public function test_regular_user_cannot_login_on_admin_portal()
    {
        $user = User::factory()->create([
            'password' => bcrypt($password = 'password123'),
            'role' => 'user',
        ]);

        $response = $this->post('/admin/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_unauthenticated_access_to_admin_redirects_to_admin_login()
    {
        $response = $this->get('/admin/dashboard');
        $response->assertRedirect('/admin/login');
    }
}
