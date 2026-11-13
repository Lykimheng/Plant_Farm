<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::forceCreate([
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'password' => 'old-secret',
        ]);
        $this->token = $this->user->createToken('ios-app')->plainTextToken;
    }

    public function test_changing_the_password_needs_a_token(): void
    {
        $this->postJson('/api/change_password_code')->assertUnauthorized();
        $this->postJson('/api/change_password', ['code' => '123456', 'password' => 'new-secret'])->assertUnauthorized();

        $this->assertPasswordIs('old-secret');
    }

    public function test_the_emailed_code_changes_the_password_and_keeps_this_device_signed_in(): void
    {
        $otherDevice = $this->user->createToken('ios-app')->plainTextToken;
        $code = $this->requestCode();

        $this->withToken($this->token)->postJson('/api/change_password', ['code' => $code, 'password' => 'new-secret'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertPasswordIs('new-secret');

        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->getJson('/api/user')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($otherDevice)->getJson('/api/user')->assertUnauthorized();

        // the code only works once
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->postJson('/api/change_password', ['code' => $code, 'password' => 'again-secret'])
            ->assertStatus(422);
        $this->assertPasswordIs('new-secret');
    }

    public function test_a_wrong_code_or_none_requested_changes_nothing(): void
    {
        $this->withToken($this->token)->postJson('/api/change_password', ['code' => '123456', 'password' => 'new-secret'])
            ->assertStatus(422);

        $code = $this->requestCode();

        $this->withToken($this->token)->postJson('/api/change_password', [
            'code' => $code === '000000' ? '111111' : '000000', 'password' => 'new-secret',
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->withToken($this->token)->postJson('/api/change_password', ['code' => $code, 'password' => 'short'])
            ->assertStatus(422);

        $this->assertPasswordIs('old-secret');
    }

    public function test_a_new_password_over_72_bytes_is_refused(): void
    {
        $code = $this->requestCode();

        $this->withToken($this->token)->postJson('/api/change_password', ['code' => $code, 'password' => str_repeat('a', 73)])
            ->assertStatus(422)
            ->assertExactJson(['success' => false, 'message' => 'That password is too long.']);

        $this->withToken($this->token)->postJson('/api/change_password', ['code' => '1234567', 'password' => 'new-secret'])
            ->assertStatus(422);

        $this->assertPasswordIs('old-secret');

        // the code is still good after those refusals
        $this->withToken($this->token)->postJson('/api/change_password', ['code' => $code, 'password' => str_repeat('a', 72)])
            ->assertOk();

        $this->assertPasswordIs(str_repeat('a', 72));
    }

    public function test_the_placeholder_code_stands_in_for_an_emailed_one(): void
    {
        config(['auth.otp_placeholder' => '123456']);

        $this->withToken($this->token)->postJson('/api/change_password_code')->assertOk();
        $this->assertCount(0, $this->sentMail());

        $this->withToken($this->token)->postJson('/api/change_password', ['code' => '654321', 'password' => 'new-secret'])
            ->assertStatus(422);
        $this->withToken($this->token)->postJson('/api/change_password', ['code' => '123456', 'password' => 'new-secret'])
            ->assertOk();

        $this->assertPasswordIs('new-secret');
    }

    public function test_the_placeholder_code_also_resets_a_forgotten_password(): void
    {
        config(['auth.otp_placeholder' => '123456']);

        // still has to be asked for first
        $this->postJson('/api/reset_password', [
            'email' => 'customer@example.test', 'code' => '123456', 'password' => 'new-secret',
        ])->assertStatus(422);

        $this->postJson('/api/forgot_password', ['email' => 'customer@example.test'])->assertOk();
        $this->assertCount(0, $this->sentMail());

        $this->postJson('/api/reset_password', [
            'email' => 'customer@example.test', 'code' => '123456', 'password' => 'new-secret',
        ])->assertOk();

        $this->assertPasswordIs('new-secret');
    }

    public function test_without_the_placeholder_123456_is_just_another_wrong_code(): void
    {
        foreach ([null, ''] as $off) {
            config(['auth.otp_placeholder' => $off]);

            $code = $this->requestCode();

            if ($code !== '123456') {
                $this->withToken($this->token)->postJson('/api/change_password', ['code' => '123456', 'password' => 'new-secret'])
                    ->assertStatus(422);
            }
        }

        $this->assertPasswordIs('old-secret');
        $this->assertCount(2, $this->sentMail());
    }

    private function requestCode(): string
    {
        $this->withToken($this->token)->postJson('/api/change_password_code')->assertOk()->assertJson(['success' => true]);

        preg_match('/\b(\d{6})\b/', $this->sentMail()->last()->getOriginalMessage()->getTextBody(), $match);

        return $match[1];
    }

    private function sentMail()
    {
        return app('mailer')->getSymfonyTransport()->messages();
    }

    private function assertPasswordIs(string $password): void
    {
        $this->assertTrue(Hash::check($password, $this->user->fresh()->password));
    }
}
