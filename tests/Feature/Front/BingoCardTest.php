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

use App\Livewire\BingoCard;
use App\Models\Bingo;
use App\Models\BingoUser;
use App\Models\BingoWord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('s3');

    $this->bingo = Bingo::factory()->create();
    foreach (range(1, 24) as $number) {
        BingoWord::factory()->for($this->bingo)->create(['word' => 'word'.$number, 'definition' => 'definition '.$number]);
    }
    $this->bingoUser = BingoUser::factory()->for($this->bingo)->create();
});

/**
 * The game's wins waiting in the cache for the other cards.
 *
 * @return array<int, array{uuid: string, city: string, at: float}>
 */
function cachedBingoWins(): array
{
    return Cache::get(BingoCard::winsKey(test()->bingo->uuid), []);
}

function bingoCard(): Testable
{
    return Livewire::test(BingoCard::class, ['bingo' => test()->bingo, 'bingoUser' => test()->bingoUser]);
}

it('deals a five by five card of the bingo\'s words with the logo in the centre', function () {
    $card = bingoCard();

    $rows = $card->get('rows');
    expect($rows)->toHaveCount(5)
        ->and(collect($rows)->flatMap(fn (array $row) => array_keys($row))->all())
        ->toBe(['a1', 'b1', 'c1', 'd1', 'e1', 'a2', 'b2', 'c2', 'd2', 'e2', 'a3', 'b3', 'c3', 'd3', 'e3', 'a4', 'b4', 'c4', 'd4', 'e4', 'a5', 'b5', 'c5', 'd5', 'e5']);

    $card->assertSeeHtml('id="a1"')
        ->assertSeeHtml('aria-pressed="false"')
        ->assertDontSeeHtml('id="c3"');
});

it('counts a win when the marked squares make a line, and announces it once per card', function () {
    $card = bingoCard()
        ->call('claimWin', ['a3', 'b3', 'd3', 'e3'])
        ->assertDispatched('bingo-won', message: t('You are a winner!! Congratulations!!'));

    expect(cachedBingoWins())->toHaveCount(1)
        ->and(cachedBingoWins()[0])->toMatchArray(['uuid' => $this->bingoUser->uuid, 'city' => (string) $this->bingoUser->city]);

    $card->call('claimWin', ['a1', 'a2', 'a3', 'a4', 'a5']);
    expect(cachedBingoWins())->toHaveCount(1);
});

it('does not count a claim that makes no line, or that names squares not on the card', function () {
    bingoCard()
        ->call('claimWin', ['a3', 'b3', 'd3'])
        ->call('claimWin', ['a3', 'b3', 'd3', 'z9'])
        ->assertNotDispatched('bingo-won');

    expect(cachedBingoWins())->toBe([]);
});

it('lets a player win again on a new card', function () {
    bingoCard()
        ->call('claimWin', ['c1', 'c2', 'c4', 'c5'])
        ->dispatch('bingo-new-card')
        ->assertSet('deal', 2)
        ->call('claimWin', ['c1', 'c2', 'c4', 'c5']);

    expect(cachedBingoWins())->toHaveCount(2);
});

it('polls every five seconds for other players\' joins and wins', function () {
    bingoCard()->assertSeeHtml('wire:poll.5s="checkForUpdates"');
});

it('adds a pin for each player who joined since the last check, once, and not for this player', function () {
    $card = bingoCard();
    $joined = BingoUser::factory()->for($this->bingo)->create(['latitude' => 30.2, 'longitude' => -97.7, 'city' => 'Austin']);
    BingoUser::factory()->create(); // another game's player

    $card->call('checkForUpdates')
        ->assertDispatched('bingo-player-joined', marker: ['uuid' => (string) $joined->uuid, 'latitude' => 30.2, 'longitude' => -97.7, 'city' => 'Austin'])
        ->assertSet('lastPlayerId', $joined->id);

    $card->call('checkForUpdates')->assertNotDispatched('bingo-player-joined');
});

it('announces another player\'s win once, without adding their pin again, and not this player\'s own', function () {
    $card = bingoCard();
    $winner = BingoUser::factory()->for($this->bingo)->create(['city' => 'Austin']);
    $card->call('checkForUpdates');

    bingoCard()->call('claimWin', ['a3', 'b3', 'd3', 'e3']); // this player's own win, from another tab
    Livewire::test(BingoCard::class, ['bingo' => $this->bingo, 'bingoUser' => $winner])->call('claimWin', ['a3', 'b3', 'd3', 'e3']);

    $card->call('checkForUpdates')
        ->assertDispatched('bingo-won', message: t('We Have A Winner In %s!!', 'Austin'))
        ->assertNotDispatched('bingo-player-joined');
    expect(collect($card->effects['dispatches'] ?? [])->where('name', 'bingo-won'))->toHaveCount(1);

    $card->call('checkForUpdates')->assertNotDispatched('bingo-won');
});

it('keeps a win in the cache only for a short time', function () {
    bingoCard()->call('claimWin', ['a3', 'b3', 'd3', 'e3']);

    $this->travel(BingoCard::WIN_SECONDS + 1)->seconds();

    expect(cachedBingoWins())->toBe([]);
});
