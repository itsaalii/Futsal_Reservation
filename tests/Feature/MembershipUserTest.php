<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MembershipUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_membership()
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->post('/membership/register', [
            'membership_type' => '150000',
            'bukti_membership' => UploadedFile::fake()->image('member.jpg'),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'membership_status' => 'pending',
        ]);
    }

    public function test_user_can_view_profile()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/profile');
        $response->assertStatus(200);
    }
}
