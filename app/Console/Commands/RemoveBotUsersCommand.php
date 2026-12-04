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

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lists (and with --delete, deletes) accounts that bots registered with other people's email addresses: never
 * verified, in no group, an empty last name, and a long random-looking display name such as "lYJWvcNlJaURGMWlJmshon".
 * Real people who never verified usually have a normal name, so they aren't matched.
 */
class RemoveBotUsersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:remove-bot-users
                            {--delete : Delete the listed accounts (without it, the accounts are only listed)}
                            {--days=1 : Only accounts created at least this many days ago}';

    /**
     * @var string
     */
    protected $description = 'List, or delete, unverified accounts that bots registered (random-letter names, no group)';

    public function handle(): int
    {
        $bots = $this->botUsers();

        if ($bots->isEmpty()) {
            $this->info('No bot accounts found.');

            return self::SUCCESS;
        }

        $this->table(['Id', 'Created', 'Email domain', 'Name'], $bots->map(fn (User $user) => [
            $user->id,
            $user->created_at,
            Str::after($user->email, '@'),
            $user->profile?->first_name,
        ]));

        if (! $this->option('delete')) {
            $this->info("{$bots->count()} bot accounts found. Run again with --delete to delete them.");

            return self::SUCCESS;
        }

        $bots->each(function (User $user): void {
            DB::transaction(function () use ($user): void {
                $user->profile?->delete();
                $user->delete();
            });
        });
        $this->info("Deleted {$bots->count()} bot accounts.");

        return self::SUCCESS;
    }

    /**
     * Unverified accounts in no group whose profile looks like a bot's.
     *
     * @return Collection<int, User>
     */
    protected function botUsers(): Collection
    {
        return User::query()
            ->with('profile')
            ->whereNull('email_verified_at')
            ->whereDoesntHave('groups')
            ->where('created_at', '<=', now()->subDays((int) $this->option('days')))
            ->whereHas('profile', fn ($query) => $query->where('last_name', ''))
            ->orderBy('id')
            ->get()
            ->filter(fn (User $user) => self::looksRandom((string) $user->profile?->first_name))
            ->values();
    }

    /**
     * A display name of 12 or more letters only, mixing at least three capitals and three lower-case letters.
     */
    public static function looksRandom(string $name): bool
    {
        return preg_match('/^[A-Za-z]{12,}$/', $name) === 1
            && preg_match_all('/[A-Z]/', $name) >= 3
            && preg_match_all('/[a-z]/', $name) >= 3;
    }
}
