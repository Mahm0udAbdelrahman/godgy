<?php

namespace App\Exceptions;

use Exception;

/**
 * A business rule was violated. Status codes follow the API contract:
 *  409 conflict with the current state (default), 402 not enough owner balance,
 *  403 not allowed, 404 missing, 422 invalid value (use field() to attach it to an input).
 */
class BusinessException extends Exception
{
    public ?string $field = null;

    /** A stable reason the app can switch on (`already_checked_in_today`…), sent as `code`. */
    public ?string $reason = null;

    public function withReason(string $reason): self
    {
        $this->reason = $reason;

        return $this;
    }

    public function __construct(string $message, public int $status = 409)
    {
        parent::__construct($message, $status);
    }

    public static function forbidden(?string $message = null): self
    {
        return new self($message ?? __('You are not allowed to do this action.'), 403);
    }

    public static function notFound(?string $message = null): self
    {
        return new self($message ?? __('Not found'), 404);
    }

    public static function insufficientBalance(?string $message = null): self
    {
        return new self($message ?? __('The gym balance is not enough to complete this operation. The gym must top up its package.'), 402);
    }

    /**
     * A 422 error shown under a specific input.
     */
    public static function field(string $field, string $message): self
    {
        $e = new self($message, 422);
        $e->field = $field;

        return $e;
    }

    public function render($request)
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            $body = ['message' => $this->getMessage()];
            if ($this->reason !== null) {
                $body['code'] = $this->reason;
            }
            if ($this->status === 422) {
                $body['errors'] = [$this->field ?? 'general' => [$this->getMessage()]];
            }

            return response()->json($body, $this->status);
        }

        return back()->with('message', ['type' => 'error', 'text' => $this->getMessage()]);
    }
}
