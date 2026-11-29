<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class RecordAuditLog
{
    private const REDACTED = '[PROTEGIDO]';

    /** @var list<string> */
    private const SENSITIVE_FIELDS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'secret',
        'api_key',
        'identification_number',
        'phone',
        'email',
        'payload',
    ];

    public function model(string $event, Model $model): void
    {
        if ($model instanceof AuditLog) {
            return;
        }

        $changed = $event === 'updated' ? array_keys($model->getChanges()) : array_keys($model->getAttributes());
        $changed = array_values(array_diff($changed, ['created_at', 'updated_at']));

        if ($event === 'updated' && $changed === []) {
            return;
        }

        $oldValues = match ($event) {
            'updated' => collect($changed)
                ->mapWithKeys(fn (string $key): array => [$key => $model->getRawOriginal($key)])
                ->all(),
            'deleted' => $model->getAttributes(),
            default => [],
        };
        $newValues = match ($event) {
            'created', 'restored' => $model->getAttributes(),
            'updated' => collect($changed)
                ->mapWithKeys(fn (string $key): array => [$key => $model->getAttribute($key)])
                ->all(),
            default => [],
        };

        $this->record(
            event: $event,
            subject: $model,
            oldValues: $oldValues,
            newValues: $newValues,
        );
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $event,
        ?Model $subject = null,
        ?Authenticatable $actor = null,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
    ): void {
        try {
            $request = app()->bound('request') ? request() : null;
            $resolvedActor = $actor ?? Auth::user();

            AuditLog::withoutEvents(fn (): AuditLog => AuditLog::query()->create([
                'request_id' => Context::get('request_id'),
                'actor_id' => $resolvedActor?->getAuthIdentifier(),
                'actor_name' => $resolvedActor instanceof User ? $resolvedActor->name : null,
                'actor_username' => $resolvedActor instanceof User ? $resolvedActor->username : null,
                'event' => $event,
                'auditable_type' => $subject?->getMorphClass(),
                'auditable_id' => $subject === null ? null : (string) $subject->getKey(),
                'old_values' => $this->sanitize($oldValues),
                'new_values' => $this->sanitize($newValues),
                'metadata' => $this->sanitize($metadata),
                'route_name' => $request?->route()?->getName(),
                'method' => $request?->method(),
                'url' => $request?->fullUrl(),
                'ip_address' => $request?->ip(),
                'user_agent' => Str::limit((string) $request?->userAgent(), 1000, ''),
            ]));
        } catch (Throwable $exception) {
            Log::channel('audit')->error('No se pudo guardar un evento de auditoría.', [
                'event' => $event,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>|null
     */
    private function sanitize(array $values): ?array
    {
        if ($values === []) {
            return null;
        }

        $sanitized = [];

        foreach ($values as $key => $value) {
            if (in_array(Str::lower((string) $key), self::SENSITIVE_FIELDS, true)) {
                $sanitized[$key] = self::REDACTED;

                continue;
            }

            $sanitized[$key] = $this->normalizeValue($value);
        }

        return $sanitized;
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if (is_array($value)) {
            return $this->sanitize($value);
        }

        if (is_object($value)) {
            return (string) $value;
        }

        return $value;
    }
}
