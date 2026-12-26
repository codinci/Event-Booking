<?php

namespace Tests\Feature;

use App\Jobs\WorkerHeartbeat;
use App\Models\ErrorReport;
use App\Models\User;
use App\Operations\Health;
use App\Operations\Redactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_reports_what_is_down_without_saying_why(): void
    {
        $this->get('/up')->assertOk();
        $this->getJson('/ready')->assertOk()->assertExactJson(['status' => 'ready', 'checks' => ['database' => 'ok', 'cache' => 'ok']])
            ->assertCookieMissing(config('session.cookie'));

        $working = config('database.default');
        config(['database.connections.broken' => ['driver' => 'sqlite', 'database' => '/missing/private-name.sqlite'], 'database.default' => 'broken']);
        $this->getJson('/ready')->assertStatus(503)->assertJsonPath('checks.database', 'failed')
            ->assertJsonPath('checks.cache', 'ok')->assertDontSee('private-name');
        // Put it back, or the test database can't be cleaned up.
        config(['database.default' => $working]);
    }

    public function test_a_silent_scheduler_or_worker_is_noticed(): void
    {
        config(['queue.default' => 'database']);
        $this->artisan('ops:status')->expectsOutputToContain('Never seen')->assertExitCode(1);

        $this->artisan('schedule:test', ['--name' => 'heartbeat'])->assertSuccessful();
        // The scheduler is fine now, but nothing is working through the queue.
        $this->assertSame(['worker'], $this->failing());
        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
        $this->assertSame([], $this->failing());
        $this->artisan('ops:status')->assertExitCode(0);

        $this->travel(4)->minutes();
        $this->assertSame(['scheduler', 'worker'], $this->failing());
    }

    public function test_heartbeats_do_not_pile_up_while_the_worker_is_down(): void
    {
        config(['queue.default' => 'database']);

        WorkerHeartbeat::dispatch();
        WorkerHeartbeat::dispatch();

        $this->assertSame(1, Queue::size());
    }

    public function test_repeated_errors_are_counted_and_have_no_personal_data(): void
    {
        Route::get('/broken', fn () => throw new RuntimeException('Could not text +254712345678 or jane@example.com'));

        $this->get('/broken')->assertStatus(500);
        $id = $this->get('/broken')->assertStatus(500)->headers->get('X-Request-Id');

        $error = ErrorReport::sole();
        $this->assertSame(2, $error->occurrences);
        $this->assertSame('Could not text [phone] or [email]', $error->message);
        $this->assertStringContainsString('tests/Feature/OperationsTest.php', $error->place);
        $this->assertSame($id, $error->last_request_id);
    }

    public function test_query_errors_are_saved_without_their_values(): void
    {
        $user = User::factory()->create(['email' => 'taken@example.com', 'name' => 'Very Private']);
        Route::get('/duplicate', fn () => User::factory()->create(['email' => $user->email, 'name' => 'Very Private']));

        $this->get('/duplicate')->assertStatus(500);

        $error = ErrorReport::sole();
        $this->assertStringContainsString('insert into', $error->message);
        $this->assertStringNotContainsString('taken@example.com', $error->message);
        $this->assertStringNotContainsString('Very Private', $error->message);
    }

    public function test_admins_see_errors_and_a_resolved_one_returns_if_it_happens_again(): void
    {
        $admin = User::factory()->admin()->create();
        $throw = fn () => report(new RuntimeException('Boom'));
        $throw();

        $this->actingAs(User::factory()->organizer()->create())->get(route('admin.system.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.system.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/System')->has('errors', 1)->where('errors.0.message', 'Boom'));

        $this->post(route('admin.system.errors.resolve', ErrorReport::sole()))->assertRedirect();
        $this->get(route('admin.system.index'))->assertInertia(fn (Assert $page) => $page->has('errors', 0));

        $throw();
        $this->get(route('admin.system.index'))->assertInertia(fn (Assert $page) => $page->has('errors', 1)->where('errors.0.occurrences', 2));
    }

    public function test_a_broken_error_table_never_hides_the_first_problem(): void
    {
        Schema::drop('error_reports');
        Route::get('/broken', fn () => throw new RuntimeException('First'));

        $this->get('/broken')->assertStatus(500);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('secrets')]
    public function test_logs_are_redacted(string $secret, string $text): void
    {
        $this->assertStringNotContainsString($secret, Redactor::text($text));
    }

    /** @return array<string, array{string, string}> */
    public static function secrets(): array
    {
        return [
            'ticket' => ['abcDEF_123-xyz', 'Scan of GTR1.abcDEF_123-xyz failed'],
            'bearer' => ['eyJhbGciOi', 'Authorization: Bearer eyJhbGciOi.abc'],
            'connection string' => ['hunter2', 'mysql://root:hunter2@db/gather'],
            'query parameter' => ['hunter2', '/callback?token=hunter2&x=1'],
            'json' => ['hunter2', '{"password":"hunter2"}'],
            'email' => ['jane@example.com', 'Sent to jane@example.com.'],
            'local phone' => ['0712345678', 'Paid by 0712345678'],
            'international phone' => ['254712345678', 'Paid by 254712345678'],
        ];
    }

    public function test_the_json_log_has_the_request_id_and_nothing_private(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'gather-log');
        config(['logging.default' => 'json', 'logging.channels.json.handler_with.stream' => $file]);
        Route::get('/logs', function () {
            Log::warning('Payment for jane@example.com', ['phone' => '+254712345678', 'nested' => ['api_key' => 'hunter2'], 'booking' => 7]);
            report(new RuntimeException('Token GTR1.secretsecret'));
        });

        $id = $this->get('/logs')->headers->get('X-Request-Id');
        $log = (string) file_get_contents($file);
        Log::forgetChannel('json');
        @unlink($file);

        $lines = array_map(fn (string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), explode("\n", trim($log)));
        $this->assertCount(2, $lines);
        $this->assertSame($id, $lines[0]['extra']['request_id']);
        $this->assertSame(7, $lines[0]['context']['booking']);
        $this->assertSame(RuntimeException::class, $lines[1]['context']['exception']['class']);
        foreach (['jane@', '254712345678', 'hunter2', 'secretsecret'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_every_response_has_security_headers(): void
    {
        $response = $this->withHeader('X-Request-Id', 'forged')->get('/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->assertNotSame('forged', $response->headers->get('X-Request-Id'));
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    /** @return list<string> */
    private function failing(): array
    {
        return array_values(array_column(array_filter(app(Health::class)->all(), fn (array $check) => ! $check['ok']), 'name'));
    }
}
