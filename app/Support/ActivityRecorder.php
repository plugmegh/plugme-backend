<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes the activity log. Callers can pass whole records, because passwords
 * and other secrets are left out and phone and account numbers are shortened.
 */
class ActivityRecorder
{
    private const DROPPED = ['password', 'secret', 'token', 'recovery_code'];

    private const SHORTENED = ['phone', 'whatsapp', 'momo', 'account_number'];

    /**
     * Records the signed-in person and their internet address. Both stay empty
     * when a command or a queued job acts.
     *
     * @param  array<string, mixed>  $changes
     */
    public function record(string $action, ?Model $subject = null, array $changes = [], ?int $merchantId = null): ActivityLog
    {
        $entry = new ActivityLog([
            'merchant_id' => $merchantId,
            'user_id' => auth()->id(),
            'action' => $action,
            'changes' => $this->withoutSecrets($changes) ?: null,
            'ip_address' => request()->route() ? request()->ip() : null,
        ]);

        if ($subject) {
            $entry->subject()->associate($subject);
        }

        $entry->save();

        return $entry;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function withoutSecrets(array $values, bool $shorten = false): array
    {
        $safe = [];

        foreach ($values as $key => $value) {
            $name = Str::snake((string) $key);

            if (Str::contains($name, self::DROPPED)) {
                continue;
            }

            $shortenValue = $shorten || Str::contains($name, self::SHORTENED);

            $safe[$key] = match (true) {
                is_array($value) => $this->withoutSecrets($value, $shortenValue),
                $shortenValue && (is_string($value) || is_int($value)) => $this->lastDigits((string) $value),
                default => $value,
            };
        }

        return $safe;
    }

    private function lastDigits(string $number): string
    {
        return Str::length($number) > 6 ? '***'.Str::substr($number, -3) : '***';
    }
}
