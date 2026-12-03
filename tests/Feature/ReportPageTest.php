<?php

namespace Tests\Feature;

use App\Models\User;
use Elhasany\ReadinessKit\Services\ReadinessRunner;
use Elhasany\ReadinessKit\Services\ResultStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\FailingCheck;
use Tests\Support\PassingCheck;
use Tests\Support\WarningCheck;
use Tests\TestCase;

class ReportPageTest extends TestCase
{
    use RefreshDatabase;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->tmp = sys_get_temp_dir().'/readiness-page-'.uniqid();
        File::makeDirectory($this->tmp);
        config(['readiness.store.path' => $this->tmp.'/last.json', 'app.debug' => false]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    public function test_it_shows_an_empty_state_before_any_check_has_run(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('No check has been run yet')
            ->assertSee('php artisan prod:check');
    }

    public function test_it_shows_the_last_stored_score_and_every_check_with_its_fix_hint(): void
    {
        config(['readiness.checks' => [PassingCheck::class, WarningCheck::class, FailingCheck::class]]);
        app(ResultStore::class)->save(app(ReadinessRunner::class)->run());

        $this->get('/')
            ->assertOk()
            ->assertSee('50')
            ->assertSee('grade D')
            ->assertSeeInOrder(['Stub pass', 'Stub warn', 'Stub fail'])
            ->assertSee('Do the better thing.')
            ->assertSee('Fix the broken thing.')
            ->assertSee('badge pass', false)
            ->assertSee('badge warn', false)
            ->assertSee('badge fail', false);
    }

    public function test_the_page_is_read_only(): void
    {
        $this->post('/')->assertStatus(405);
        $this->delete('/')->assertStatus(405);
    }

    public function test_it_is_themed_with_the_wordmark_and_credit_line(): void
    {
        $this->get('/')
            ->assertSee('Abdallah Elhasany')
            ->assertSee('عبدالله الحسني');
    }

    public function test_the_report_can_be_restricted_to_signed_in_users(): void
    {
        config(['demo.public_report' => false]);

        $this->get('/')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/')->assertOk();
    }

    public function test_error_pages_use_the_house_theme(): void
    {
        $this->get('/nope')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Abdallah Elhasany')
            ->assertSee('عبدالله الحسني');

        config(['demo.public_report' => false]);
        $this->get('/')->assertForbidden()->assertSee('Not allowed');
    }
}
