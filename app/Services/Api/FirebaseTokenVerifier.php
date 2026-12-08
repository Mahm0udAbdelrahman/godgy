<?php

namespace App\Services\Api;

use App\Exceptions\BusinessException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Factory;
use Symfony\Component\Cache\Adapter\Psr16Adapter;

/**
 * Verifies a Firebase ID token sent by the app (signature, issuer, audience = project, expiry)
 * and returns its claims. Google's public keys are cached in the app cache.
 */
class FirebaseTokenVerifier
{
    private ?Auth $auth = null;

    /**
     * @return array<string, mixed>
     */
    public function claims(string $idToken): array
    {
        try {
            return $this->auth()->verifyIdToken($idToken, false, 60)->claims()->all();
        } catch (BusinessException $e) {
            throw $e;
        } catch (\Throwable $e) {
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
        $projectId   = config('services.firebase.project_id');

        $factory = new Factory;
        if ($credentials) {
            $factory = $factory->withServiceAccount(storage_path($credentials));
        } elseif ($projectId) {
            $factory = $factory->withProjectId($projectId);
        } else {
            Log::error('Google sign-in refused: neither FIREBASE_CREDENTIALS nor FIREBASE_PROJECT_ID is set.');
            throw BusinessException::forbidden(__('Google sign-in is not available right now.'));
        }

        return $this->auth = $factory
            ->withVerifierCache(new Psr16Adapter(cache()->store(), 'firebase'))
            ->createAuth();
    }
}
