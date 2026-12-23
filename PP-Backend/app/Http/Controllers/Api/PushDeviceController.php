<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PushDeviceController extends Controller
{
    /** Turns on push notifications for the phone this request comes from, or changes their language. */
    public function update(Request $request)
    {
        $device = $request->validate([
            'token'       => ['required', 'string', 'regex:/^[0-9a-f]{64,200}$/'],
            'environment' => ['required', Rule::in(PushDevice::ENVIRONMENTS)],
            'language'    => ['required', Rule::in(PushDevice::LANGUAGES)],
        ]);

        $signIn = $request->user()->currentAccessToken()->id;

        DB::transaction(function () use ($request, $device, $signIn) {
            // the phone may have changed hands without the last account signing out properly
            PushDevice::where('token', $device['token'])->where('access_token_id', '!=', $signIn)->delete();

            PushDevice::updateOrCreate(
                ['access_token_id' => $signIn],
                $device + ['user_id' => $request->user()->id]
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'Notifications are on for this phone.',
        ]);
    }

    public function destroy(Request $request)
    {
        PushDevice::where('access_token_id', $request->user()->currentAccessToken()->id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Notifications are off for this phone.',
        ]);
    }
}
