<?php

/*
 * Copyright (C) 2014 - 2026, Biospex
 * biospex@gmail.com
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Livewire;

use App\Models\Bingo;
use App\Models\BingoUser;
use App\Services\Bingo\BingoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * A player's bingo card (front/bingo/card.blade.php).
 *
 * The card's words live on the server; the browser marks squares instantly (Alpine) and asks claimWin() only when a
 * line looks complete. A win counts, and is announced to the other players, only when the marked squares make a line
 * on this card.
 *
 * Other players' joins and wins reach the card by polling (checkForUpdates, every few seconds): joins are the game's
 * bingo_users rows; a win is kept in the cache only long enough for the other cards to see it (WIN_SECONDS).
 */
class BingoCard extends Component
{
    /**
     * The free centre square (the project logo).
     */
    public const FREE = 'c3';

    /**
     * How long a win stays in the cache for the other cards to pick up; nothing keeps it after that.
     */
    public const WIN_SECONDS = 120;

    #[Locked]
    public int $bingoId;

    #[Locked]
    public string $bingoUuid;

    #[Locked]
    public int $bingoUserId;

    #[Locked]
    public string $bingoUserUuid;

    /**
     * The card: five rows of cell id => [word, definition], cell ids a1..e5 (column letter, row number).
     *
     * @var array<int, array<string, array{0: string, 1: string|null}>>
     */
    #[Locked]
    public array $rows = [];

    /**
     * Counts the cards dealt, so a new card replaces the old one's squares and marks.
     */
    #[Locked]
    public int $deal = 0;

    /**
     * The card ($deal) this player last won on, so one card wins (and is announced) only once.
     */
    #[Locked]
    public ?int $wonDeal = null;

    /**
     * The newest player this card knows of; later players are new pins on the map.
     */
    #[Locked]
    public int $lastPlayerId = 0;

    /**
     * When this card last looked for wins (microtime), so each win is announced once.
     */
    #[Locked]
    public float $checkedAt = 0;

    public function mount(Bingo $bingo, BingoUser $bingoUser): void
    {
        $this->bingoId = $bingo->id;
        $this->bingoUuid = $bingo->uuid;
        $this->bingoUserId = $bingoUser->id;
        $this->bingoUserUuid = $bingoUser->uuid;
        $this->lastPlayerId = (int) BingoUser::where('bingo_id', $bingo->id)->max('id');
        $this->checkedAt = microtime(true);
        $this->newCard();
    }

    /**
     * Deal a new card (after a win, once the winner message closes).
     */
    #[On('bingo-new-card')]
    public function newCard(): void
    {
        $bingo = Bingo::with('words')->findOrFail($this->bingoId);
        $this->rows = app(BingoService::class)->generateBingoCard($bingo)->values()->toArray();
        $this->deal++;
    }

    /**
     * The winning lines: every row, every column and both diagonals, as cell ids.
     *
     * @return array<int, array<int, string>>
     */
    public static function lines(): array
    {
        $columns = ['a', 'b', 'c', 'd', 'e'];
        $numbers = [1, 2, 3, 4, 5];
        $lines = [];

        foreach ($numbers as $number) {
            $lines[] = array_map(fn (string $column) => $column.$number, $columns);
        }

        foreach ($columns as $column) {
            $lines[] = array_map(fn (int $number) => $column.$number, $numbers);
        }

        $lines[] = array_map(fn (int $i) => $columns[$i].$numbers[$i], range(0, 4));
        $lines[] = array_map(fn (int $i) => $columns[$i].$numbers[4 - $i], range(0, 4));

        return $lines;
    }

    /**
     * The browser says the marked squares complete a line. Count the win only if they do on this card.
     *
     * @param  array<int, mixed>  $marked  Cell ids
     */
    public function claimWin(array $marked): void
    {
        $cells = collect($this->rows)->flatMap(fn (array $row) => array_keys($row))->all();
        $marked = array_unique([self::FREE, ...array_intersect(array_map('strval', $marked), $cells)]);

        $won = collect(self::lines())->contains(fn (array $line) => array_diff($line, $marked) === []);

        if (! $won || $this->wonDeal === $this->deal) {
            return;
        }

        $this->wonDeal = $this->deal;
        $this->recordWin(BingoUser::findOrFail($this->bingoUserId));
        $this->dispatch('bingo-won', message: t('You are a winner!! Congratulations!!'));
    }

    /**
     * Polled by the card: announce players who joined, and other players' wins, since the last check.
     */
    #[Renderless]
    public function checkForUpdates(): void
    {
        $players = BingoUser::where('bingo_id', $this->bingoId)
            ->where('id', '>', $this->lastPlayerId)
            ->orderBy('id')
            ->get(['id', 'uuid', 'latitude', 'longitude', 'city']);

        foreach ($players as $player) {
            $this->lastPlayerId = $player->id;
            if ($player->id !== $this->bingoUserId) {
                $this->dispatch('bingo-player-joined', marker: [
                    'uuid' => $player->uuid,
                    'latitude' => (float) $player->latitude,
                    'longitude' => (float) $player->longitude,
                    'city' => $player->city,
                ]);
            }
        }

        $since = $this->checkedAt;
        $this->checkedAt = microtime(true);

        foreach (Cache::get(self::winsKey($this->bingoUuid), []) as $win) {
            if ($win['at'] > $since && $win['uuid'] !== $this->bingoUserUuid) {
                $this->dispatch('bingo-won', message: t('We Have A Winner In %s!!', (string) $win['city']));
            }
        }
    }

    /**
     * Keep the win in the cache for WIN_SECONDS, with the game's other recent wins.
     */
    private function recordWin(BingoUser $winner): void
    {
        $key = self::winsKey($this->bingoUuid);
        $now = microtime(true);
        $wins = array_filter(Cache::get($key, []), fn (array $win) => $win['at'] > $now - self::WIN_SECONDS);
        $wins[] = ['uuid' => $winner->uuid, 'city' => (string) $winner->city, 'at' => $now];

        Cache::put($key, array_values($wins), self::WIN_SECONDS);
    }

    /**
     * The cache key for a game's recent wins.
     */
    public static function winsKey(string $bingoUuid): string
    {
        return 'bingo-wins:'.$bingoUuid;
    }

    public function render(): View
    {
        return view('livewire.bingo-card', [
            'project' => Bingo::with('project')->find($this->bingoId)?->project,
            'lines' => self::lines(),
        ]);
    }
}
