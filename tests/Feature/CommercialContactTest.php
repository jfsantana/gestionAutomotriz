<?php

namespace Tests\Feature;

use App\Mail\CommercialContactMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class CommercialContactTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.turnstile.key' => 'configured-public-site-key',
            'services.turnstile.secret' => 'private-test-captcha-secret',
            'services.commercial_contact.email' => 'commercial@example.com',
        ]);
        Http::preventStrayRequests();
    }

    public function test_public_form_includes_csrf_and_captcha_without_exposing_secrets_or_recipient(): void
    {
        $this->get(route('commercial-contact.create'))
            ->assertOk()
            ->assertSee('name="_token"', false)
            ->assertSee('data-sitekey="configured-public-site-key"', false)
            ->assertSee('data-size="compact"', false)
            ->assertDontSee('private-test-captcha-secret')
            ->assertDontSee('commercial@example.com');
        Http::assertNothingSent();
    }

    public function test_authenticated_incomplete_customer_can_contact_without_losing_their_session(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'account_status' => 'INCOMPLETE']);

        $this->actingAs($user)->get(route('commercial-contact.create'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_valid_contact_sends_only_to_the_server_configured_recipient(): void
    {
        Mail::fake();
        $this->acceptCaptcha();
        $data = $this->payload();

        $this->from(route('commercial-contact.create'))->post(route('commercial-contact.store'), [
            ...$data, 'to' => 'attacker@example.com', 'from' => 'forged@example.com',
            'attachments' => ['https://spam.example.com/payload.html'],
        ])->assertRedirect(route('commercial-contact.create'))
            ->assertSessionHas('status')->assertSessionHasNoErrors();

        Mail::assertSentCount(1);
        Mail::assertSent(CommercialContactMail::class, fn ($mail): bool => $mail->hasTo('commercial@example.com')
            && ! $mail->hasTo('attacker@example.com')
            && ! $mail->hasTo($data['email'])
            && $mail->envelope()->replyTo[0]->address === $data['email']
            && $mail->envelope()->from === null
            && $mail->attachments === []
            && $mail->fullName === $data['full_name']
            && $mail->companyName === $data['company_name']);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            && $request['response'] === $data['cf-turnstile-response']);
    }

    public function test_particular_can_contact_without_a_company_name(): void
    {
        Mail::fake();
        $this->acceptCaptcha();
        $data = $this->payload();
        $data['company_name'] = '';

        $this->post(route('commercial-contact.store'), $data)
            ->assertSessionHas('status')->assertSessionHasNoErrors();

        Mail::assertSentCount(1);
        Mail::assertSent(CommercialContactMail::class, fn (CommercialContactMail $mail): bool => $mail->companyName === null
            && $mail->hasTo('commercial@example.com'));
    }

    public function test_missing_captcha_blocks_delivery_before_contacting_cloudflare(): void
    {
        Mail::fake();
        $data = $this->payload();
        unset($data['cf-turnstile-response']);

        $this->post(route('commercial-contact.store'), $data)
            ->assertSessionHasErrors('cf-turnstile-response');

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    #[TestWith([false, 200])]
    #[TestWith(['true', 200])]
    #[TestWith([true, 503])]
    public function test_unsuccessful_captcha_response_cannot_send_email(bool|string $success, int $status): void
    {
        Mail::fake();
        Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => $success], $status)]);

        $this->post(route('commercial-contact.store'), $this->payload())
            ->assertSessionHasErrors('cf-turnstile-response')
            ->assertSessionMissing('_old_input.cf-turnstile-response');

        Mail::assertNothingSent();
        Http::assertSentCount(1);
    }

    #[TestWith(['key', null])]
    #[TestWith(['secret', null])]
    #[TestWith(['key', '1x000000-test-key'])]
    #[TestWith(['secret', '1x000000-test-secret'])]
    public function test_missing_or_test_captcha_keys_fail_closed(string $key, ?string $value): void
    {
        Mail::fake();
        config(["services.turnstile.{$key}" => $value]);

        $this->post(route('commercial-contact.store'), $this->payload())
            ->assertSessionHasErrors('cf-turnstile-response');

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_captcha_connection_failure_blocks_email(): void
    {
        Mail::fake();
        Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection()]);

        $this->post(route('commercial-contact.store'), $this->payload())
            ->assertSessionHasErrors('cf-turnstile-response');

        Mail::assertNothingSent();
        Http::assertSentCount(1);
    }

    #[TestWith(['email', 'not-an-email'])]
    #[TestWith(['phone', 'not-a-phone'])]
    #[TestWith(['full_name', "Name\r\nInjected"])]
    #[TestWith(['company_name', "Com\x00pany"])]
    #[TestWith(['website', 'https://spam.example.com'])]
    public function test_invalid_data_and_honeypot_are_rejected_before_captcha(string $field, string $value): void
    {
        Mail::fake();

        $this->post(route('commercial-contact.store'), [...$this->payload(), $field => $value])
            ->assertSessionHasErrors($field);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_messages_over_two_thousand_characters_are_rejected(): void
    {
        Mail::fake();

        $this->post(route('commercial-contact.store'), [...$this->payload(), 'message' => str_repeat('x', 2001)])
            ->assertSessionHasErrors('message');

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_contact_rate_limit_stops_a_fourth_request(): void
    {
        Mail::fake();
        $this->acceptCaptcha();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->post(route('commercial-contact.store'), [
                ...$this->payload(), 'cf-turnstile-response' => "valid-contact-token-{$attempt}",
            ])->assertSessionHas('status')->assertSessionHasNoErrors();
        }

        $this->post(route('commercial-contact.store'), $this->payload())->assertStatus(429);

        Mail::assertSentCount(3);
        Http::assertSentCount(3);
    }

    public function test_form_rejects_posts_without_csrf_in_a_real_web_environment(): void
    {
        Mail::fake();
        $this->app->detectEnvironment(fn (): string => 'local');

        $this->post(route('commercial-contact.store'), $this->payload())->assertStatus(419);

        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_smtp_failure_shows_an_error_without_logging_payload_or_secrets(): void
    {
        $this->acceptCaptcha();
        Log::spy();
        $pending = Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->once()->andThrow(new TransportException('Private SMTP diagnostic must not be logged'));
        Mail::shouldReceive('to')->once()->with('commercial@example.com')->andReturn($pending);

        $this->post(route('commercial-contact.store'), $this->payload())
            ->assertRedirect(route('commercial-contact.create'))
            ->assertSessionHasErrors('contact')
            ->assertSessionMissing('status')
            ->assertSessionMissing('_old_input.cf-turnstile-response')
            ->assertSessionHas('_old_input.full_name', 'Cliente de demostración');

        Log::shouldHaveReceived('error')->once()->with('Commercial contact delivery failed', ['error_code' => 'smtp_failed']);
    }

    public function test_log_only_mailer_does_not_report_success(): void
    {
        Mail::fake();
        $this->acceptCaptcha();
        config(['mail.default' => 'log']);

        $this->post(route('commercial-contact.store'), $this->payload())
            ->assertSessionHasErrors('contact')->assertSessionMissing('status');

        Mail::assertNothingSent();
    }

    public function test_invalid_server_recipient_blocks_delivery(): void
    {
        Mail::fake();
        $this->acceptCaptcha();
        config(['services.commercial_contact.email' => 'not-an-email']);

        $this->post(route('commercial-contact.store'), $this->payload())
            ->assertSessionHasErrors('contact')->assertSessionMissing('status');

        Mail::assertNothingSent();
    }

    public function test_mail_escapes_untrusted_content(): void
    {
        $mail = new CommercialContactMail(
            '<script>alert(1)</script>', '<img src=x onerror=alert(1)>', 'customer@example.com',
            '+58 412 1234567', '<iframe src="https://spam.example.com"></iframe>',
        );

        $mail->assertSeeInHtml('<script>alert(1)</script>')
            ->assertDontSeeInHtml('<script>', false)
            ->assertDontSeeInHtml('<img src=x', false)
            ->assertDontSeeInHtml('<iframe', false)
            ->assertSeeInText('customer@example.com');
    }

    private function acceptCaptcha(): void
    {
        Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true])]);
    }

    /** @return array<string, string> */
    private function payload(): array
    {
        return [
            'full_name' => 'Cliente de demostración',
            'company_name' => 'Taller de demostración',
            'email' => 'customer@example.com',
            'phone' => '+58 412 1234567',
            'message' => 'Quisiera conocer la plataforma para mi taller.',
            'cf-turnstile-response' => 'valid-contact-token',
        ];
    }
}
