<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Live, the link in the email opens https://<web app>/backend/... and Vercel passes it on to the API's
// own domain without /backend. These tests make sure the link survives that change of address.
class EmailVerificationLinkTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_URL = 'https://web.example.test/backend';

    private function linkFor(User $user): string
    {
        config(['app.public_api_url' => self::PUBLIC_URL]);

        return (new VerifyEmail)->toMail($user)->actionUrl;
    }

    public function test_the_link_opens_on_the_web_app_and_works_on_the_api_domain(): void
    {
        $user = User::factory()->unverified()->create();
        $link = $this->linkFor($user);

        $this->assertStringStartsWith(self::PUBLIC_URL.'/email/verify/', $link);

        // What Vercel does: same path without /backend, on another domain.
        $forwarded = str_replace(self::PUBLIC_URL, 'https://api.example.test', $link);
        $this->actingAs($user)->get($forwarded)->assertRedirect();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_changed_link_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        $link = str_replace(self::PUBLIC_URL, 'https://api.example.test', $this->linkFor($user));

        $this->actingAs($user)->get($link.'0')->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
