<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\CreatesOrderTables;
use Tests\TestCase;

/** Backoffice → Rapportering: bezoekcijfers van de website. */
class WebsiteVisitsTest extends TestCase
{
    use CreatesOrderTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderTables();
        DB::statement('ALTER TABLE tenants ADD newsletter_url varchar');
        DB::statement('ALTER TABLE tenants ADD newsletter_token text');
        Http::preventStrayRequests();
    }

    private function connect(): void
    {
        DB::table('tenants')->where('id', 1)->update(['newsletter_url' => 'https://site.test/api/nieuwsbrief/playdrive', 'newsletter_token' => encrypt('geheim', false)]);
    }

    private function visits(array $params = [])
    {
        return $this->withSession(['backoffice_auth' => ['user_id' => 1, 'tenant_id' => 1]])
            ->getJson('/api/backoffice/analytics/website-visits?'.http_build_query($params + ['start' => '2026-01-01', 'end' => '2026-12-27']));
    }

    private function day(int $visitors, int $form, int $reservations, array $sources, array $steps = [], array $sites = []): array
    {
        return ['bezoekers' => $visitors, 'paginas' => $visitors * 3, 'formulier' => $form, 'reservaties' => $reservations, 'personen' => $reservations * 8,
            'stappen' => $steps + ['soort' => 0, 'datum' => 0, 'groep' => 0, 'contact' => 0], 'bronnen' => $sources, 'sites' => $sites];
    }

    public function test_totals_months_and_steps(): void
    {
        $this->connect();
        Http::fake(['site.test/*' => Http::response(['sinds' => '2026-10-31', 'stappen_sinds' => '2026-12-02', 'dagen' => [
            '2026-10-31' => $this->day(10, 2, 1, ['google' => 6, 'rechtstreeks' => 4]),
            '2026-12-01' => $this->day(20, 9, 1, ['google' => 5, 'andere' => 5, 'rechtstreeks' => 10], ['soort' => 1], ['mamabaas.be' => 5]),
            '2026-12-02' => $this->day(30, 10, 2, ['andere' => 10, 'rechtstreeks' => 20], ['soort' => 8, 'datum' => 6, 'groep' => 3, 'contact' => 2], ['mamabaas.be' => 3, 'x.be' => 7]),
        ]])]);

        $data = $this->visits(['compare_start' => '2025-01-01', 'compare_end' => '2025-12-27'])->assertOk()->json('data');

        $this->assertSame([60, 21, 4], [$data['primary']['visitors'], $data['primary']['form_visitors'], $data['primary']['reservations']]);
        $this->assertNull($data['comparison']);                                       // de website telde toen nog niet
        $this->assertSame(['rechtstreeks', 'andere', 'google'], array_column($data['sources'], 'key'));
        $this->assertSame([['site' => 'mamabaas.be', 'count' => 8], ['site' => 'x.be', 'count' => 7]], $data['primary']['sites']);
        $this->assertSame([['2026-10', 10], ['2026-12', 50]], array_map(fn ($month) => [$month['month'], $month['visitors']], $data['months']));
        $this->assertSame(['2026-12-02', '2026-12-02'], [$data['funnel']['start'], $data['funnel']['end']]);
        $this->assertSame([10, 8, 6, 3, 2, 2], array_column($data['funnel']['steps'], 'count'));

        $this->visits();                                                              // uit de cache
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://site.test/api/statistieken/playdrive?van=2026-01-01&tot=2026-12-27'
            && $request->hasHeader('Authorization', 'Bearer geheim'));
    }

    public function test_comparison_when_the_website_counted_both_periods(): void
    {
        $this->connect();
        Http::fake(fn (Request $request) => Http::response(['sinds' => '2026-10-31', 'stappen_sinds' => null, 'dagen' => ['2026-11-01' => $this->day(str_contains($request->url(), 'van=2026-12') ? 5 : 3, 0, 0, ['google' => 1])]]));

        $data = $this->visits(['start' => '2026-12-01', 'compare_start' => '2026-11-01', 'compare_end' => '2026-11-27'])->assertOk()->json('data');

        $this->assertSame([5, 3, null], [$data['primary']['visitors'], $data['comparison']['visitors'], $data['funnel']]);
    }

    public function test_every_problem_gets_its_own_status(): void
    {
        $this->assertSame('not_configured', $this->visits()->assertOk()->json('data.status'));

        $this->connect();
        $answers = [
            'refused' => Http::response(['message' => 'Niet toegelaten.'], 401),
            'outdated' => Http::response('<html></html>', 200),
            'unreachable' => fn () => throw new ConnectionException('timeout'),
            'ok' => Http::response(['sinds' => null, 'stappen_sinds' => null, 'dagen' => []]),
        ];
        $answer = null;
        Http::fake(function () use (&$answer) {
            return $answer instanceof \Closure ? $answer() : $answer;
        });
        foreach ($answers as $status => $answer) {                                    // fouten worden niet bewaard
            $this->assertSame($status, $this->visits()->assertOk()->json('data.status'));
        }

        $this->visits(['end' => '2025-01-01'])->assertUnprocessable();
    }

    public function test_requires_login(): void
    {
        $this->getJson('/api/backoffice/analytics/website-visits?start=2026-01-01&end=2026-12-27')->assertUnauthorized();
    }
}
