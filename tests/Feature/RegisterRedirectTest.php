<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_is_redirected_to_interests_after_registering(): void
    {
        $response = $this->post(route('register'), [
            'nom' => 'Tester',
            'prenom' => 'Casey',
            'email' => '1234567@collegelacite.ca',
            'password' => 'Password12',
            'password_confirmation' => 'Password12',
            'position' => 'etudiant',
        ]);

        $response
            ->assertRedirect(route('interets.index'))
            ->assertSessionHasNoErrors();

        $this->assertAuthenticated();
    }

    /**
     * @dataProvider invalidEmailProvider
     */
    public function test_registration_rejects_emails_that_are_not_student_number_addresses(string $email): void
    {
        $response = $this->post(route('register'), [
            'nom' => 'Tester',
            'prenom' => 'Casey',
            'email' => $email,
            'password' => 'Password12',
            'password_confirmation' => 'Password12',
            'position' => 'etudiant',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public static function invalidEmailProvider(): array
    {
        return [
            'old student domain' => ['casey@edu.cegeptr.qc.ca'],
            'old staff domain' => ['casey@cegeptr.qc.ca'],
            'old domain with number' => ['1234567@cegeptr.qc.ca'],
            'name instead of number' => ['casey@collegelacite.ca'],
            'mixed number and letters' => ['12ab34@collegelacite.ca'],
            'other domain' => ['1234567@gmail.com'],
        ];
    }
}
