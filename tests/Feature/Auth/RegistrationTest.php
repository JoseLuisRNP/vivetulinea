<?php

namespace Tests\Feature\Auth;

use App\Models\Invitation;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_invited_users_can_register_with_their_phone(): void
    {
        $dietician = User::factory()->create(['role' => 'dietician']);
        Invitation::create([
            'name' => 'Test User',
            'email' => '600111222',
            'dietician_id' => $dietician->id,
        ]);

        $response = $this->post('/register', ['email' => '600111222']);

        $this->assertAuthenticated();
        $response->assertRedirect(RouteServiceProvider::HOME);
        $this->assertDatabaseHas('users', [
            'email' => '600111222',
            'name' => 'Test User',
            'dietician_id' => $dietician->id,
        ]);
        $this->assertDatabaseMissing('invitations', ['email' => '600111222']);
    }

    public function test_users_without_invitation_cannot_register(): void
    {
        $response = $this->post('/register', ['email' => '600111222']);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }
}
