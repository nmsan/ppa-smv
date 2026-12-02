<?php

declare(strict_types=1);

namespace App\IAM\Tests;

use App\Foundation\Testing\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class RegistrationTest extends TestCase
{
    #[Test]
    public function when_signed_out_then_the_sign_up_page_opens(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    #[Test]
    public function when_someone_signs_up_then_they_are_signed_in_and_sent_to_my_membership(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('my-membership', absolute: false));
    }
}
