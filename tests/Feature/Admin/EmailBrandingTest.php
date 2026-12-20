<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\LoginLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class EmailBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_email_has_the_name_logo_and_colour_of_the_company(): void
    {
        Setting::write(['company_name' => 'Acme & Sons', 'logo_path' => 'branding/logo.png', 'primary_color' => '#facc15']);

        $email = $this->send();
        $html = (string) $email->getHtmlBody();

        $this->assertSame('Acme & Sons', $email->getFrom()[0]->getName());
        $this->assertStringContainsString('src="'.url('/storage/branding/logo.png').'"', $html);
        $this->assertStringContainsString('alt="Acme &amp; Sons"', $html);
        $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*style="[^"]*background-color: #facc15;[^"]*/', $html);
        $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*style="[^"]*(?<!-)color: #000000;/', $html);
        $this->assertStringContainsString('Acme & Sons', (string) $email->getTextBody());
        $this->assertStringNotContainsString((string) config('app.name'), $html.$email->getTextBody());
    }

    public function test_an_email_without_branding_has_the_name_of_the_app(): void
    {
        $email = $this->send();

        $this->assertSame('Plain App', $email->getFrom()[0]->getName());
        $this->assertStringNotContainsString('<img', (string) $email->getHtmlBody());
        $this->assertStringContainsString('Plain App', (string) $email->getHtmlBody());
    }

    public function test_a_sender_name_set_by_hand_is_kept(): void
    {
        Setting::write(['company_name' => 'Acme']);

        $this->assertSame('Billing desk', $this->send('Billing desk')->getFrom()[0]->getName());
    }

    private function send(string $from = 'Plain App'): Email
    {
        config(['app.name' => 'Plain App', 'mail.from.name' => $from]);
        Mail::forgetMailers();
        User::factory()->create()->notifyNow(new LoginLink('https://example.test/login'));
        $message = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);

        return $message;
    }
}
