<?php
namespace App\Helpers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OTPHelper
{
    /**
     * Send an OTP SMS through the Beon gateway.
     * The token is read from config (BEON_TOKEN in .env) and never hardcoded.
     */
    public static function sendOtp(string $phone, string $otp, string $name = 'user'): bool
    {
        $token = config('services.beon.token');

        if (empty($token)) {
            Log::warning('OTP not sent: BEON_TOKEN is not configured.');
            return false;
        }

        try {
            $response = Http::withHeaders([
                'beon-token' => $token,
                'Accept'     => 'application/json',
            ])->timeout(10)->post(config('services.beon.url'), [
                'phoneNumber' => $phone,
                'name'        => $name,
                'type'        => 'sms',
                'lang'        => app()->getLocale() === 'en' ? 'en' : 'ar',
                'custom_code' => $otp,
            ]);

            if (! $response->successful()) {
                Log::error('OTP gateway error', ['phone' => $phone, 'response' => $response->json()]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('OTP gateway exception: ' . $e->getMessage());
            return false;
        }
    }
}
