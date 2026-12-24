<?php

namespace App\Services;

use App\Models\KitchenOrder;
use App\Models\KitchenOrderItem;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kitchen ticket state machine and KDS support.
 */
class KitchenService
{
    public function __construct(private readonly RecipeService $recipes)
    {
    }

    public function accept(KitchenTicket $ticket, User $user): KitchenTicket
    {
        return $this->transition($ticket, 'accept', $user);
    }

    public function prepare(KitchenTicket $ticket, User $user): KitchenTicket
    {
        return $this->transition($ticket, 'prepare', $user);
    }

    public function ready(KitchenTicket $ticket, User $user): KitchenTicket
    {
        return $this->transition($ticket, 'ready', $user);
    }

    public function serve(KitchenTicket $ticket, User $user): KitchenTicket
    {
        return $this->transition($ticket, 'serve', $user);
    }

    public function cancel(KitchenTicket $ticket, User $user, ?string $reason = null): KitchenTicket
    {
        return $this->transition($ticket, 'cancel', $user, $reason);
    }

    public function markItemReady(KitchenTicket $ticket, int $ticketItemId, User $user): KitchenTicket
    {
        return DB::transaction(function () use ($ticket, $ticketItemId, $user) {
            $locked = $this->lockTicket($ticket);
            if (in_array($locked->status, ['served', 'cancelled'], true)) {
                throw ValidationException::withMessages(['ticket' => 'This ticket is closed.']);
            }
            $item = KitchenTicketItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $locked->business_id)
                ->where('kitchen_ticket_id', $locked->id)
                ->whereKey($ticketItemId)
                ->first();
            if ($item === null) {
                throw ValidationException::withMessages(['item' => 'Ticket item not found.']);
            }
            if ($item->status === 'cancelled') {
                throw ValidationException::withMessages(['item' => 'This item is cancelled.']);
            }
            $item->status = 'ready';
            $item->ready_at = now();
            $item->save();

            if ($item->kitchen_order_item_id) {
                KitchenOrderItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->whereKey($item->kitchen_order_item_id)
                    ->update(['kitchen_status' => 'ready']);
            }

            $remaining = KitchenTicketItem::query()->withoutGlobalScope('business')
                ->where('business_id', $locked->business_id)
                ->where('kitchen_ticket_id', $locked->id)
                ->whereNotIn('status', ['ready', 'served', 'cancelled'])
                ->exists();
            if (! $remaining && in_array($locked->status, ['pending', 'accepted', 'preparing'], true)) {
                $locked->status = 'ready';
                $locked->ready_by = $user->id;
                $locked->ready_at = now();
                $locked->save();
                $this->syncOrderStatus($locked->order()->withoutGlobalScope('business')->firstOrFail(), $user);
            }

            return $locked->fresh(['items']);
        });
    }

    /**
     * @param  string  $action  accept|prepare|ready|serve|cancel
     */
    public function transition(KitchenTicket $ticket, string $action, User $user, ?string $reason = null): KitchenTicket
    {
        return DB::transaction(function () use ($ticket, $action, $user, $reason) {
            $locked = $this->lockTicket($ticket);
            $now = now();

            if ($action === 'cancel') {
                if (in_array($locked->status, ['served', 'cancelled'], true)) {
                    throw ValidationException::withMessages(['ticket' => 'This ticket cannot be cancelled.']);
                }
                $locked->status = 'cancelled';
                $locked->cancelled_by = $user->id;
                $locked->cancelled_at = $now;
                $locked->cancel_reason = $reason;
                $locked->save();
                KitchenTicketItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kitchen_ticket_id', $locked->id)
                    ->whereNotIn('status', ['served', 'cancelled'])
                    ->update(['status' => 'cancelled']);
                KitchenOrderItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kot_ticket_id', $locked->id)
                    ->whereNotIn('kitchen_status', ['served', 'cancelled'])
                    ->update(['kitchen_status' => 'cancelled']);
                $order = KitchenOrder::query()->withoutGlobalScope('business')->findOrFail($locked->kitchen_order_id);
                $this->syncOrderStatus($order, $user);

                return $locked->fresh(['items']);
            }

            if (in_array($locked->status, ['served', 'cancelled'], true)) {
                throw ValidationException::withMessages(['ticket' => 'This ticket is closed.']);
            }

            if ($action === 'accept') {
                if ($locked->status !== 'pending') {
                    throw ValidationException::withMessages(['ticket' => 'Only pending tickets can be accepted.']);
                }
                $locked->status = 'accepted';
                $locked->accepted_by = $user->id;
                $locked->accepted_at = $now;
            } elseif ($action === 'prepare') {
                if (! in_array($locked->status, ['pending', 'accepted', 'preparing'], true)) {
                    throw ValidationException::withMessages(['ticket' => 'This ticket cannot start preparation.']);
                }
                $locked->status = 'preparing';
                if ($locked->accepted_by === null) {
                    $locked->accepted_by = $user->id;
                    $locked->accepted_at = $now;
                }
                $locked->preparing_by = $user->id;
                $locked->preparing_at = $locked->preparing_at ?? $now;
                KitchenTicketItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kitchen_ticket_id', $locked->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'preparing']);
                KitchenOrderItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kot_ticket_id', $locked->id)
                    ->where('kitchen_status', 'pending')
                    ->update(['kitchen_status' => 'preparing']);
            } elseif ($action === 'ready') {
                if (! in_array($locked->status, ['pending', 'accepted', 'preparing'], true)) {
                    throw ValidationException::withMessages(['ticket' => 'This ticket cannot be marked ready.']);
                }
                $locked->status = 'ready';
                if ($locked->accepted_by === null) {
                    $locked->accepted_by = $user->id;
                    $locked->accepted_at = $now;
                }
                if ($locked->preparing_at === null) {
                    $locked->preparing_at = $now;
                }
                $locked->ready_by = $user->id;
                $locked->ready_at = $now;
                KitchenTicketItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kitchen_ticket_id', $locked->id)
                    ->whereNotIn('status', ['cancelled', 'served'])
                    ->update(['status' => 'ready', 'ready_at' => $now]);
                KitchenOrderItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kot_ticket_id', $locked->id)
                    ->whereNotIn('kitchen_status', ['cancelled', 'served'])
                    ->update(['kitchen_status' => 'ready']);
            } elseif ($action === 'serve') {
                if (! in_array($locked->status, ['ready', 'preparing', 'accepted'], true)) {
                    throw ValidationException::withMessages(['ticket' => 'Only accepted, preparing or ready tickets can be served.']);
                }
                $locked->status = 'served';
                $locked->served_by = $user->id;
                $locked->served_at = $now;
                KitchenTicketItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kitchen_ticket_id', $locked->id)
                    ->whereNotIn('status', ['cancelled'])
                    ->update(['status' => 'served']);
                KitchenOrderItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $locked->business_id)
                    ->where('kot_ticket_id', $locked->id)
                    ->where('kitchen_status', '!=', 'cancelled')
                    ->update(['kitchen_status' => 'served', 'is_served' => true, 'served_at' => $now]);
            } else {
                throw ValidationException::withMessages(['action' => 'Unknown kitchen action.']);
            }

            $locked->save();

            $order = KitchenOrder::query()->withoutGlobalScope('business')->findOrFail($locked->kitchen_order_id);
            $this->syncOrderStatus($order, $user);

            return $locked->fresh(['items']);
        });
    }

    public function syncOrderStatus(KitchenOrder $order, User $user): KitchenOrder
    {
        $tickets = KitchenTicket::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('kitchen_order_id', $order->id)
            ->get();

        if ($tickets->isEmpty()) {
            return $order;
        }

        $active = $tickets->whereNotIn('status', ['cancelled']);
        if ($active->isEmpty()) {
            return $order;
        }

        $statuses = $active->pluck('status')->all();

        if (! array_diff($statuses, ['served'])) {
            $order->status = 'served';
            if ($order->served_at === null) {
                $order->served_at = now();
            }
            $order->completed_at = $order->completed_at ?? now();
            $order->updated_by = $user->id;
            $order->save();
            $this->recipes->deductForKitchenOrder($order, $user);

            return $order;
        }
        if (in_array('preparing', $statuses, true)) {
            $order->status = 'preparing';
        } elseif (in_array('accepted', $statuses, true)) {
            $order->status = 'preparing';
        } elseif (in_array('pending', $statuses, true)) {
            $order->status = 'pending';
        } elseif (! array_diff($statuses, ['ready', 'served'])) {
            $order->status = 'ready';
        }
        $order->updated_by = $user->id;
        $order->save();

        return $order;
    }

    private function lockTicket(KitchenTicket $ticket): KitchenTicket
    {
        return KitchenTicket::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $ticket->business_id)
            ->whereKey($ticket->id)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
