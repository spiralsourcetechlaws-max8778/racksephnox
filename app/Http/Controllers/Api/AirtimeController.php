<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AirtimeController extends Controller
{
    /**
     * Africa's Talking Airtime Status Callback.
     * AT POSTs here whenever an airtime transaction status changes.
     */
    public function statusCallback(Request $request)
    {
        $payload = $request->all();

        Log::info('AT Airtime status callback', $payload);

        // Optional: persist to a table here later
        // (airtime_transactions: transaction_id, phone_number, amount, status)

        // Always return 200 so AT does not retry
        return response()->json(['received' => true], 200);
    }
}
