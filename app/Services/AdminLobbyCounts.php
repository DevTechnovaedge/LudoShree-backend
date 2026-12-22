<?php

namespace App\Services;

use App\Models\GameChallenge\GameChallenge;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Game list counts for the admin sidebar, using the same filters as the game
 * lists. Every admin page renders them and every open admin tab polls them, so
 * one computed set is shared for a few seconds instead of re-counting the
 * whole game_challenges table per tab. Display only; never moves money.
 */
class AdminLobbyCounts
{
    public const FILTERS = [
        'pending_challenges',
        'live_challenges',
        'complete_challenges',
        'uncomplete_challenges',
        'uncomplete_games',
        'uncomplete_cancel_games',
        'dispute_games',
    ];

    private const CACHE_KEY = 'admin_lobby_counts';

    private const CACHE_SECONDS = 5;

    /**
     * @return array<string, int>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function () {
            $counts = [];
            foreach (self::FILTERS as $filter) {
                $counts[$filter] = $this->query($filter)->count();
            }

            return $counts;
        });
    }

    public function get(string $filter): int
    {
        return (int) ($this->all()[$filter] ?? 0);
    }

    public function query(string $filter): Builder
    {
        $data = GameChallenge::query();

        switch ($filter) {
            case 'pending_challenges':
                $data->where(function ($query) {
                    $query->whereStatus(3)
                        ->where('challenger_status', '!=', 3)
                        ->where('opponent_status', '!=', 3)
                        ->orWhere(function ($sub_query) {
                            $sub_query->whereNull('roomcode');
                            $sub_query->where('status', '!=', 2);
                            $sub_query->where('status', '!=', 3);
                            $sub_query->where('status', '!=', 7);
                            $sub_query->where('status', '!=', 8);
                        });
                });
                break;
            case 'live_challenges':
                $data->whereNotNull('roomcode')->whereStatus(1);
                break;
            case 'uncomplete_challenges':
                $data->where(function ($query) {
                    $query->whereStatus(3)->orWhere('status', 6)->orWhere('status', 7)->orWhere('status', 8);
                });
                break;
            case 'uncomplete_games':
                $data->whereStatus(8);
                break;
            case 'uncomplete_cancel_games':
                $data->whereStatus(2);
                break;
            case 'complete_challenges':
                $data->whereStatus(4);
                break;
            case 'dispute_games':
                $data->whereStatus(5);
                break;
        }

        return $data;
    }
}
