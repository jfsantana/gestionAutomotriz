<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_links_to_the_password_recovery_form(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('¿Olvidaste tu contraseña?')->assertSee(route('password.request'), false);
        $this->get(route('password.request'))->assertOk()->assertSee(route('password.email'), false);
    }

    public function test_email_link_resets_the_password_once_without_reactivating_the_account(): void
    {
        app()->setLocale('es');
        $user = User::factory()->create([
            'is_active' => false, 'account_status' => 'BLOCKED', 'email_verification_required' => true,
        ]);
        $rememberToken = $user->getRememberToken();
        Notification::fake();

        $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))->assertSessionHas('status')->assertSessionHasNoErrors();

        $token = '';
        $url = '';
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$token, &$url): bool {
            $token = $notification->token;
            $mail = $notification->toMail($user);
            $url = $mail->actionUrl;
            $this->assertSame('Restablece tu contraseña', $mail->subject);
            $this->assertSame(route('password.reset', ['token' => $token, 'email' => $user->email]), $url);

            return true;
        });
        $this->get($url)->assertOk()->assertSee('value="'.$token.'"', false)
            ->assertSee(route('password.update'), false);

        $data = $this->resetData($user, $token);
        $this->post(route('password.update'), $data)->assertRedirect(route('login'))->assertSessionHas('status');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check($data['password'], $fresh->password));
        $this->assertFalse($fresh->is_active);
        $this->assertSame('BLOCKED', $fresh->account_status);
        $this->assertTrue($fresh->email_verification_required);
        $this->assertNotSame($rememberToken, $fresh->getRememberToken());
        $this->assertGuest();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->get(route('login'))->assertSee('Tu contraseña fue restablecida');

        $this->post(route('password.update'), [
            ...$data, 'password' => 'Another-password-123', 'password_confirmation' => 'Another-password-123',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check($data['password'], $user->fresh()->password));
    }

    public function test_unknown_emails_and_recent_requests_have_the_same_public_response(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $message = session('status');
        $this->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', $message);
        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors()->assertSessionHas('status', $message);

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_expired_reset_link_cannot_change_the_password(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $this->post(route('password.update'), $this->resetData($user, $token))->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_reset_token_cannot_be_used_for_a_different_email(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $token = Password::createToken($owner);

        $this->post(route('password.update'), $this->resetData($other, $token))->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $owner->fresh()->password));
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
    }

    public function test_confirmation_is_required_and_reset_credentials_are_not_flashed(): void
    {
        $user = User::factory()->create();
        $data = $this->resetData($user, Password::createToken($user));

        $this->post(route('password.update'), [...$data, 'password_confirmation' => 'not-the-same'])
            ->assertSessionHasErrors('password');

        $this->assertNull(session('_old_input.token'));
        $this->assertNull(session('_old_input.password'));
        $this->assertNull(session('_old_input.password_confirmation'));
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public static function unsupportedBcryptPasswords(): array
    {
        return [
            'long ASCII' => [str_repeat('a', 73)],
            'long UTF-8' => [str_repeat('á', 37)],
            'null byte' => ["valid\0password"],
        ];
    }

    #[DataProvider('unsupportedBcryptPasswords')]
    public function test_unsupported_bcrypt_input_returns_validation_error_instead_of_a_server_error(string $password): void
    {
        config(['hashing.driver' => 'bcrypt']);
        $user = User::factory()->create();
        $data = $this->resetData($user, Password::createToken($user));

        $this->post(route('password.update'), [
            ...$data, 'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_smtp_failure_is_reported_without_logging_sensitive_details(): void
    {
        $user = User::factory()->create();
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('private SMTP details'));
        Log::spy();

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');

        Log::shouldHaveReceived('error')->once()->with('Password recovery email failed', ['error_code' => 'smtp_failed']);
    }

    public function test_log_only_mailer_does_not_pretend_to_send_a_reset_link(): void
    {
        config(['mail.default' => 'log']);
        Notification::fake();

        $this->post(route('password.email'), ['email' => 'recipient@example.test'])->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }

    public function test_reset_link_requests_are_rate_limited(): void
    {
        Notification::fake();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('password.email'), ['email' => 'unknown@example.test'])->assertSessionHasNoErrors();
        }

        $this->post(route('password.email'), ['email' => 'unknown@example.test'])->assertStatus(429);
        Notification::assertNothingSent();
    }

    /** @return array<string, string> */
    private function resetData(User $user, string $token): array
    {
        return [
            'email' => $user->email, 'token' => $token,
            'password' => 'New-password-123', 'password_confirmation' => 'New-password-123',
        ];
    }
}
