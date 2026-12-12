<?php

namespace App\Services;

use App\Enums\TicketStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\SupportTicket;
use App\Models\User;
use App\Traits\HasImage;
use Illuminate\Support\Facades\DB;

/**
 * Support tickets between app users and the admin team.
 */
class TicketService
{
    use HasImage;

    public function open(User $user, array $data): SupportTicket
    {
        return DB::transaction(function () use ($user, $data) {
            $ticket = $user->tickets()->create(['subject' => $data['subject'], 'status' => TicketStatusEnum::OPEN]);
            $this->addMessage($ticket, $user, $data, false);

            return $ticket->load('messages');
        });
    }

    public function reply(SupportTicket $ticket, User $user, array $data, bool $isAdmin): SupportTicket
    {
        if (! $isAdmin && $ticket->user_id !== $user->id) {
            throw BusinessException::forbidden();
        }

        if ($ticket->status === TicketStatusEnum::CLOSED) {
            throw new BusinessException(__('This ticket is closed.'));
        }

        $this->addMessage($ticket, $user, $data, $isAdmin);
        $ticket->update(['status' => $isAdmin ? TicketStatusEnum::ANSWERED : TicketStatusEnum::OPEN]);

        if ($isAdmin) {
            Notifier::users($ticket->user, 'ticket_replied', ['subject' => (string) $ticket->subject], ['subject' => $ticket, 'suffix' => (string) now()->timestamp, 'data' => ['ticket_id' => $ticket->id]]);
        }

        return $ticket->load('messages');
    }

    public function close(SupportTicket $ticket): SupportTicket
    {
        $ticket->update(['status' => TicketStatusEnum::CLOSED, 'closed_at' => now()]);

        return $ticket;
    }

    private function addMessage(SupportTicket $ticket, User $user, array $data, bool $isAdmin): void
    {
        $ticket->messages()->create([
            'user_id'    => $user->id,
            'message'    => $data['message'],
            'attachment' => isset($data['attachment']) ? $this->saveImage($data['attachment'], 'tickets') : null,
            'is_admin'   => $isAdmin,
        ]);
    }
}
