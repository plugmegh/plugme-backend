<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesWebsiteSession;
use Tests\TestCase;

class MerchantPanelSignInTest extends TestCase
{
    use RefreshDatabase, UsesWebsiteSession;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_a_signed_in_person_is_refused_while_shops_have_no_members(): void
    {
        $this->signIn($this->user->email)->assertOk();

        $this->browse('GET', '/merchant')->assertForbidden();
    }

    public function test_signing_in_on_the_website_opens_the_dashboard(): void
    {
        $this->letEveryoneIn();
        $this->signIn($this->user->email)->assertOk();

        $this->browse('GET', '/merchant')->assertOk();
        $this->browse('GET', '/api/me')->assertOk();
    }

    public function test_signing_out_on_the_website_closes_the_dashboard(): void
    {
        $this->letEveryoneIn();
        $this->signIn($this->user->email);
        $this->browse('POST', '/api/logout')->assertNoContent();

        $this->browse('GET', '/merchant')->assertRedirect(self::WEBSITE.'/sign-in?next=merchant');
    }

    public function test_signing_out_of_the_dashboard_ends_the_website_session(): void
    {
        $this->letEveryoneIn();
        $this->signIn($this->user->email);

        $this->browse('POST', '/merchant/logout')->assertRedirect(self::WEBSITE);

        $this->browse('GET', '/api/me')->assertUnauthorized();
        $this->browse('GET', '/merchant')->assertRedirect(self::WEBSITE.'/sign-in?next=merchant');
    }

    /**
     * Stands in for shop membership, so the shared session stays tested.
     */
    private function letEveryoneIn(): void
    {
        $member = new class extends User
        {
            protected $table = 'users';

            public function canAccessPanel(Panel $panel): bool
            {
                return true;
            }
        };

        config(['auth.providers.users.model' => $member::class]);
    }
}
