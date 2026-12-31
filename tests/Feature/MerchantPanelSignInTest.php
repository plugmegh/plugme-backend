<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesWebsiteSession;
use Tests\TestCase;

class MerchantPanelSignInTest extends TestCase
{
    use RefreshDatabase, UsesWebsiteSession;

    private User $user;

    /**
     * Filament opens panels to every signed-in user only in the local environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.env' => 'local']);
        $this->user = User::factory()->create(['password' => self::PASSWORD]);
    }

    public function test_a_signed_out_visit_goes_to_the_website(): void
    {
        $this->browse('GET', '/merchant')->assertRedirect(self::WEBSITE.'/sign-in?next=merchant');
    }

    public function test_the_dashboard_has_no_sign_in_page(): void
    {
        $this->browse('GET', '/merchant/login')->assertNotFound();
    }

    public function test_signing_in_on_the_website_opens_the_dashboard(): void
    {
        $this->signIn($this->user->email)->assertOk();

        $this->browse('GET', '/merchant')->assertOk();
        $this->browse('GET', '/api/me')->assertOk();
    }

    public function test_signing_out_on_the_website_closes_the_dashboard(): void
    {
        $this->signIn($this->user->email);
        $this->browse('POST', '/api/logout')->assertNoContent();

        $this->browse('GET', '/merchant')->assertRedirect(self::WEBSITE.'/sign-in?next=merchant');
    }

    public function test_signing_out_of_the_dashboard_ends_the_website_session(): void
    {
        $this->signIn($this->user->email);

        $this->browse('POST', '/merchant/logout')->assertRedirect(self::WEBSITE);

        $this->browse('GET', '/api/me')->assertUnauthorized();
        $this->browse('GET', '/merchant')->assertRedirect(self::WEBSITE.'/sign-in?next=merchant');
    }

    public function test_the_admin_panel_keeps_its_own_sign_in_page(): void
    {
        $this->browse('GET', '/admin/login')->assertOk();
        $this->browse('GET', '/admin')->assertRedirect('/admin/login');

        $this->signIn($this->user->email);
        $this->browse('POST', '/admin/logout')->assertRedirect('/admin/login');
    }
}
