<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Common\TicketRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\SupportTicket;
use App\Exceptions\BusinessException;
use App\Services\TicketService;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;

/**
 * Support tickets (specification §2; not in the contract yet).
 */
class TicketController extends Controller
{
    use ApiV1Response;

    public function __construct(private TicketService $tickets) {}

    public function index(Request $request)
    {
        return $this->paginated($request->user()->tickets()->with('lastMessage')->latest('updated_at')->latest('id')->paginate($this->perPage()), TicketResource::class);
    }

    public function store(TicketRequest $request)
    {
        return $this->data(new TicketResource($this->tickets->open($request->user(), $request->validated())), __('Your ticket was sent to support.'), 201);
    }

    public function show(Request $request, SupportTicket $ticket)
    {
        if ($ticket->user_id !== $request->user()->id) {
            throw BusinessException::forbidden();
        }

        return $this->data(new TicketResource($ticket->load('messages')));
    }

    public function reply(TicketRequest $request, SupportTicket $ticket)
    {
        return $this->data(new TicketResource($this->tickets->reply($ticket, $request->user(), $request->validated(), false)), __('Sent.'));
    }
}
