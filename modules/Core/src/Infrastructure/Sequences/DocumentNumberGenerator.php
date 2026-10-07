<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Sequences;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gap-free document numbers (orders, invoices, POs...). Must be called inside the
 * transaction that creates the document: the row lock serialises concurrent writers
 * and a rollback returns the number.
 *
 *   $number = $generator->next('sales.order', prefix: 'SO');   // SO-2026-000001
 */
final class DocumentNumberGenerator
{
    public function next(string $sequence, string $prefix = '', string $pattern = '{prefix}-{Y}-{seq:6}', string $resetPeriod = 'yearly'): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document numbers must be issued inside the transaction that creates the document (gap-free numbering).');
        }

        return DB::transaction(function () use ($sequence, $prefix, $pattern, $resetPeriod): string {
            DB::table('core_sequences')->insertOrIgnore([
                'name' => $sequence, 'prefix' => $prefix, 'pattern' => $pattern,
                'reset_period' => $resetPeriod, 'next_value' => 1, 'period_key' => $this->periodKey($resetPeriod),
                'updated_at' => now(),
            ]);

            $row = DB::table('core_sequences')->where('name', $sequence)->lockForUpdate()->first();
            $period = $this->periodKey((string) $row->reset_period);
            $value = $row->period_key === $period ? (int) $row->next_value : 1;

            DB::table('core_sequences')->where('name', $sequence)->update([
                'next_value' => $value + 1, 'period_key' => $period, 'updated_at' => now(),
            ]);

            return $this->format((string) $row->pattern, (string) $row->prefix, $value);
        });
    }

    private function periodKey(string $reset): ?string
    {
        return match ($reset) {
            'yearly' => now()->format('Y'),
            'monthly' => now()->format('Ym'),
            default => null,
        };
    }

    private function format(string $pattern, string $prefix, int $value): string
    {
        $out = strtr($pattern, ['{prefix}' => $prefix, '{Y}' => now()->format('Y'), '{m}' => now()->format('m')]);
        $out = (string) preg_replace_callback('/\{seq(?::(\d+))?\}/', fn (array $m): string => str_pad((string) $value, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT), $out);

        return ltrim($out, '-');
    }
}
