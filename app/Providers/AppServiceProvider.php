<?php

/*
 * Copyright (C) 2014 - 2025, Biospex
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

namespace App\Providers;

use App\Models\Event;
use App\Models\Expedition;
use App\Models\Project;
use App\Observers\EventPublicCacheObserver;
use App\Observers\ExpeditionLogoObserver;
use App\Observers\ExpeditionPublicCacheObserver;
use App\Observers\ProjectLogoObserver;
use App\Observers\ProjectPublicCacheObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use MongoDB\Laravel\Eloquent\Model as MongoModel;
use Schema;

/**
 * Application service provider.
 *
 * Configures global application settings, database defaults, Redis events,
 * pagination rendering, and Eloquent model behaviors for development environments.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * Configures database schema defaults, enables Redis events, sets Bootstrap
     * pagination style, and enables strict Eloquent behaviors in non-production
     * environments to prevent lazy loading and missing attribute access.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        Redis::enableEvents();
        Paginator::useBootstrap();

        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        // MongoDB documents (subjects, transcriptions, reconciles) have no fixed fields: a participant can leave a
        // field out and an import can lack a column. A missing field there reads as null, as in production; a column
        // missing from a MySQL query is still an error.
        Model::handleMissingAttributeViolationUsing(function (Model $model, string $key, MissingAttributeException $exception) {
            if ($model instanceof MongoModel) {
                return null;
            }

            throw $exception;
        });

        // Register model observers
        Event::observe(EventPublicCacheObserver::class);
        Expedition::observe([ExpeditionPublicCacheObserver::class, ExpeditionLogoObserver::class]);
        Project::observe([ProjectPublicCacheObserver::class, ProjectLogoObserver::class]);

        // API requests per minute per client IP (throttle:api). WeDigBio Reports pages through the
        // WeDigBio dashboard API in quick bursts when catching up, so keep this generous.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('config.api.rate_limit'))->by($request->ip()));

        // The visitor's address behind Cloudflare (its CF-Connecting-IP header), else the connecting address.
        Request::macro('clientIp', fn (): ?string => $this->header('CF-Connecting-IP') ?: $this->ip());

        // Registration and contact submissions per hour per visitor (throttle:public-forms), so a bot that gets
        // past Turnstile still can't send many verification emails.
        RateLimiter::for('public-forms', fn (Request $request) => Limit::perHour(10)->by($request->clientIp()));
    }

    /**
     * Register any application services.
     *
     * Registers IDE helper service provider in non-production environments
     * to provide enhanced IDE support and autocompletion.
     */
    public function register(): void {}
}
