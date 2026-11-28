<?php

namespace App\Providers;

use App\Services\Phase\PhaseLibrary;
use App\Services\Phase\ScoreRoomStore;
use App\Services\Qwixx\LayoutLibrary;
use App\Services\Qwixx\RoomStore;
use App\Services\Scoreboard\BoardStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * Each game's library is a singleton built from its own config file —
     * both are pure in-memory data, so there is nothing else to boot. The
     * Qwixx room store, the Phase 10 score room store and the scoreboard
     * store are the server-side game state, and all three live in the cache rather than a
     * database.
     */
    public function register(): void
    {
        $this->app->singleton(LayoutLibrary::class, fn (): LayoutLibrary => new LayoutLibrary(
            config: config('qwixx', []),
        ));

        $this->app->singleton(PhaseLibrary::class, fn (): PhaseLibrary => new PhaseLibrary(
            config: config('phases', []),
        ));

        $this->app->singleton(RoomStore::class, fn (): RoomStore => new RoomStore(
            config: config('qwixx.multiplayer', []),
        ));

        $this->app->singleton(ScoreRoomStore::class, fn (): ScoreRoomStore => new ScoreRoomStore(
            config: config('phases.scoring', []),
        ));

        $this->app->singleton(BoardStore::class, fn (): BoardStore => new BoardStore(
            config: config('scoreboard', []),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Named limiters for the public game APIs.
     *
     * Each limiter has its own bucket. A bare `throttle:N,1` keys only on
     * the IP, so every throttled route shares one counter. Then a table of
     * players polling sync from one home connection runs that counter past
     * join's and start's small limits within seconds, and every other
     * action starts returning 429. The heartbeat and in-game actions are
     * keyed per room too, so two games in one house don't eat into each
     * other's allowance. Creating and joining stay per IP alone, because
     * they're what someone guessing room codes would hammer.
     */
    private function configureRateLimiting(): void
    {
        $perIp = fn (string $name, int $perMinute) => RateLimiter::for(
            $name,
            fn (Request $request): Limit => Limit::perMinute($perMinute)->by("$name|{$request->ip()}"),
        );

        $perRoom = fn (string $name, int $perMinute) => RateLimiter::for(
            $name,
            fn (Request $request): Limit => Limit::perMinute($perMinute)->by(
                "$name|{$request->ip()}|".strtoupper((string) $request->route('code')),
            ),
        );

        $perIp('qwixx-create', 20);
        $perIp('qwixx-join', 20);
        $perRoom('qwixx-show', 300);
        $perRoom('qwixx-sync', 900);
        $perRoom('qwixx-control', 30);

        $perIp('scoreboard-create', 20);
        $perRoom('scoreboard-show', 300);
        $perRoom('scoreboard-update', 300);
    }
}
