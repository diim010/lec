<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Customer\Domain\Models\Customer;

/**
 * GDPR / 152-FZ erasure: removes personal data but keeps the customer row and ids so that
 * orders, invoices and statistics referencing it stay valid. Irreversible and idempotent.
 */
final class AnonymizeCustomer extends Action
{
    public function handle(Customer $customer): Customer
    {
        return DB::transaction(function () use ($customer): Customer {
            $locked = Customer::withTrashed()->whereKey($customer->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->isAnonymized()) {
                return $customer->refresh();
            }

            $customer->refresh();
            $this->redactEvents($customer);

            $customer->addresses()->withTrashed()->forceDelete();

            $customer->forceFill([
                'user_id' => null,
                'email' => "anonymized-{$customer->id}@anonymized.invalid",
                'first_name' => 'Anonymized',
                'last_name' => '#'.$customer->id,
                'phone' => null,
                'tax_id' => null,
                'birth_date' => null,
                'notes' => null,
                'accepts_marketing' => false,
                'marketing_consent_at' => null,
                'is_active' => false,
                'anonymized_at' => now(),
            ])->save();

            activity('customer')
                ->performedOn($customer)
                ->causedBy(request()->user() ?? auth()->user())
                ->event('anonymized')
                ->log('Customer anonymized');

            $customer->recordAnonymized();
            $customer->releaseEvents();

            return $customer;
        });
    }

    /**
     * Replaces the payload of every outbox message of this customer, and of the webhook deliveries made from
     * them, with a minimal envelope (id, event, version, occurred_at, aggregate). Works on table names only.
     * Messages recorded by older versions may still carry personal data in `data`.
     */
    private function redactEvents(Customer $customer): void
    {
        $messageIds = DB::table('core_outbox_messages')
            ->where('aggregate_type', 'customer.customer')
            ->where('aggregate_id', $customer->id)
            ->pluck('message_id')
            ->all();

        if ($messageIds === []) {
            return;
        }

        $aggregate = json_encode(['type' => 'customer.customer', 'id' => (string) $customer->public_id], JSON_THROW_ON_ERROR);
        $envelope = "jsonb_build_object('id', payload->'id', 'event', payload->'event', 'version', payload->'version', "
            ."'occurred_at', payload->'occurred_at', 'aggregate', ?::jsonb, 'redacted', true)";
        $placeholders = implode(',', array_fill(0, count($messageIds), '?'));

        DB::update("UPDATE core_outbox_messages SET payload = {$envelope} WHERE message_id IN ({$placeholders})", [$aggregate, ...$messageIds]);
        DB::update("UPDATE core_webhook_deliveries SET payload = {$envelope} WHERE message_id IN ({$placeholders})", [$aggregate, ...$messageIds]);
    }
}
