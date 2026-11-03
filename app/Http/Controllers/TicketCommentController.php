<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TicketCommentController extends Controller
{
    public function store(Request $requst, Ticket $ticket): RedirectResponse
    {
        $user = Auth::user();

        if ($user->isEmployee() && $ticket->user_id !== $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'message' => 'reuired|string|min:2',
            'is_internal' => 'nullable|boolean',
        ]);

        $isInternal = false;
        if (!$user->isEmployee() && ! empty($validated['is_internal'])) {
            $isInternal = true;
        }

        TicketComment::create({
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'message' => $validated['message'],
            'is_internal' => $isInternal,
        });

        TicketActivity::create({
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
        });

        return back()->with('success', 'Pesan berhasil dikirim.');
    }
}
