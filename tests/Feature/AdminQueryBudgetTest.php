<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAdminTestDatabase;
use Tests\TestCase;

/**
 * Every admin page renders the sidebar with dozens of permission checks, and
 * every open admin tab polls the game counts. Both must stay a small, fixed
 * number of queries or the whole panel slows down.
 */
class AdminQueryBudgetTest extends TestCase
{
    use BuildsAdminTestDatabase;

    private const SIDEBAR_MODULES = [
        'all_users', 'app_setting', 'complete_challenge', 'complete_challenges', 'deposit_history', 'deposit-requests',
        'dispute_games', 'faqs', 'game_commission_slot', 'game_credit_and_debit', 'game_ledger',
        'kyc_complete_users', 'kyc_pending_users', 'live_challenges', 'members', 'modules', 'notifications',
        'pages', 'pending_challenges', 'refer_commissions', 'report', 'report_and_export', 'roles', 'sliders',
        'uncomplete_cancel_games', 'uncomplete_challenge', 'uncomplete_challenges', 'uncomplete_games',
        'user_commissions', 'win_credit_and_debit', 'win_to_game_cashbacks', 'withdrawal', 'zero_balance_users',
    ];

    private int $queries = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.api_key' => 'query-budget-test-key',
            'database.connections.mysql.database' => 'laravel_kyc_test',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $this->prepareSchema();
        $this->grantEveryModule();
        Cache::flush();

        DB::listen(function () {
            $this->queries++;
        });
    }

    protected function tearDown(): void
    {
        config(['database.connections.mysql.database' => env('DB_DATABASE', 'laravel')]);
        DB::purge('mysql');
        Cache::flush();

        parent::tearDown();
    }

    public function test_an_admin_page_does_not_query_permissions_per_check(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');

        $queries = $this->queriesFor(fn () => $this->get('/admin/transactions?filter=pending-withdrawals')
            ->assertOk()
            ->assertSee('Pending Challenge'));

        $this->assertLessThanOrEqual(20, $queries, "Admin page ran {$queries} queries");
    }

    public function test_game_count_polling_is_shared_between_admin_tabs(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');

        $first = $this->queriesFor(fn () => $this->getJson('/admin/game-challenge-lobby-counts')
            ->assertOk()
            ->assertJsonPath('counts.pending_challenges', 0));
        $second = $this->queriesFor(fn () => $this->getJson('/admin/game-challenge-lobby-counts')->assertOk());

        $this->assertLessThanOrEqual(10, $first, "First count poll ran {$first} queries");
        $this->assertLessThanOrEqual(2, $second, "Repeat count poll ran {$second} queries");
    }

    private function queriesFor(callable $request): int
    {
        $before = $this->queries;
        $request();

        return $this->queries - $before;
    }

    private function grantEveryModule(): void
    {
        $known = DB::table('modules')->pluck('module_code')->all();
        $nextId = (int) DB::table('modules')->max('id') + 1;

        foreach (self::SIDEBAR_MODULES as $code) {
            if (in_array($code, $known, true)) {
                continue;
            }
            DB::table('modules')->insert(['id' => $nextId, 'module_name' => $code, 'module_code' => $code, 'status' => 1]);
            DB::table('role_rights')->insert([
                'role_id' => 1, 'module_id' => $nextId, 'rr_create' => 1, 'rr_edit' => 1, 'rr_delete' => 1, 'rr_view' => 1,
            ]);
            $nextId++;
        }
    }
}
