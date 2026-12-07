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

use App\Livewire\WeDigBioProgress;
use App\Mail\ErrorAlert;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

use function Livewire\invade;

beforeEach(function () {
    config([
        'config.error_alerts.enabled' => true,
        'config.error_alerts.to' => 'alerts@example.org',
    ]);
    Mail::fake();
});

/**
 * Post calls to Livewire's update endpoint for a rendered component, the way a bot replays a public page's snapshot.
 *
 * @param  array<int, array{method: string, params: array<int, mixed>}>  $calls
 */
function postLivewireCalls(string $componentClass, array $calls): TestResponse
{
    $snapshot = invade(Livewire::test($componentClass))->lastState->getSnapshot();

    return test()->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => $calls,
        ]],
    ]);
}

it('answers a file-upload probe on a component without uploads with 400 and sends no alert', function () {
    postLivewireCalls(WeDigBioProgress::class, [
        ['method' => '_startUpload', 'params' => ['file', [['name' => 'shell.php', 'size' => 10, 'type' => 'image/png']], false]],
    ])->assertStatus(400);

    Mail::assertNotSent(ErrorAlert::class);
});

it('still emails an alert for other reported errors', function () {
    report(new RuntimeException('Something broke'));

    Mail::assertSent(ErrorAlert::class);
});
