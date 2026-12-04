<?php

declare(strict_types=1);

namespace App\Foundation\Tests;

use App\Foundation\Testing\TestCase;
use App\Foundation\UseCases\Exceptions\ClientAwareException;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;

final class ClientAwareExceptionTest extends TestCase
{
    private function refusing(ClientAwareException $refusal): void
    {
        Route::middleware('web')->post('/_refuse', fn () => throw $refusal);
    }

    #[Test]
    public function when_a_use_case_refuses_then_the_message_is_a_form_error_on_the_previous_page(): void
    {
        $this->refusing(new ClientAwareException('Not approved yet.'));

        $this->from('/admin/members')->post('/_refuse')
            ->assertRedirect('/admin/members')
            ->assertSessionHasErrors(['form' => 'Not approved yet.']);
    }

    #[Test]
    public function when_the_refusal_names_a_field_then_the_error_is_on_that_field(): void
    {
        $this->refusing(new ClientAwareException('Already registered.', 422, ['nic' => 'Already registered.']));

        $this->from('/my-membership')->post('/_refuse')->assertSessionHasErrors(['nic' => 'Already registered.']);
    }

    #[Test]
    public function when_the_refusal_is_forbidden_or_not_found_then_that_is_the_status(): void
    {
        $this->refusing(new ClientAwareException('Not your batch.', 403));
        $this->post('/_refuse')->assertForbidden();

        Route::middleware('web')->post('/_missing', fn () => throw new ClientAwareException('No such member.', 404));
        $this->post('/_missing')->assertNotFound();
    }
}
