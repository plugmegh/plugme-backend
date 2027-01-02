<?php

namespace Tests\Feature;

use App\Filament\Admin\Auth\SignIn;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Pages\SetUpRequiredMultiFactorAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\UsesWebsiteSession;
use Tests\TestCase;

class AdminSignInTest extends TestCase
{
    use RefreshDatabase, UsesWebsiteSession;

    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private const RECOVERY_CODE = 'abcdefghij-klmnopqrst';

    private User $admin;

    private string $address = '127.0.0.1';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->app->rebinding('request', fn ($app, $request) => $request->server->set('REMOTE_ADDR', $this->address));

        $this->admin = User::factory()->admin()->create([
            'email' => 'admin@example.com',
            'password' => self::PASSWORD,
        ]);
    }

    public function test_an_admin_needs_the_password_and_then_a_code(): void
    {
        $this->setUpApp();

        $page = $this->submitPassword()->assertHasNoErrors()->assertNoRedirect();
        $this->assertGuest('admin');

        $this->submitCode($page, $this->code())->assertHasNoErrors()->assertRedirect('/admin');
        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->assertGuest('web');
    }

    public function test_the_email_can_be_typed_in_capitals(): void
    {
        $this->setUpApp();

        $page = $this->submitPassword(email: 'ADMIN@Example.com');

        $this->submitCode($page, $this->code())->assertRedirect('/admin');
    }

    #[TestWith(['000000'])]
    #[TestWith([''])]
    public function test_a_wrong_code_keeps_the_admin_signed_out(string $code): void
    {
        $this->setUpApp();

        $page = $this->submitCode($this->submitPassword(), $code);

        $page->assertHasErrors('data.multiFactor.app.code')->assertNoRedirect();
        if ($code !== '') {
            $page->assertSee('The code you entered is invalid.');
        }
        $this->assertGuest('admin');
    }

    public function test_a_code_from_a_minute_ago_is_refused(): void
    {
        $this->setUpApp();
        $this->submitCode($this->submitPassword(), $this->code(stepsAhead: -2))->assertHasErrors('data.multiFactor.app.code');

        $this->assertGuest('admin');
    }

    public function test_a_code_works_once(): void
    {
        $this->setUpApp();
        $code = $this->code();
        $this->submitCode($this->submitPassword(), $code)->assertRedirect('/admin');
        Filament::auth()->logout();

        $this->submitCode($this->submitPassword(), $code)->assertHasErrors('data.multiFactor.app.code');

        $this->assertGuest('admin');
    }

    public function test_a_recovery_code_works_once(): void
    {
        $this->setUpApp();
        $this->submitRecoveryCode($this->submitPassword())->assertRedirect('/admin');
        Filament::auth()->logout();

        $this->submitRecoveryCode($this->submitPassword())->assertHasErrors('data.multiFactor.app.recoveryCode');

        $this->assertGuest('admin');
    }

    public function test_an_admin_without_an_app_must_set_it_up_first(): void
    {
        $this->submitPassword()->assertRedirect('/admin');

        $this->get('/admin')->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
        $this->get(Filament::getSetUpRequiredMultiFactorAuthenticationUrl())->assertOk();
    }

    public function test_setting_up_the_app_opens_the_dashboard_and_stores_nothing_readable(): void
    {
        $this->actingAs($this->admin, 'admin');

        $page = Livewire::test(SetUpRequiredMultiFactorAuthentication::class)
            ->mountAction(TestAction::make('setUpAppAuthentication')->schemaComponent('app', schema: 'content'));
        $encrypted = decrypt($page->instance()->mountedActions[0]['arguments']['encrypted']);

        $page->setActionData([
            'code' => app(Google2FA::class)->getCurrentOtp($encrypted['secret']),
            'password' => self::PASSWORD,
        ])->callMountedAction()->assertHasNoActionErrors();

        $row = DB::table('users')->find($this->admin->id);
        $this->assertSame($encrypted['secret'], $this->admin->fresh()->app_authentication_secret);
        $this->assertStringNotContainsString($encrypted['secret'], $row->app_authentication_secret);
        $this->assertStringNotContainsString($encrypted['recoveryCodes'][0], decrypt($row->app_authentication_recovery_codes, false));

        $this->actingAs($this->admin->fresh(), 'admin')->get('/admin')->assertOk();
    }

    public function test_a_normal_user_gets_the_same_answer_as_a_wrong_password(): void
    {
        User::factory()->create(['email' => 'ama@example.com', 'password' => self::PASSWORD]);

        foreach ([['ama@example.com', self::PASSWORD], ['admin@example.com', 'wrong'], ['nobody@example.com', 'wrong']] as [$email, $password]) {
            $this->submitPassword($email, $password)
                ->assertHasErrors('data.email')
                ->assertSee('These credentials do not match our records.');
        }

        $this->assertGuest('admin');
    }

    public function test_a_website_session_never_opens_the_admin_area(): void
    {
        $this->setUpApp();

        $this->signIn($this->admin->email)->assertOk();

        $this->browse('GET', '/admin')->assertRedirect('/admin/login');
        $this->browse('GET', '/api/me')->assertOk()->assertJsonMissing(['is_platform_admin' => true]);
    }

    public function test_an_admin_session_is_not_a_website_session(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->app['auth']->shouldUse('web');

        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_a_person_who_is_no_longer_an_admin_is_shut_out(): void
    {
        $this->setUpApp();
        $this->actingAs($this->admin, 'admin')->get('/admin')->assertOk();

        $this->admin->forceFill(['is_platform_admin' => false])->save();

        $this->get('/admin')->assertForbidden();
    }

    public function test_changing_the_password_ends_an_open_admin_session(): void
    {
        $this->setUpApp();
        $this->actingAs($this->admin, 'admin')->get('/admin')->assertOk();

        $this->admin->update(['password' => 'another-river-lamp-43']);

        $this->actingAs($this->admin->fresh(), 'admin')->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_five_wrong_passwords_lock_the_sign_in(): void
    {
        foreach (range(1, 5) as $try) {
            $this->submitPassword(password: 'wrong')->assertHasErrors('data.email');
        }

        $this->submitPassword()->assertNotified('Too many tries')->assertNoRedirect();
        $this->address = '203.0.113.9';
        $this->submitPassword()->assertRedirect('/admin');
        Filament::auth()->logout();
        $this->address = '127.0.0.1';
        $this->travel(29)->minutes();
        $this->submitPassword()->assertNotified('Too many tries')->assertNoRedirect();

        $this->travel(2)->minutes();
        $this->submitPassword()->assertRedirect('/admin');
    }

    public function test_five_wrong_codes_lock_the_account_from_every_address(): void
    {
        $this->setUpApp();
        $this->failCodes(5);

        $this->signIn($this->admin->email)->assertOk();
        Filament::setCurrentPanel('admin');
        $this->submitCode($this->submitPassword(), $this->code())->assertNotified('Too many tries');
        $this->address = '203.0.113.9';
        $this->submitCode($this->submitPassword(), $this->code())->assertNotified('Too many tries');
        $this->assertGuest('admin');

        $this->travel(31)->minutes();
        $this->submitCode($this->submitPassword(), $this->code())->assertRedirect('/admin');
    }

    public function test_signing_in_clears_the_count_of_wrong_codes(): void
    {
        $this->setUpApp();
        $this->submitCode($this->failCodes(4), $this->code())->assertRedirect('/admin');
        Filament::auth()->logout();
        $this->travel(2)->minutes();

        $this->submitCode($this->failCodes(4), $this->code(stepsAhead: 1))->assertRedirect('/admin');
    }

    public function test_nobody_can_make_themselves_an_admin(): void
    {
        $this->browse('POST', '/api/register', [
            'name' => 'Ama',
            'email' => 'ama@example.com',
            'password' => self::PASSWORD,
            'is_platform_admin' => true,
        ])->assertSuccessful();
        $this->signIn('ama@example.com')->assertOk();
        $this->browse('PATCH', '/api/me', ['name' => 'Ama B', 'is_platform_admin' => true])->assertOk();

        $this->assertFalse(User::firstWhere('email', 'ama@example.com')->is_platform_admin);
    }

    private function setUpApp(): void
    {
        $app = AppAuthentication::make();
        $app->saveSecret($this->admin, self::SECRET);
        $app->saveRecoveryCodes($this->admin, [self::RECOVERY_CODE]);
    }

    /**
     * The code library reads the real clock, so time travel does not change codes.
     */
    private function code(int $stepsAhead = 0): string
    {
        $google = app(Google2FA::class);

        return $google->oathTotp(self::SECRET, $google->getTimestamp() + $stepsAhead);
    }

    private function submitPassword(string $email = 'admin@example.com', string $password = self::PASSWORD): Testable
    {
        return Livewire::test(SignIn::class)
            ->set('data.email', $email)
            ->set('data.password', $password)
            ->call('authenticate');
    }

    private function submitCode(Testable $page, string $code): Testable
    {
        return $page->set('data.multiFactor.app.code', $code)->call('authenticate');
    }

    private function submitRecoveryCode(Testable $page): Testable
    {
        return $page
            ->set('data.multiFactor.app.useRecoveryCode', true)
            ->set('data.multiFactor.app.recoveryCode', self::RECOVERY_CODE)
            ->call('authenticate');
    }

    private function failCodes(int $times): Testable
    {
        $page = $this->submitPassword();

        foreach (range(1, $times) as $try) {
            $this->submitCode($page, '000000')->assertHasErrors('data.multiFactor.app.code');
        }

        return $page;
    }
}
