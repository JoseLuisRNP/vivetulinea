<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Meal;
use App\Models\NoCountDay;
use App\Models\User;
use App\Models\Weight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Screens and jobs that must follow the local calendar day, not UTC.
 * 15/03/2026 00:30 in Madrid is still 14/03 in UTC.
 */
class LocalDayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-03-14 23:30:00', 'UTC'));
    }

    public function test_admin_diary_opens_on_the_local_day(): void
    {
        $dietician = User::factory()->create(['role' => 'dietician']);
        $member = User::factory()->create(['dietician_id' => $dietician->id]);

        $this->actingAs($dietician)
            ->withUnencryptedCookie('tz', 'Europe/Madrid')
            ->get(route('filament.admin.resources.users.diary', $member))
            ->assertOk()
            ->assertSee('2026-03-15');
    }

    public function test_admin_diary_weekly_overspend_matches_the_dashboard(): void
    {
        $dietician = User::factory()->create(['role' => 'dietician']);
        $member = User::factory()->create([
            'dietician_id' => $dietician->id,
            'daily_points' => 10,
            'weekly_points' => 20,
            'created_at' => Carbon::parse('2026-03-01'),
        ]);
        Meal::factory()->create(['user_id' => $member->id, 'points' => 14, 'consumed_at' => '2026-03-14 12:00:00']);
        Meal::factory()->create(['user_id' => $member->id, 'points' => 5, 'consumed_at' => '2026-03-13 12:00:00']);
        NoCountDay::factory()->create(['user_id' => $member->id, 'date' => '2026-03-13']);

        $this->actingAs($member)
            ->get(route('dashboard', ['dayActive' => '2026-03-14']))
            ->assertInertia(fn (Assert $page) => $page->where('weekRemainingPoints', 11));

        $this->actingAs($dietician)
            ->get(route('filament.admin.resources.users.diary', ['record' => $member, 'date' => '2026-03-14']))
            ->assertOk()
            ->assertSeeInOrder(['9 puntos', 'de 20 extras consumidos esta semana']);
    }

    public function test_weight_ranges_count_from_the_local_day(): void
    {
        $member = User::factory()->create();
        Weight::create(['user_id' => $member->id, 'value' => 70, 'date' => '2026-02-15']);
        Weight::create(['user_id' => $member->id, 'value' => 71, 'date' => '2026-02-13']);

        $this->actingAs($member)
            ->withUnencryptedCookie('tz', 'Europe/Madrid')
            ->get(route('weights.show', ['range' => '1month']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('weights', 1)
                ->where('weights.0.date', '15/02/2026'));
    }

    public function test_campaign_signup_is_open_through_its_end_date(): void
    {
        $campaign = Campaign::create([
            'name' => 'Primavera',
            'description' => 'Campaña',
            'end_date' => '2026-03-15',
        ]);

        // Campaign members are assigned to user 1, the default dietitian.
        User::factory()->create(['id' => 1, 'role' => 'admin']);

        $this->withUnencryptedCookie('tz', 'Europe/Madrid')
            ->post('/register', ['email' => '600111222', 'referer' => $campaign->slug]);

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => '600111222', 'campaign_id' => $campaign->id]);
    }

    public function test_campaign_end_date_ignores_the_client_timezone(): void
    {
        // 16/03 00:30 in Madrid; a UTC-12 cookie would still say 15/03.
        $this->travelTo(Carbon::parse('2026-03-15 23:30:00', 'UTC'));
        $campaign = Campaign::create([
            'name' => 'Cerrada',
            'description' => 'Campaña',
            'end_date' => '2026-03-15',
        ]);

        $this->withUnencryptedCookie('tz', 'Etc/GMT+12')
            ->post('/register', ['email' => '600111222', 'referer' => $campaign->slug])
            ->assertSessionHasErrors('referer');

        $this->assertGuest();
    }

    public function test_expired_campaign_users_are_deactivated(): void
    {
        $campaign = Campaign::create([
            'name' => 'Invierno',
            'description' => 'Campaña',
            'end_date' => '2026-03-31',
            'free_days' => 3,
        ]);
        User::factory()->create(['id' => 1, 'role' => 'admin']);
        $expired = User::factory()->create([
            'campaign_id' => $campaign->id,
            'dietician_id' => 1,
            'created_at' => now()->subDays(4),
        ]);
        $trial = User::factory()->create([
            'campaign_id' => $campaign->id,
            'dietician_id' => 1,
            'created_at' => now()->subDays(2),
        ]);

        $this->artisan('app:check-expired-campaigns-users')->assertSuccessful();

        $this->assertFalse((bool) $expired->fresh()->is_actived);
        $this->assertTrue((bool) $trial->fresh()->is_actived);
    }

    public function test_scheduled_jobs_run_on_madrid_time(): void
    {
        $events = collect(app(Schedule::class)->events());

        $this->assertNotEmpty($events);
        $events->each(fn ($event) => $this->assertSame('Europe/Madrid', $event->timezone));
    }
}
