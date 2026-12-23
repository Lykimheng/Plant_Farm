<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\MakesDeliveries;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use MakesDeliveries, RefreshDatabase;

    private const PAGES = ['admin' => '/admin', 'driver' => '/driver'];

    // the guard each panel signs people in with
    private const GUARDS = ['admin' => 'web', 'driver' => 'driver'];

    public function test_each_panel_only_opens_for_its_own_role(): void
    {
        foreach (['local', 'production'] as $environment) {
            $this->app['env'] = $environment;

            foreach (['customer', 'driver', 'admin'] as $role) {
                $person = $this->person("{$environment} {$role}", $role);

                foreach (self::PAGES as $panel => $page) {
                    // a browser of their own
                    $this->flushSession();
                    $this->app['auth']->forgetGuards();

                    $this->actingAs($person, self::GUARDS[$panel])->get($page)
                        ->assertStatus($role === $panel ? 200 : 403);
                }
            }
        }
    }

    public function test_nobody_gets_in_without_signing_in(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/driver')->assertRedirect('/driver/login');
    }

    public function test_the_sign_in_page_refuses_the_wrong_role(): void
    {
        $driver = $this->person('Dara Sok', 'driver');
        $customer = $this->person('Sopheap Kim');

        foreach ([['admin', $driver], ['admin', $customer], ['driver', $customer]] as [$panel, $person]) {
            Filament::setCurrentPanel($panel);

            Livewire::test(Login::class)
                ->fillForm(['email' => $person->email, 'password' => 'secret123'])
                ->call('authenticate')
                ->assertHasFormErrors(['email']);

            $this->assertGuest(self::GUARDS[$panel]);
        }
    }

    public function test_drivers_and_admins_can_stay_signed_in(): void
    {
        foreach (['admin', 'driver'] as $role) {
            Filament::setCurrentPanel($role);
            $person = $this->person("Test {$role}", $role);

            Livewire::test(Login::class)
                ->fillForm(['email' => $person->email, 'password' => 'secret123', 'remember' => true])
                ->call('authenticate')
                ->assertHasNoFormErrors();

            $this->assertAuthenticatedAs($person, self::GUARDS[$role]);
            $this->assertNotEmpty($person->fresh()->remember_token);
        }
    }

    public function test_a_new_password_signs_a_driver_out_of_a_lost_phone(): void
    {
        $driver = $this->person('Dara Sok', 'driver');
        $this->actingAs($driver, 'driver')->get('/driver')->assertOk();

        // the shop sets a new password from the admin panel
        User::find($driver->id)->update(['password' => 'another-secret']);
        $this->app['auth']->forgetGuards();

        $this->get('/driver')->assertRedirect('/driver/login');
    }

    public function test_taking_the_role_away_closes_the_portal(): void
    {
        $driver = $this->person('Dara Sok', 'driver');
        $this->actingAs($driver, 'driver')->get('/driver')->assertOk();

        $driver->update(['role' => 'customer']);

        $this->get('/driver')->assertForbidden();
    }

    /** With the placeholder code on, knowing a driver's or an admin's email would be enough to get in. */
    public function test_the_placeholder_code_only_resets_customer_passwords(): void
    {
        config(['auth.otp_placeholder' => '123456']);

        foreach (['customer' => true, 'driver' => false, 'admin' => false] as $role => $changes) {
            $person = $this->person("Test {$role}", $role);

            $this->postJson('/api/forgot_password', ['email' => $person->email])->assertOk();
            $this->postJson('/api/reset_password', ['email' => $person->email, 'code' => '123456', 'password' => 'taken-over'])
                ->assertStatus($changes ? 200 : 422);

            $this->assertSame($changes, Hash::check('taken-over', $person->fresh()->password));
        }
    }
}
