<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PresentationControlsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*/provinces' => Http::response([['code' => '0209', 'name' => 'Cagayan']])]);
    }

    public function test_home_sets_security_headers_and_has_an_optional_comparison(): void
    {
        $page = $this->get('/')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("form-action 'self'", $page->headers->get('Content-Security-Policy'));
        $this->assertMatchesRegularExpression('/<select name="compare_city_code"[^>]*>\s*<option/', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/<select name="compare_city_code"[^>]*\brequired\b/', $page->getContent());
    }

    public function test_invalid_input_is_redisplayed_without_rendering_non_scalar_values(): void
    {
        $this->from('/')->post('/plan', ['city_code' => ['020901000'], 'market_date' => ['2026-12-02']])
            ->assertRedirect('/')->assertSessionHasErrors(['city_code', 'market_date']);
        $this->withCookie(config('session.cookie'), $this->app['session.store']->getId())
            ->get('/')->assertOk()->assertSee('Please correct your entries')->assertSee('id="planner-form"', false);
    }

    public function test_planner_rate_limit_returns_a_retry_response(): void
    {
        RateLimiter::for('planner-submit', fn () => Limit::perMinute(2)->by('test'));

        $this->postJson('/plan', [])->assertUnprocessable();
        $this->postJson('/plan', [])->assertUnprocessable();
        $this->post('/plan', [])->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertSee('Too many planner requests');
        Http::assertNothingSent();
    }

    public function test_expired_form_explains_how_to_restart(): void
    {
        $this->app->instance('env', 'production');

        $this->post('/plan')->assertStatus(419)->assertSee('Planner session expired')
            ->assertSee('Open the planner')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/plan')->assertStatus(419)->assertJsonStructure(['message']);
    }

    public function test_unused_private_storage_routes_are_disabled(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.local.upload'));
    }

    public function test_health_requires_the_database_tables_used_by_the_planner(): void
    {
        config(['session.driver' => 'database', 'app.debug' => false]);
        $this->get('/up')->assertStatus(500);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->get('/up')->assertOk();
    }

    public function test_seed_is_repeatable_without_replacing_the_existing_user(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->seed(DatabaseSeeder::class);
        $first = User::where('email', 'test@example.com')->firstOrFail();
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertSame($first->id, User::sole()->id);
        $this->assertSame($first->password, User::sole()->password);
    }
}
