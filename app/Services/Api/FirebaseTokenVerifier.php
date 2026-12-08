<?php

namespace App\Services\Api;

use App\Exceptions\BusinessException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Factory;
use Symfony\Component\Cache\Adapter\Psr16Adapter;

/**
 * Verifies a Firebase ID token sent by the app (signature, issuer, audience = project, expiry)
 * and returns its claims. Google's public keys are cached in the app cache.
 *
 * Needs the service account JSON (FIREBASE_CREDENTIALS, a path inside storage/): kreait
 * refuses to build the Auth client without credentials, even to verify tokens.
 */
class FirebaseTokenVerifier
{
    private ?Auth $auth = null;

    /**
     * @return array<string, mixed>
     */
    public function claims(string $idToken): array
    {
        // A server set-up problem is not the user's token: build the client outside the
        // token check so it never answers "invalid token".
        $auth = $this->auth();

        try {
            return $auth->verifyIdToken($idToken, false, 60)->claims()->all();
        } catch (FailedToVerifyToken|\InvalidArgumentException $e) {
            Log::info('Firebase ID token refused: ' . $e->getMessage());
            throw ValidationException::withMessages(['id_token' => [__('Google sign-in failed. Please try again.')]]);
        }
    }

    private function auth(): Auth
    {
        if ($this->auth) {
            return $this->auth;
        }

        $credentials = config('services.firebase.credentials');
        $path        = $credentials ? storage_path($credentials) : null;

        if (! $path || ! is_file($path)) {
            Log::error('Google sign-in refused: the Firebase service account file is missing.', ['FIREBASE_CREDENTIALS' => $credentials]);
            throw BusinessException::forbidden(__('Google sign-in is not available right now.'));
        }

        try {
            return $this->auth = (new Factory)
                ->withServiceAccount($path)
                ->withVerifierCache(new Psr16Adapter(cache()->store(), 'firebase'))
                ->createAuth();
        } catch (\Throwable $e) {
            Log::error('Google sign-in refused: the Firebase client could not be built: ' . $e->getMessage());
            throw BusinessException::forbidden(__('Google sign-in is not available right now.'));
        }
    }
}
