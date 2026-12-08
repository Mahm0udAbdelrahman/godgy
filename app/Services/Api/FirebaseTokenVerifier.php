<?php

namespace App\Services\Api;

use App\Exceptions\BusinessException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\JWT\Error\IdTokenVerificationFailed;
use Kreait\Firebase\JWT\IdTokenVerifier;
use Symfony\Component\Cache\Adapter\Psr16Adapter;

/**
 * Verifies a Firebase ID token sent by the app (signature against Google's public keys, issuer,
 * audience = project id, expiry) and returns its claims.
 *
 * Needs only the project id (FIREBASE_PROJECT_ID, default godgy-app), no service account:
 * Google's public keys are downloaded and kept in the app cache.
 */
class FirebaseTokenVerifier
{
    private ?IdTokenVerifier $verifier = null;

    /**
     * @return array<string, mixed>
     */
    public function claims(string $idToken): array
    {
        // A server set-up problem is not the user's token: build the verifier outside the check
        $verifier = $this->verifier();

        try {
            return $verifier->verifyIdTokenWithLeeway($idToken, 60)->payload();
        } catch (IdTokenVerificationFailed|\InvalidArgumentException $e) {
            Log::warning('Google sign-in token rejected: ' . $e->getMessage());
            throw ValidationException::withMessages(['id_token' => [__('Google sign-in failed. Please try again.')]]);
        }
    }

    private function verifier(): IdTokenVerifier
    {
        if ($this->verifier) {
            return $this->verifier;
        }

        $projectId = (string) config('services.firebase.project_id');
        if ($projectId === '') {
            Log::error('Google sign-in refused: FIREBASE_PROJECT_ID is empty.');
            throw BusinessException::forbidden(__('Google sign-in is not available right now.'));
        }

        return $this->verifier = IdTokenVerifier::createWithProjectIdAndCache(
            $projectId,
            new Psr16Adapter(cache()->store(), 'firebase'),
        );
    }
}
