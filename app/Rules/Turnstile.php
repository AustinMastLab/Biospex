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

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks a Cloudflare Turnstile token (the form's cf-turnstile-response field) with Cloudflare's siteverify API,
 * using the secret key in config('services.turnstile.secret_key'). Fails closed: no token, no secret key, an error
 * reaching Cloudflare or a rejected token all fail validation.
 */
class Turnstile implements ValidationRule
{
    /**
     * The name of the field the Turnstile widget adds to the form.
     */
    public const FIELD = 'cf-turnstile-response';

    /**
     * Run even when the form sends no token at all, so a missing token fails like a rejected one.
     */
    public bool $implicit = true;

    public function __construct(protected ?string $clientIp = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secret = config('services.turnstile.secret_key');

        if (! is_string($value) || $value === '' || empty($secret)) {
            $fail(t('Please complete the security check.'));

            return;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(config('services.turnstile.url'), array_filter([
                'secret' => $secret,
                'response' => $value,
                'remoteip' => $this->clientIp,
            ]));
        } catch (Throwable $throwable) {
            Log::warning('Turnstile: siteverify could not be reached', ['error' => $throwable->getMessage()]);
            $fail(t('The security check could not be completed. Please try again.'));

            return;
        }

        if ($response->json('success') !== true) {
            $fail(t('The security check failed. Please try again.'));
        }
    }
}
