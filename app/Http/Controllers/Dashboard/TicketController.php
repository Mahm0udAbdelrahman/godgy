<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Enums\TicketStatusEnum;
use App\Models\AuditLog;
use App\Models\SupportTicket;
use App\Services\TicketService;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

class TicketController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'tickets';

    public function __construct(private TicketService $tickets) {}

    /**
     * Support & audit log (GODGY admin template · A6): tickets by status, the
     * selected conversation (?ticket={id}) and the latest audit entries.
     */
    public function index(Request $request)
    {
        // Opening a ticket directly (?ticket=) shows the tab it belongs to
        $picked = $request->query('ticket') ? SupportTicket::find($request->query('ticket')) : null;
        $status = $request->query('status', $picked?->status->value ?? TicketStatusEnum::OPEN->value);
        abort_unless(in_array($status, TicketStatusEnum::values(), true), 404);

        $counts = SupportTicket::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $tickets = SupportTicket::with('user')->withCount('messages')
            ->where('status', $status)
            ->latest('updated_at')
            ->paginate(20);

        $ticket = $picked ?? $tickets->first();
        $ticket?->load(['user', 'messages.user']);

        $audit = $request->user()->can('audit_logs-index')
            ? AuditLog::with('user')->latest()->take(8)->get()
            : collect();

        return view('dashboard.pages.tickets.index', compact('tickets', 'ticket', 'status', 'counts', 'audit'));
    }

    public function show(SupportTicket $ticket)
    {
        $ticket->load(['user', 'messages.user']);

        return view('dashboard.pages.tickets.show', compact('ticket'));
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate(['message' => 'required|string|max:5000', 'close' => 'nullable|boolean']);
        $this->tickets->reply($ticket, auth()->user(), $data, true);

        if ($request->boolean('close')) {
            $this->tickets->close($ticket);
        }

        return $this->done(__('Reply sent.'));
    }

    public function destroy(SupportTicket $ticket)
    {
        $this->tickets->close($ticket);
        return $this->done(__('Ticket closed.'));
    }
}
