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

use App\Mail\ContactForm;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * A registration that passes everything but the Turnstile check, with the given token.
 *
 * @return array<string, string>
 */
function botRegistration(?string $token): array
{
    return array_filter([
        'name' => 'lYJWvcNlJaURGMWlJmshon',
        'email' => 'someone.else@example.org',
        'password' => 'Str0ng-Passw0rd!',
        'password_confirmation' => 'Str0ng-Passw0rd!',
        Turnstile::FIELD => $token,
    ]);
}

/**
 * A contact form message with the given Turnstile token.
 *
 * @return array<string, string>
 */
function contactMessage(?string $token): array
{
    return array_filter([
        'name' => 'Pat',
        'email' => 'pat@example.org',
        'message' => 'Hello',
        Turnstile::FIELD => $token,
    ]);
}

it('shows the Turnstile check on the registration and contact forms', function (string $route) {
    $this->get(route($route))
        ->assertOk()
        ->assertSee('class="cf-turnstile', false)
        ->assertSee('data-sitekey="1x00000000000000000000AA"', false)
        ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false);
})->with(['app.get.register', 'front.contact.index']);

it('does not register, or send a verification email, without a passing Turnstile check', function (?string $token) {
    Notification::fake();

    $this->post(route('app.post.register'), botRegistration($token))
        ->assertSessionHasErrors(Turnstile::FIELD);

    expect(User::where('email', 'someone.else@example.org')->exists())->toBeFalse();
    Notification::assertNothingSent();
    $this->assertGuest();
})->with(['no token' => null, 'rejected token' => 'forged-token']);

it('registers with a passing Turnstile check', function () {
    Notification::fake();

    $this->post(route('app.post.register'), botRegistration(TURNSTILE_PASSING_TOKEN))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('verification.notice', absolute: false));

    expect(User::where('email', 'someone.else@example.org')->exists())->toBeTrue();
});

it('fails closed when no Turnstile secret key is configured', function () {
    config(['services.turnstile.secret_key' => null]);

    $this->post(route('app.post.register'), botRegistration(TURNSTILE_PASSING_TOKEN))
        ->assertSessionHasErrors(Turnstile::FIELD);

    expect(User::where('email', 'someone.else@example.org')->exists())->toBeFalse();
});

it('sends a contact message only with a passing Turnstile check', function () {
    Mail::fake();

    $this->post(route('front.contact.create'), contactMessage(null))->assertSessionHasErrors(Turnstile::FIELD);
    $this->post(route('front.contact.create'), contactMessage('forged-token'))->assertSessionHasErrors(Turnstile::FIELD);
    Mail::assertNothingOutgoing();

    $this->post(route('front.contact.create'), contactMessage(TURNSTILE_PASSING_TOKEN))->assertSessionHasNoErrors();
    Mail::assertQueued(ContactForm::class);
});

it('limits registration and contact submissions per visitor, behind Cloudflare', function (string $route) {
    Notification::fake();
    Mail::fake();
    $visitor = ['CF-Connecting-IP' => '203.0.113.7'];

    foreach (range(1, 10) as $attempt) {
        $this->post(route($route), [], $visitor)->assertStatus(302);
    }

    $this->post(route($route), [], $visitor)->assertStatus(429);
    $this->post(route($route), [], ['CF-Connecting-IP' => '203.0.113.8'])->assertStatus(302);
})->with(['app.post.register', 'front.contact.create']);
