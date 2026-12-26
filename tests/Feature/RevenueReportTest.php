<?php

namespace Tests\Feature;

use App\Enums\WithdrawalStatus;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Payments\BookingCancellations;
use App\Payments\RefundPayouts;
use App\Reports\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesPayments;
use Tests\TestCase;

class RevenueReportTest extends TestCase
{
    use CreatesPayments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_an_organizer_sees_revenue_per_event_for_their_own_events_only(): void
    {
        $organizer = User::factory()->organizer()->create();
        $first = $this->sell('1000.00', $organizer, ['title' => 'First'])->event;
        $this->sellTicketTo($first, '13.00');
        $refunded = $this->sell('99.99', $organizer, ['title' => 'Second', 'ends_at' => now()->addDays(30)]);
        $this->refund($refunded);
        $this->sell('5000.00', event: ['title' => 'Someone else']);

        $this->actingAs($organizer)->get(route('organizer.reports.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Organizer/Reports')
                ->has('events.data', 2)
                ->where('events.data.0.title', 'Second')
                ->where('events.data.0.organizer', 0)
                ->where('events.data.0.refunded', 7900)
                ->where('events.data.0.rounding', 99)
                ->where('events.data.1.payments', 2)
                ->where('events.data.1.organizer', 81040)
                ->where('events.data.1.platform_fee', 20260)
                ->where('totals.gross', 111299))
            ->assertDontSee('Someone else');
    }

    public function test_reports_filter_by_whole_days_of_payment(): void
    {
        $organizer = User::factory()->organizer()->create();
        foreach (['2026-01-01 23:59:59', '2026-01-02 00:00:00', '2026-01-02 23:59:59', '2026-01-03 00:00:00'] as $paidAt) {
            $booking = $this->sell('100.00', $organizer);
            PaymentAttempt::where('booking_id', $booking->id)->update(['paid_at' => $paidAt]);
        }
        $this->actingAs($organizer);

        $dates = ['from' => '2026-01-02', 'to' => '2026-01-02'];
        $this->get(route('organizer.reports.index', $dates))->assertInertia(fn ($page) => $page
            ->where('totals.payments', 2)->where('filters', $dates));
        $this->assertCount(3, $this->rows($this->get(route('organizer.reports.csv', $dates))));

        $this->get(route('organizer.reports.index', ['from' => '2026-01-03', 'to' => '2026-01-02']))->assertSessionHasErrors('to');
        $this->get(route('organizer.reports.index', ['from' => 'yesterday']))->assertSessionHasErrors('from');
    }

    public function test_the_statement_csv_is_scoped_escaped_and_free_of_personal_data(): void
    {
        $organizer = $this->paidOrganizer();
        $booking = $this->sell('13.57', $organizer, ['title' => '=HYPERLINK("https://evil.test","x"), "quoted"']);
        $withdrawal = $this->withdrawal($organizer, 50000, WithdrawalStatus::Completed);
        $other = $this->sell('5000.00', event: ['title' => 'Someone else']);
        $this->withdrawal($other->event->organizer, 70000);

        $response = $this->actingAs($organizer)->get(route('organizer.reports.csv'))->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));

        $rows = $this->rows($response);
        $this->assertCount(4, $rows);
        $this->assertSame('\'=HYPERLINK("https://evil.test","x"), "quoted"', $rows[2][2]);
        $this->assertSame([$booking->reference, 'Earned', '13.57', '2.71', '0.00', '0.00', '0.00', '0.00', '10.86', ''], array_slice($rows[2], 3));
        $this->assertSame([$withdrawal->number(), 'Completed'], array_slice($rows[3], 3, 2));
        $this->assertSame('500.00', $rows[3][12]);

        $content = $response->streamedContent();
        foreach (['Someone else', $booking->user->name, $booking->user->email, '254700000001', '254708374149', $withdrawal->reference] as $hidden) {
            $this->assertStringNotContainsString($hidden, $content);
        }
    }

    public function test_the_statement_downloads_as_a_real_pdf(): void
    {
        $organizer = $this->paidOrganizer();
        $this->sell('1000.00', $organizer, ['title' => '<script>alert(1)</script> & Sons']);
        $this->withdrawal($organizer, 10000);

        $response = $this->actingAs($organizer)->get(route('organizer.reports.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertPdf($response);
        $this->assertPdf($this->actingAs(User::factory()->organizer()->create())->get(route('organizer.reports.pdf')));
    }

    public function test_statement_contents_are_scoped_masked_and_escaped(): void
    {
        $organizer = $this->paidOrganizer();
        $booking = $this->sell('1000.00', $organizer, ['title' => '<b>Bold</b>']);
        $this->withdrawal($organizer, 10000);
        $this->sell(event: ['title' => 'Someone else']);
        $data = [];
        view()->composer('reports.statement', function ($view) use (&$data) {
            $data = $view->getData();
        });

        $this->actingAs($organizer)->get(route('organizer.reports.pdf'))->assertOk();
        $html = view('reports.statement', $data)->render();

        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt;', $html);
        $this->assertStringContainsString('•••• 149', $html);
        foreach (['Someone else', '254708374149', $booking->user->email] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
    }

    public function test_the_commission_report_accounts_for_every_payment(): void
    {
        $this->sell('1000.00', event: ['title' => '@evil']);
        $this->refund($this->sell('13.00'));
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.commission.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Commission')
                ->has('events.data', 2)
                ->where('totals', [
                    'payments' => 2, 'gross' => 101300, 'organizer' => 80000, 'platform_fee' => 20260,
                    'refund_pending' => 0, 'refunded' => 1000, 'rounding' => 40, 'retained' => 0, 'held' => 0,
                ])
                ->where('shortfalls', []));

        $rows = $this->rows($this->get(route('admin.commission.csv')));
        $this->assertCount(3, $rows);
        $this->assertCount(13, $rows[0]);
        $evil = collect($rows)->firstWhere(0, "'@evil");
        $this->assertSame(['1', '1000.00', '800.00', '200.00', '0.00', '0.00', '0.00', '0.00', '0.00'], array_slice($evil, 4));
        $this->assertPdf($this->get(route('admin.commission.pdf')));
    }

    public function test_organizer_shortfalls_are_shown_to_admins(): void
    {
        $organizer = $this->paidOrganizer();
        $this->withdrawal($organizer, 80000, WithdrawalStatus::Completed);
        app(BookingCancellations::class)->cancelEvent($organizer->organizedEvents()->firstOrFail());

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.commission.index'))
            ->assertInertia(fn ($page) => $page->where('shortfalls', [
                ['organizer_id' => $organizer->id, 'name' => $organizer->name, 'amount' => 80000],
            ]));
    }

    public function test_only_admins_can_open_the_commission_report(): void
    {
        $routes = array_map(route(...), ['admin.commission.index', 'admin.commission.csv', 'admin.commission.pdf', 'admin.payouts.index']);

        foreach ($routes as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        foreach ($routes as $url) {
            $this->actingAs(User::factory()->organizer()->create())->get($url)->assertForbidden();
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        }
    }

    public function test_long_statements_say_that_the_pdf_is_shortened(): void
    {
        $data = [
            'period' => 'All time', 'totals' => array_fill_keys(['payments', 'gross', 'organizer', 'platform_fee', 'refund_pending', 'refunded', 'rounding', 'retained', 'held'], 0),
            'events' => collect(), 'eventCount' => Pdf::MAX_ROWS + 1,
        ];

        $this->assertStringContainsString('of '.(Pdf::MAX_ROWS + 1).' events', view('reports.commission', $data)->render());
    }

    private function refund(mixed $booking): void
    {
        app(BookingCancellations::class)->cancelByCustomer($booking);
        $refund = $this->refundFor($booking);
        app(RefundPayouts::class)->approve($refund, User::factory()->admin()->create());
        app(RefundPayouts::class)->send($refund);
    }

    private function assertPdf(TestResponse $response): void
    {
        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertStringContainsString('%%EOF', substr((string) $response->getContent(), -16));
    }

    /** @return list<list<string>> */
    private function rows(TestResponse $response): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, substr($response->streamedContent(), 3));
        rewind($stream);
        $rows = [];
        while ($row = fgetcsv($stream, escape: '')) {
            $rows[] = $row;
        }

        return $rows;
    }
}
