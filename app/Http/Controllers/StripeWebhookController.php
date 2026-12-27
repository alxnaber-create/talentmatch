<?php

namespace App\Http\Controllers;

use App\Models\CompanySubscription;
use App\Models\StripeWebhookEvent;
use App\Services\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, BillingService $billing): JsonResponse
    {
        abort_unless($billing->verifyWebhook($request), 400, 'Signature Stripe invalide.');

        $event = json_decode($request->getContent(), true);
        abort_unless(is_array($event) && filled($event['id'] ?? null) && filled($event['type'] ?? null), 400, 'Événement Stripe invalide.');

        $record = StripeWebhookEvent::firstOrCreate(
            ['stripe_event_id' => $event['id']],
            [
                'event_type' => $event['type'],
                // Keep only the identifiers needed for an operational audit.
                // Stripe event objects may contain customer email, address and tax data.
                'payload' => [
                    'id' => $event['id'],
                    'type' => $event['type'],
                    'created' => $event['created'] ?? null,
                    'livemode' => $event['livemode'] ?? null,
                    'object_id' => $event['data']['object']['id'] ?? null,
                ],
            ]
        );

        if ($record->processed_at) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        DB::transaction(function () use ($record, $event, $billing) {
            $locked = StripeWebhookEvent::whereKey($record->id)->lockForUpdate()->firstOrFail();
            if ($locked->processed_at) {
                return;
            }

            $object = $event['data']['object'] ?? [];
            switch ($event['type']) {
                case 'customer.subscription.created':
                case 'customer.subscription.updated':
                case 'customer.subscription.deleted':
                    $billing->syncStripeSubscription($object, isset($event['created']) ? (int) $event['created'] : null);
                    break;

                case 'invoice.payment_failed':
                    $subscriptionId = $object['subscription'] ?? null;
                    if ($subscriptionId) {
                        $subscription = CompanySubscription::where('stripe_subscription_id', $subscriptionId)
                            ->lockForUpdate()->first();
                        $eventCreated = isset($event['created']) ? (int) $event['created'] : null;
                        $lastEventCreated = $subscription?->metadata['stripe_event_created'] ?? null;

                        if ($subscription && ($eventCreated === null || $lastEventCreated === null || $eventCreated >= (int) $lastEventCreated)) {
                            $metadata = $subscription->metadata ?? [];
                            $metadata['stripe_status'] = 'past_due';
                            if ($eventCreated !== null) {
                                $metadata['stripe_event_created'] = $eventCreated;
                            }
                            $subscription->update(['status' => 'past_due', 'metadata' => $metadata]);
                        }
                    }
                    break;
            }

            $locked->update(['processed_at' => now()]);
        });

        return response()->json(['received' => true]);
    }
}
