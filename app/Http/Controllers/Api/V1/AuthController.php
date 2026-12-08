<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\V1\Auth\GoogleRequest;
use App\Http\Requests\V1\Auth\LoginRequest;
use App\Http\Requests\V1\Auth\OtpSendRequest;
use App\Http\Requests\V1\Auth\OtpVerifyRequest;
use App\Http\Requests\V1\Auth\RegisterRequest;
use App\Http\Requests\V1\Auth\ResetPasswordRequest;
use App\Http\Requests\V1\Auth\ResetPasswordVerifyRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\Api\LoginService;
use App\Services\Api\PasswordResetService;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    use ApiV1Response;

    public function __construct(private LoginService $auth, private PasswordResetService $passwords) {}

    public function login(LoginRequest $request)
    {
        return $this->session($this->auth->login($request->email, $request->password));
    }

    public function google(GoogleRequest $request)
    {
        return $this->session($this->auth->google($request->id_token, $request->role));
    }

    public function sendOtp(OtpSendRequest $request)
    {
        return $this->data($this->auth->sendOtp($request->phone), __('Code sent successfully'));
    }

    public function verifyOtp(OtpVerifyRequest $request)
    {
        return $this->session($this->auth->verifyOtp($request->phone, $request->code));
    }

    public function register(RegisterRequest $request)
    {
        return $this->session($this->auth->register($request->validated()), 201);
    }

    public function forgotPassword(ForgotPasswordRequest $request)
    {
        return $this->data(
            $this->passwords->send($request->email),
            __('If this email is registered, a reset code has been sent to it.'),
        );
    }

    public function verifyResetCode(ResetPasswordVerifyRequest $request)
    {
        return $this->data($this->passwords->verify($request->email, $request->code));
    }

    public function resetPassword(ResetPasswordRequest $request)
    {
        $this->passwords->reset($request->email, $request->code, $request->reset_token, $request->password);

        return $this->message(__('Your password has been changed. Sign in with the new password.'));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return $this->message(__('You logged out successfully'));
    }

    /**
     * @param array{0: User, 1: string} $session
     */
    private function session(array $session, int $status = 200)
    {
        [$user, $token] = $session;

        return $this->data(['token' => $token, 'user' => new UserResource($user->load('staffMemberships'))], null, $status);
    }
}
