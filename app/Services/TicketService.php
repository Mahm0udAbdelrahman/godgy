<?php

namespace App\Services;

use App\Enums\TicketStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\SupportTicket;
use App\Models\User;
use App\Traits\HasImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            $this->tellAdmins($ticket, $user, $data['message']);

            return $ticket->load('messages');
        });
    }

    /** The person can write on a closed ticket, which reopens it; the team can't answer a closed one. */
    public function reply(SupportTicket $ticket, User $user, array $data, bool $isAdmin): SupportTicket
    {
        if (! $isAdmin && $ticket->user_id !== $user->id) {
            throw BusinessException::forbidden();
        }

        if ($isAdmin && $ticket->status === TicketStatusEnum::CLOSED) {
            throw new BusinessException(__('This ticket is closed.'));
        }

        $this->addMessage($ticket, $user, $data, $isAdmin);
        $ticket->update(['status' => $isAdmin ? TicketStatusEnum::ANSWERED : TicketStatusEnum::OPEN]);
        $ticket->touch();   // a second message in a row changes no status, but moves the ticket up

        if (! $isAdmin) {
            $this->tellAdmins($ticket, $user, $data['message']);
        } else {
            Notifier::handled('support_message', $ticket, $user);
            Notifier::users($ticket->user, 'ticket_replied', ['subject' => (string) $ticket->subject], ['subject' => $ticket, 'id' => $ticket->id, 'suffix' => (string) $ticket->messages()->max('id'), 'data' => ['ticket_id' => $ticket->id]]);
        }

        return $ticket->load('messages');
    }

    public function close(SupportTicket $ticket): SupportTicket
    {
        $ticket->update(['status' => TicketStatusEnum::CLOSED, 'closed_at' => now()]);
        Notifier::handled('support_message', $ticket);

        return $ticket;
    }

    /** One item in the admin queue per unanswered round: more messages before the answer refresh it. */
    private function tellAdmins(SupportTicket $ticket, User $user, string $message): void
    {
        $round = (int) $ticket->messages()->where('is_admin', true)->max('id') . '-' . (int) $ticket->closed_at?->timestamp;

        Notifier::admins('support_message', [
            'name' => (string) $user->name, 'subject' => (string) $ticket->subject, 'message' => Str::limit($message, 120),
        ], ['subject' => $ticket, 'suffix' => $round, 'refresh' => true, 'route_params' => ['ticket' => $ticket->id]]);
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
