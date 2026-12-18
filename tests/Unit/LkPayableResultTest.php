<?php

namespace Tests\Unit;

use App\Services\GameChallengeLkApiSubmitResolver;
use App\Services\LkGameApiService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Ludo King payloads that must auto-pay, and the leave/auto-exit cases that must not.
 */
class LkPayableResultTest extends TestCase
{
    private LkGameApiService $lk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lk = new LkGameApiService();
    }

    public function test_finished_exit_with_token_at_55_pays_the_creator(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => true,
            'isAutoExit' => false,
            'isSuspicious' => false,
            'isWinnerTokenOut' => true,
            'winner_id' => 'creator-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 56, 'L2' => 55, 'L3' => 56],
                'player' => ['L0' => 52, 'L1' => 21, 'L2' => -1, 'L3' => 10],
            ],
        ]);

        $this->assertFalse($this->lk->isLeaveWithoutCompletedGame($payload));
        $this->assertTrue($this->lk->isPayableOfficialResult($payload));
        $this->assertSame('challenger', $this->lk->winnerSide($payload));
    }

    public function test_finished_exit_with_token_at_55_pays_the_player(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => true,
            'isAutoExit' => false,
            'isSuspicious' => false,
            'isWinnerTokenOut' => true,
            'winner_id' => 'player-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 10, 'L1' => 20, 'L2' => 30, 'L3' => 40],
                'player' => ['L0' => 56, 'L1' => 56, 'L2' => 56, 'L3' => 55],
            ],
        ]);

        $this->assertTrue($this->lk->isPayableOfficialResult($payload));
        $this->assertSame('opponent', $this->lk->winnerSide($payload));
    }

    public function test_clean_finish_without_exit_still_pays(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => false,
            'isAutoExit' => false,
            'isSuspicious' => false,
            'isWinnerTokenOut' => true,
            'winner_id' => 'player-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 28, 'L2' => 55, 'L3' => 54],
                'player' => ['L0' => 56, 'L1' => 56, 'L2' => 56, 'L3' => 56],
            ],
        ]);

        $this->assertTrue($this->lk->isPayableOfficialResult($payload));
        $this->assertSame('opponent', $this->lk->winnerSide($payload));
    }

    public function test_four_tokens_home_still_pays_when_winner_token_flag_is_missing(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => true,
            'isAutoExit' => false,
            'isWinnerTokenOut' => false,
            'winner_id' => 'creator-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 56, 'L2' => 56, 'L3' => 56],
                'player' => ['L0' => 10, 'L1' => 11, 'L2' => 12, 'L3' => 13],
            ],
        ]);

        $this->assertFalse($this->lk->isLeaveWithoutCompletedGame($payload));
        $this->assertTrue($this->lk->isPayableOfficialResult($payload));
    }

    public function test_exit_without_winner_token_out_stays_with_admin(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => true,
            'isAutoExit' => false,
            'isSuspicious' => false,
            'isWinnerTokenOut' => false,
            'winner_id' => 'creator-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 56, 'L2' => 55, 'L3' => 56],
                'player' => ['L0' => 52, 'L1' => 21, 'L2' => -1, 'L3' => 10],
            ],
        ]);

        $this->assertTrue($this->lk->isLeaveWithoutCompletedGame($payload));
        $this->assertFalse($this->lk->isPayableOfficialResult($payload));
    }

    public function test_auto_exit_finished_game_stays_with_admin(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => false,
            'isAutoExit' => true,
            'isSuspicious' => false,
            'isWinnerTokenOut' => true,
            'winner_id' => 'player-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 6, 'L1' => 56, 'L2' => 56, 'L3' => 56],
                'player' => ['L0' => 54, 'L1' => 55, 'L2' => 56, 'L3' => 56],
            ],
        ]);

        $this->assertTrue($this->lk->isLeaveWithoutCompletedGame($payload));
        $this->assertFalse($this->lk->isPayableOfficialResult($payload));
    }

    public function test_suspicious_exit_stays_with_admin(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => true,
            'isAutoExit' => false,
            'isSuspicious' => true,
            'isWinnerTokenOut' => true,
            'winner_id' => 'creator-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 56, 'L2' => 55, 'L3' => 56],
                'player' => ['L0' => 1, 'L1' => 2, 'L2' => 3, 'L3' => 4],
            ],
        ]);

        $this->assertTrue($this->lk->isLeaveWithoutCompletedGame($payload));
        $this->assertFalse($this->lk->isPayableOfficialResult($payload));
    }

    public function test_three_player_exit_stays_with_admin(): void
    {
        $payload = $this->payload([
            'game_status' => 'Finished',
            'isExit' => true,
            'isAutoExit' => false,
            'threePlayerGame' => true,
            'isWinnerTokenOut' => true,
            'winner_id' => 'creator-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 56, 'L2' => 55, 'L3' => 56],
                'player' => ['L0' => 1, 'L1' => 2, 'L2' => 3, 'L3' => 4],
            ],
        ]);

        $this->assertTrue($this->lk->isLeaveWithoutCompletedGame($payload));
        $this->assertFalse($this->lk->isPayableOfficialResult($payload));
    }

    public function test_destroyed_game_does_not_pay(): void
    {
        $payload = $this->payload([
            'game_status' => 'Destroyed',
            'isExit' => true,
            'isAutoExit' => false,
            'isWinnerTokenOut' => true,
            'winner_id' => 'creator-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 10, 'L1' => 11, 'L2' => 12, 'L3' => 13],
                'player' => ['L0' => 1, 'L1' => 2, 'L2' => 3, 'L3' => 4],
            ],
        ]);

        $this->assertSame('abandoned', $this->lk->officialMatchState($payload));
        $this->assertFalse($this->lk->isPayableOfficialResult($payload));
    }

    public function test_running_game_does_not_pay(): void
    {
        $payload = $this->payload([
            'game_status' => 'Running',
            'isExit' => false,
            'isAutoExit' => false,
            'isWinnerTokenOut' => false,
            'winner_id' => null,
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 56, 'L2' => 55, 'L3' => 50],
                'player' => ['L0' => 52, 'L1' => 19, 'L2' => -1, 'L3' => 10],
            ],
        ]);

        $this->assertFalse($this->lk->isPayableOfficialResult($payload));
    }

    public function test_player_submit_reuses_a_payable_snapshot_and_detects_429(): void
    {
        $resolver = (new ReflectionClass(GameChallengeLkApiSubmitResolver::class))->newInstanceWithoutConstructor();
        $lkProp = (new ReflectionClass($resolver))->getProperty('lk');
        $lkProp->setValue($resolver, $this->lk);

        $finished = $this->payload([
            'game_status' => 'Finished',
            'isExit' => true,
            'isAutoExit' => false,
            'isSuspicious' => false,
            'isWinnerTokenOut' => true,
            'winner_id' => 'creator-1',
            'creator_id' => 'creator-1',
            'player_id' => 'player-1',
            'tokenPositions' => [
                'creator' => ['L0' => 56, 'L1' => 56, 'L2' => 55, 'L3' => 56],
                'player' => ['L0' => 52, 'L1' => 21, 'L2' => -1, 'L3' => 10],
            ],
        ]);
        $snapshot = [
            'raw' => $finished,
            'side' => 'challenger',
            'state' => 'finished',
            'game_id' => '6b2495a733b52388342f257e',
        ];

        $payable = (new ReflectionClass($resolver))->getMethod('payableSnapshot');
        $rateLimited = (new ReflectionClass($resolver))->getMethod('isRateLimitedSnapshot');

        $this->assertSame($snapshot, $payable->invoke($resolver, $snapshot));
        $this->assertFalse($rateLimited->invoke($resolver, $snapshot));

        $limited = [
            'raw' => (object) ['status' => 429, 'msg' => 'Status already fetched, please try again after 3 seconds', 'valid' => false],
            'side' => null,
            'state' => 'unknown',
            'game_id' => '6b23c6a9117ddf2beab957eb',
        ];
        $this->assertTrue($rateLimited->invoke($resolver, $limited));
        $this->assertNull($payable->invoke($resolver, $limited));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function payload(array $overrides): object
    {
        $base = [
            'game_id' => '6b2495a733b52388342f257e',
            'game_mode' => 'classic',
            'threePlayerGame' => false,
        ];

        return json_decode(json_encode(array_merge($base, $overrides)));
    }
}
