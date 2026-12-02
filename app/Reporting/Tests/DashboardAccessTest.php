<?php

declare(strict_types=1);

namespace App\Reporting\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use PHPUnit\Framework\Attributes\Test;

final class DashboardAccessTest extends TestCase
{
    #[Test]
    public function when_a_guest_opens_the_dashboard_then_they_are_sent_to_sign_in(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    #[Test]
    public function when_someone_without_an_office_opens_the_dashboard_then_they_go_to_their_account(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertRedirect(route('my-membership', absolute: false));
    }
}
