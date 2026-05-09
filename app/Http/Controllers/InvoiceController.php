<?php

namespace App\Http\Controllers;

use App\Concerns\CallsStripeApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stripe invoice history for the authenticated user.
 *
 * GET /api/v1/invoices?limit=10
 */
class InvoiceController extends Controller
{
    use CallsStripeApi;

    /**
     * Return the user's recent invoices fetched from Stripe.
     *
     * Query params:
     *   limit  – number of invoices to return (default 10, max 25)
     */
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        if (! $user->stripe_customer_id) {
            return response()->json(['invoices' => [], 'message' => 'No Stripe customer linked to this account.'], 200);
        }

        $limit = (int) $request->query('limit', 10);
        $limit = max(1, min(25, $limit));

        $result = $this->callStripe('GET', '/invoices', [
            'customer' => $user->stripe_customer_id,
            'limit'    => $limit,
            'expand[]' => 'data.subscription',
        ]);

        if (! $result || ! isset($result['data'])) {
            return response()->json(['message' => 'Could not retrieve invoices from Stripe.'], 500);
        }

        $invoices = collect($result['data'])->map(fn (array $inv) => [
            'id'                  => $inv['id'],
            'number'              => $inv['number'] ?? null,
            'status'              => $inv['status'],
            'amount_due'          => $inv['amount_due'],
            'amount_paid'         => $inv['amount_paid'],
            'currency'            => strtoupper($inv['currency']),
            'date'                => isset($inv['created']) ? date('Y-m-d', $inv['created']) : null,
            'period_start'        => isset($inv['period_start']) ? date('Y-m-d', $inv['period_start']) : null,
            'period_end'          => isset($inv['period_end']) ? date('Y-m-d', $inv['period_end']) : null,
            'hosted_invoice_url'  => $inv['hosted_invoice_url'] ?? null,
            'invoice_pdf'         => $inv['invoice_pdf'] ?? null,
        ])->values()->all();

        return response()->json([
            'invoices'   => $invoices,
            'has_more'   => $result['has_more'] ?? false,
            'total'      => count($invoices),
        ]);
    }
}
