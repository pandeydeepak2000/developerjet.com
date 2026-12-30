<?php

namespace Tests\Feature;

use App\Mail\TemplatedMail;
use App\Notifications\CustomerResetPassword;
use App\Providers\AppServiceProvider;
use App\Support\Money;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/**
 * 2026-11-30: customer emails showed "Laravel" / a literal "$" (unexpanded MAIL_FROM_NAME="${APP_NAME}") as the sender,
 * and the password reset email was Laravel's default. Forgot password must work end to end.
 */
class CustomerEmailBrandingTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    public function test_unsafe_sender_names_are_detected(): void
    {
        foreach (['', '  ', 'Laravel', 'laravel', 'Example', '${APP_NAME}', '$APP_NAME'] as $bad) {
            $this->assertFalse(AppServiceProvider::brandSafe($bad), $bad);
        }
        $this->assertTrue(AppServiceProvider::brandSafe('DeveloperJet'));
        $this->assertTrue(AppServiceProvider::brandSafe('DeveloperJet Support'));
    }

    public function test_forgot_password_sends_a_branded_link_and_the_link_resets_the_password(): void
    {
        Notification::fake();
        $user = $this->customer(['email' => 'asha@example.com']);

        $this->post('/forgot-password', ['email' => 'ASHA@example.com'])
            ->assertSessionHas('status', 'If an account exists for that email, a password reset link has been sent.');

        $token = null;
        Notification::assertSentTo($user, CustomerResetPassword::class, function (CustomerResetPassword $n) use ($user, &$token) {
            $token = $n->token;
            $mail = $n->toMail($user);
            $html = (string) $mail->render();
            $this->assertSame('Reset your DeveloperJet password', $mail->subject);
            $this->assertStringContainsString('Hi '.$user->name, $html);
            $this->assertStringNotContainsString('Laravel', $html);
            $this->assertStringNotContainsString('$', strip_tags($html));

            return true;
        });
        Notification::assertNotSentTo($user, ResetPassword::class, fn ($n) => ! $n instanceof CustomerResetPassword);

        $this->get('/reset-password/'.$token.'?email=asha@example.com')->assertOk()->assertSee('value="asha@example.com"', false);
        $this->post('/reset-password', ['token' => $token, 'email' => 'asha@example.com', 'password' => 'New-Secret-45678', 'password_confirmation' => 'New-Secret-45678'])
            ->assertRedirect(route('login'))->assertSessionHas('status', 'Your password has been reset. You can now sign in.');

        $this->post('/login', ['email' => 'asha@example.com', 'password' => 'New-Secret-45678'])->assertRedirect();
        $this->assertAuthenticatedAs($user->fresh());

        // A used token cannot be used again.
        $this->post('/logout');
        $this->post('/reset-password', ['token' => $token, 'email' => 'asha@example.com', 'password' => 'Another-789-xyz', 'password_confirmation' => 'Another-789-xyz'])
            ->assertSessionHasErrors(['email' => 'This reset link is invalid or has expired.']);
    }

    public function test_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', 'If an account exists for that email, a password reset link has been sent.');
        Notification::assertNothingSent();
    }

    public function test_templated_customer_emails_show_rupees_and_no_dollar_sign(): void
    {
        [$subject, $body] = TemplatedMail::renderTemplate('renewal_reminder', [
            'name' => 'Asha', 'invoice' => 'INV-1', 'service' => 'n8n Flow', 'date' => '01 Dec 2026', 'cycle' => 'monthly',
            'amount' => Money::inr(118000), 'url' => 'https://example.com', 'support' => 'support@example.com',
        ]);
        $html = (new TemplatedMail('renewal_reminder', ['amount' => Money::inr(118000)]))->render();

        $this->assertStringContainsString('Amount: ₹1,180', $body);
        $this->assertStringNotContainsString('$', $subject.$body);
        $this->assertStringNotContainsString('$', strip_tags($html));
        $this->assertStringNotContainsString('AmbitionHost', $html);
    }
}
