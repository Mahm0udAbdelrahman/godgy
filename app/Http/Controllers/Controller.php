<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Session;

abstract class Controller
{
    /**
     * Finish a dashboard action. The GODGY admin JS (data-action buttons and
     * switches) asks for JSON and shows "message" as a toast; normal form posts
     * get the same message as a flash and are redirected back.
     */
    protected function done(string $message, string $type = 'success', int $status = 200)
    {
        if (request()->expectsJson()) {
            return response()->json(['message' => $message], $type === 'success' ? $status : max($status, 422));
        }

        $this->flash($message, $type);

        return back();
    }

    /**
     * Queue a toast for the next dashboard page (read by layouts/flash.blade.php).
     */
    protected function flash(string $message, string $type = 'success'): void
    {
        Session::flash('message', ['type' => $type, 'text' => $message]);
    }
}
