<?php

namespace App\Providers;

use App\Actions\RecordAuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Route::bind('usuario', fn (string $value): User => User::query()
            ->internal()
            ->findOrFail($value));

        $this->registerAuditListeners();
        $this->registerQueryMonitoring();
    }

    private function registerAuditListeners(): void
    {
        if (! config('audit.enabled')) {
            return;
        }

        foreach (['created', 'updated', 'deleted', 'restored'] as $event) {
            Event::listen("eloquent.{$event}: *", function (string $eventName, array $models) use ($event): void {
                $model = $models[0] ?? null;

                if ($model instanceof Model) {
                    app(RecordAuditLog::class)->model($event, $model);
                }
            });
        }

        Event::listen(Login::class, function (Login $event): void {
            app(RecordAuditLog::class)->record(
                event: 'login',
                actor: $event->user,
                metadata: ['guard' => $event->guard, 'remember' => $event->remember],
            );
        });

        Event::listen(Failed::class, function (Failed $event): void {
            app(RecordAuditLog::class)->record(
                event: 'login_failed',
                metadata: [
                    'guard' => $event->guard,
                    'username' => $event->credentials['username'] ?? null,
                    'matched_user_id' => $event->user?->getAuthIdentifier(),
                ],
            );
        });

        Event::listen(Lockout::class, function (): void {
            app(RecordAuditLog::class)->record(event: 'login_locked');
        });

        Event::listen(Logout::class, function (Logout $event): void {
            app(RecordAuditLog::class)->record(
                event: 'logout',
                actor: $event->user,
                metadata: ['guard' => $event->guard],
            );
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            app(RecordAuditLog::class)->record(event: 'password_reset', actor: $event->user);
        });
    }

    private function registerQueryMonitoring(): void
    {
        $slowQueryThreshold = (int) config('audit.slow_query_ms');
        $cumulativeThreshold = (int) config('audit.cumulative_query_ms');

        if ($slowQueryThreshold > 0) {
            DB::listen(function (QueryExecuted $query) use ($slowQueryThreshold): void {
                if ($query->time < $slowQueryThreshold || Str::contains($query->sql, 'audit_logs')) {
                    return;
                }

                Log::channel('performance')->warning('Consulta lenta detectada.', [
                    'connection' => $query->connectionName,
                    'time_ms' => $query->time,
                    'sql' => Str::limit(preg_replace('/\s+/', ' ', $query->sql) ?? $query->sql, 2000),
                ]);
            });
        }

        if ($cumulativeThreshold > 0) {
            DB::whenQueryingForLongerThan(
                $cumulativeThreshold,
                function (Connection $connection, QueryExecuted $query) use ($cumulativeThreshold): void {
                    Log::channel('performance')->warning('Tiempo acumulado de base de datos excedido.', [
                        'connection' => $connection->getName(),
                        'threshold_ms' => $cumulativeThreshold,
                        'last_query_ms' => $query->time,
                        'last_sql' => Str::limit(preg_replace('/\s+/', ' ', $query->sql) ?? $query->sql, 2000),
                    ]);
                },
            );
        }
    }
}
