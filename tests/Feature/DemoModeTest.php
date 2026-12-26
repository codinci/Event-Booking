<?php

namespace Tests\Feature;

use App\Demo\DemoGuard;
use App\Demo\DemoWorkspace;
use App\Http\Middleware\UseDemoWorkspace;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Refund;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Withdrawal;
use App\Payments\OrganizerWallet;
use App\Providers\AppServiceProvider;
use Database\Seeders\DemoWorkspaceSeeder;
use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    private static ?string $template = null;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/gather-demo-test-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->root.'/visitors');
    }

    protected function tearDown(): void
    {
        DB::purge('demo');
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$template !== null) {
            @unlink(self::$template);
            self::$template = null;
        }
    }

    public function test_the_demo_does_not_exist_unless_it_is_switched_on(): void
    {
        $this->assertFalse(config('demo.enabled'));

        $this->get('/demo')->assertNotFound();
        $this->post('/demo/admin')->assertNotFound();
        $this->post('/demo/reset')->assertNotFound();
        $this->assertGuest();
        $this->artisan('demo:prepare')->assertFailed();
        $this->get('/login')->assertOk()->assertHeaderMissing('X-Robots-Tag')
            ->assertInertia(fn (Assert $page) => $page->where('demo', null));
    }

    #[DataProvider('unsafeSettings')]
    public function test_it_refuses_to_start_next_to_anything_real(string $environment, string $setting, mixed $value): void
    {
        $config = new Repository(config()->all());
        $config->set('app.debug', false);
        $config->set($setting, $value);

        try {
            DemoGuard::secure($config, $environment);
            $this->fail('The guard let this through.');
        } catch (RuntimeException $exception) {
            // A credential must not end up in the log.
            $this->assertStringNotContainsString('s3cr3t', $exception->getMessage());
        }

        $this->assertNotSame('demo', $config->get('database.default'));
    }

    /** @return array<string, array{string, string, mixed}> */
    public static function unsafeSettings(): array
    {
        return [
            'production' => ['production', 'app.name', 'Gather'],
            'local' => ['local', 'app.name', 'Gather'],
            'debug pages' => ['demo', 'app.debug', true],
            'M-PESA key' => ['demo', 'payments.daraja.key', 's3cr3t'],
            'M-PESA payouts' => ['demo', 'payments.daraja_b2c.security_credential', 's3cr3t'],
            'SMS key' => ['demo', 'payments.sms.key', 's3cr3t'],
            'database password' => ['demo', 'database.connections.mysql.password', 's3cr3t'],
            'database URL' => ['demo', 'database.connections.mysql.url', 'mysql://root:s3cr3t@db/gather'],
            'Redis password' => ['demo', 'database.redis.default.password', 's3cr3t'],
            'mail password' => ['demo', 'mail.mailers.smtp.password', 's3cr3t'],
            'AWS key' => ['demo', 'services.ses.key', 's3cr3t'],
        ];
    }

    public function test_it_removes_every_way_out(): void
    {
        $this->startDemo();

        $this->assertSame(['demo'], array_keys(config('database.connections')));
        $this->assertSame([], config('database.redis'));
        $this->assertSame(['sync'], array_keys(config('queue.connections')));
        foreach (config('mail.mailers') as $mailer) {
            $this->assertSame('array', $mailer['transport']);
        }
        $this->assertSame('fake', config('payments.payouts.gateway'));
    }

    public function test_the_seeded_story_adds_up(): void
    {
        $this->startDemo();
        $organizer = User::where('email', DemoWorkspaceSeeder::ACCOUNTS['organizer'])->firstOrFail();
        $balance = app(OrganizerWallet::class)->balance($organizer->id);

        $this->assertGreaterThan(0, $balance['available']);
        $this->assertGreaterThan(0, $balance['pending']);
        $this->assertSame(35_000_00, $balance['withdrawn']);
        $this->assertSame(0, $balance['shortfall']);
        $this->assertSame(['awaiting_approval', 'completed'], Refund::orderBy('status')->get()->map(fn (Refund $refund) => $refund->status->value)->all());
        $this->assertSame(2, Withdrawal::where('status', 'completed')->count());
        $this->assertGreaterThan(0, Ticket::whereNotNull('checked_in_at')->count());
        $this->assertSame(0, Booking::where('created_at', '>', now())->count());
        $this->assertSame(0, DB::table('ticket_types')->where('available_quantity', '<', 0)->count());
        // Every person is on a domain that can never receive mail.
        $this->assertSame(0, User::where('email', 'not like', '%@demo.example')->count());
    }

    public function test_one_click_signs_in_as_each_role(): void
    {
        $this->startDemo();

        foreach (['attendee' => '/events', 'organizer' => '/dashboard', 'admin' => '/admin'] as $role => $home) {
            $this->enter($role)->assertRedirect($home);
            $this->assertSame(DemoWorkspaceSeeder::ACCOUNTS[$role], Auth::user()?->email);
            $this->get($home)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertInertia(fn (Assert $page) => $page->where('demo.role', $role)->where('demo.active', true));
        }

        $this->post('/demo/superuser')->assertNotFound();
        // Changing roles keeps the same copy.
        $this->assertCount(1, glob($this->root.'/visitors/*') ?: []);
    }

    public function test_visitors_cannot_see_or_change_each_others_data(): void
    {
        $this->startDemo();
        $event = Event::where('title', 'Nairobi Tech Summit')->firstOrFail();
        $type = $event->ticketTypes()->firstOrFail();
        $before = $type->available_quantity;

        $this->enter('attendee');
        $this->post(route('bookings.store', $event), ['items' => [['ticket_type_id' => $type->id, 'quantity' => 2]]])->assertRedirect();
        $booking = Booking::latest('id')->firstOrFail();
        $this->post(route('bookings.pay', $booking), ['gateway' => 'fake'])->assertRedirect();
        $this->assertSame('paid', $booking->refresh()->payment_status->value);
        $this->get(route('bookings.tickets', $booking))->assertOk();
        $first = app(DemoWorkspace::class)->current();

        // Someone else, with their own copy.
        $this->flushSession();
        $this->defaultCookies = [];
        $this->app['auth']->forgetGuards();
        $this->enter('attendee');
        $this->assertNotSame($first, app(DemoWorkspace::class)->current());
        $this->assertSame($before, $type->fresh()->available_quantity);
        $this->get(route('bookings.show', $booking->id))->assertNotFound();
    }

    public function test_starting_over_brings_everything_back(): void
    {
        $this->startDemo();
        $this->enter('admin');
        $refund = Refund::where('status', 'awaiting_approval')->firstOrFail();
        $this->post(route('admin.refunds.approve', $refund))->assertRedirect();
        // The simulated payout happens when the next page opens.
        $this->get(route('admin.refunds.index'))->assertOk();
        $this->assertSame('completed', $refund->refresh()->status->value);
        $old = app(DemoWorkspace::class)->current();

        $this->remember($this->post('/demo/reset'))->assertRedirect('/demo');

        $this->assertSame('awaiting_approval', $refund->fresh()->status->value);
        $this->assertSame(DemoWorkspaceSeeder::ACCOUNTS['admin'], Auth::user()?->email);
        $this->assertDirectoryDoesNotExist($this->root.'/visitors/'.$old);
    }

    public function test_actions_that_are_not_listed_are_blocked(): void
    {
        $this->startDemo();
        $this->enter('organizer');
        $user = Auth::user();

        $this->from('/dashboard')->patch(route('profile.update'), ['name' => 'Changed', 'email' => 'real@person.test'])->assertRedirect('/dashboard');
        $this->from('/dashboard')->delete(route('profile.destroy'))->assertRedirect('/dashboard');
        $this->from('/dashboard')->post(route('organizer.wallet.phone.store'), ['phone' => '0712345678'])->assertRedirect('/dashboard');
        $this->postJson(route('passkey.store'))->assertForbidden();
        $this->post('/payments/daraja/callback/'.fake()->uuid())->assertRedirect();
        $this->assertSame('Savanna Sessions', $user?->fresh()?->name);
        $this->assertSame(0, DB::table('phone_verifications')->count());

        foreach (['/login', '/register', '/forgot-password', '/settings/profile', '/settings/security'] as $page) {
            $this->get($page)->assertRedirect('/demo');
        }
    }

    public function test_a_visitor_without_a_copy_only_reads(): void
    {
        $this->startDemo();
        $event = Event::where('title', 'Nairobi Tech Summit')->firstOrFail();
        $type = $event->ticketTypes()->firstOrFail();
        $before = md5_file(DemoWorkspace::template());

        $this->get('/')->assertOk();
        $this->get('/events')->assertOk()->assertInertia(fn (Assert $page) => $page->where('demo.active', false));
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertRedirect('/demo');
        $this->assertGuest();

        // Choosing tickets first still works, and they are remembered.
        $this->post(route('bookings.store', $event), ['items' => [['ticket_type_id' => $type->id, 'quantity' => 1]]])->assertRedirect('/login');
        $this->assertSame($before, md5_file(DemoWorkspace::template()));
        $this->enter('attendee')->assertRedirect(route('bookings.create', $event));

        app(DemoWorkspace::class)->useTemplate();
        $this->expectExceptionMessage('readonly');
        User::query()->update(['name' => 'Changed']);
    }

    public function test_an_expired_copy_signs_the_visitor_out(): void
    {
        $this->startDemo();
        $this->enter('organizer');
        app(DemoWorkspace::class)->delete((string) app(DemoWorkspace::class)->current());
        $this->app['auth']->forgetGuards();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->post(route('organizer.wallet.withdrawals.store'), ['amount' => 100])->assertRedirect('/demo');
        $this->assertGuest();
    }

    public function test_old_and_excess_copies_are_deleted(): void
    {
        $this->startDemo();
        config(['demo.max_visitors' => 2]);
        $workspace = app(DemoWorkspace::class);

        $idle = $workspace->create();
        touch($this->root."/visitors/{$idle}/used", time() - 61 * 60);
        $oldest = $workspace->create();
        $this->assertFalse($workspace->exists($idle));
        touch($this->root."/visitors/{$oldest}/used", time() - 120);
        $kept = $workspace->create();
        $newest = $workspace->create();

        $this->assertFalse($workspace->exists($oldest));
        $this->assertTrue($workspace->exists($kept));
        $this->assertTrue($workspace->exists($newest));
        $this->assertFalse($workspace->exists('../template'));
    }

    public function test_one_address_cannot_fill_the_disk(): void
    {
        $this->startDemo();
        config(['demo.new_per_hour' => 2]);

        $this->enter('attendee')->assertRedirect();
        $this->remember($this->post('/demo/reset'))->assertRedirect();
        $this->remember($this->post('/demo/reset'))->assertTooManyRequests();
    }

    public function test_an_old_template_moves_its_dates_forward(): void
    {
        $this->startDemo();
        $event = Event::where('title', 'Nairobi Tech Summit')->firstOrFail();
        File::put($this->root.'/template.made', (string) (time() - 3 * 86400 - 60));
        DB::purge('demo');

        app(DemoWorkspace::class)->useTemplate();

        $this->assertTrue($event->starts_at->addDays(3)->equalTo($event->fresh()->starts_at));
        $this->assertEqualsWithDelta(time() - 60, (int) File::get($this->root.'/template.made'), 5);
    }

    public function test_nothing_can_be_called_over_the_network(): void
    {
        config(['demo.enabled' => true, 'demo.path' => $this->root]);
        (new AppServiceProvider($this->app))->boot();

        $this->expectExceptionMessage('without a matching fake');
        Http::get('https://sandbox.safaricom.co.ke');
    }

    private function startDemo(): void
    {
        config(['demo.enabled' => true, 'demo.path' => $this->root]);
        DemoGuard::secure(config(), 'testing');

        // Building it takes a few seconds, so all the tests share one.
        if (self::$template === null) {
            $this->artisan('demo:prepare')->assertSuccessful();
            self::$template = sys_get_temp_dir().'/gather-demo-template-'.getmypid().'.sqlite';
            File::copy(DemoWorkspace::template(), self::$template);
        }

        File::copy(self::$template, DemoWorkspace::template());
        File::put($this->root.'/template.made', (string) time());
        DB::purge('demo');
    }

    /** @return TestResponse<Response> */
    private function enter(string $role): TestResponse
    {
        return $this->remember($this->post('/demo/'.$role));
    }

    /**
     * Send the demo cookie back on the next request, as a browser would.
     *
     * @param  TestResponse<Response>  $response
     * @return TestResponse<Response>
     */
    private function remember(TestResponse $response): TestResponse
    {
        $cookie = $response->getCookie(UseDemoWorkspace::COOKIE);

        if ($cookie) {
            $this->assertTrue($cookie->isHttpOnly());
            $this->withCookie(UseDemoWorkspace::COOKIE, (string) $cookie->getValue());
        }

        return $response;
    }
}
