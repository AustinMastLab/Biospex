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

use App\Console\Commands\RemoveBotUsersCommand;
use App\Models\Group;
use App\Models\Profile;
use App\Models\User;

/**
 * A user with a profile, created two days ago.
 *
 * @param  array<string, mixed>  $user
 */
function userNamed(string $firstName, string $lastName = '', array $user = []): User
{
    $created = User::factory()->unverified()->create(['created_at' => now()->subDays(2), ...$user]);
    Profile::factory()->for($created)->create(['first_name' => $firstName, 'last_name' => $lastName]);

    return $created;
}

beforeEach(function () {
    $this->bot = userNamed('lYJWvcNlJaURGMWlJmshon');
    $this->unverifiedPerson = userNamed('Maria', 'Lopez');
    $this->singleNamePerson = userNamed('Christopherson');
    $this->verifiedLookalike = userNamed('TSnYZFZOqemFiQrUKLgTwS', '', ['email_verified_at' => now()]);
    $this->groupMember = userNamed('qPtwlTkbaakHwDrCMoUhKTR');
    $this->groupMember->groups()->attach(Group::factory()->create());
    $this->newBot = userNamed('ehfsNXvCsufEryUtXq', '', ['created_at' => now()]);
});

it('only lists the bot accounts by default', function () {
    $users = User::count();

    $this->artisan('app:remove-bot-users')
        ->expectsOutputToContain('1 bot accounts found. Run again with --delete to delete them.')
        ->assertSuccessful();

    expect(User::count())->toBe($users);
});

it('deletes only unverified, groupless, randomly named accounts older than a day', function () {
    $this->artisan('app:remove-bot-users', ['--delete' => true])
        ->expectsOutputToContain('Deleted 1 bot accounts.')
        ->assertSuccessful();

    expect(User::find($this->bot->id))->toBeNull()
        ->and(Profile::where('user_id', $this->bot->id)->exists())->toBeFalse()
        ->and(User::whereKey([
            $this->unverifiedPerson->id, $this->singleNamePerson->id, $this->verifiedLookalike->id, $this->groupMember->id, $this->newBot->id,
        ])->count())->toBe(5);
});

it('tells random letter strings from real names', function (string $name, bool $random) {
    expect(RemoveBotUsersCommand::looksRandom($name))->toBe($random);
})->with([
    ['lYJWvcNlJaURGMWlJmshon', true],
    ['NdiaECBKpbijYRpBpVMmM', true],
    ['Christopherson', false],
    ['Maria Lopez', false],
    ['McDonald', false],
]);
