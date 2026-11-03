<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\AI\AIService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(
        protected AIService $aiService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $query = Ticket::query()->with(['creator', 'assignee', 'category']);

        if ($user->isEmployee()) {
            $query->where('user_id', $user->id);
        } elseif ($user->isTechnician()) {
            if ($request->input('scope') === 'assigned_me') {
                $query->where('assigned_to', $user->id);
            }
        }

        // Filters
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($priority = $request->input('priority')) {
            $query->where('priority', $priority);
        }
        if ($categoryId = $request->input('category_id')) {
            $query->where('category_id', $categoryId);
        }
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $tickets = $query->latest()->paginate(10)->withQueryString();
        $categories = Category::all();
        $technicians = User::where('role', UserRole::Technician)->get();

        return view('tickets.index', compact('tickets', 'categories', 'technicians'));
    }

    public function create(): View
    {
        $categories = Category::all();

        return view('tickets.create', compact('categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'priority' => ['required', 'in:low,medium,high,critical'],
            'description' => ['required', 'string', 'min:10'],
        ]);

        $year = date('Y');
        $randomNum = str_pad((string) (Ticket::count() + 1), 4, '0', STR_PAD_LEFT);
        $ticketNumber = "SD-{$year}-{$randomNum}";

        // Step 4 & 5: AI Analysis (SmartDesk AI Core Principle: AI gives suggestion, Laravel validates & saves)
        $aiAnalysis = $this->aiService->analyzeTicket($validated['title'], $validated['description']);

        $ticket = Ticket::create([
            'ticket_number' => $ticketNumber,
            'user_id' => Auth::id(),
            'category_id' => $validated['category_id'] ?? null,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'priority' => $validated['priority'],
            'status' => TicketStatus::Open,
            'ai_suggested_category' => $aiAnalysis['suggested_category'] ?? null,
            'ai_suggested_priority' => $aiAnalysis['suggested_priority'] ?? null,
            'ai_summary' => $aiAnalysis['summary'] ?? null,
            'ai_suggestion' => $aiAnalysis['suggestion'] ?? null,
            'ai_confidence' => $aiAnalysis['confidence'] ?? null,
        ]);

        TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => Auth::id(),
            'action' => 'ticket_created',
            'new_value' => 'Tiket dibuat dengan status Open',
        ]);

        return redirect()->route('tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} berhasil dibuat! AI telah menganalisis laporan masalah Anda.");
    }

    public function show(Ticket $ticket): View
    {
        $user = Auth::user();

        // Access check
        if ($user->isEmployee() && $ticket->user_id !== $user->id) {
            abort(403, 'Anda tidak berhak melihat tiket karyawan lain.');
        }

        $ticket->load(['creator', 'assignee', 'category', 'comments.user', 'activities.user']);
        $technicians = User::where('role', UserRole::Technician)->get();
        $categories = Category::all();

        return view('tickets.show', compact('ticket', 'technicians', 'categories'));
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = Auth::user();

        if ($user->isEmployee() && ! in_array($request->status, ['closed'])) {
            abort(403, 'Karyawan hanya dapat menutup tiket yang telah terselesaikan.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,waiting_for_user,resolved,closed'],
            'resolution_notes' => ['nullable', 'string', 'required_if:status,resolved'],
        ]);

        $oldStatus = $ticket->status->label();
        $newStatusEnum = TicketStatus::from($validated['status']);

        $ticket->status = $newStatusEnum;
        if ($validated['status'] === 'resolved') {
            $ticket->resolution_notes = $validated['resolution_notes'];
            $ticket->resolved_at = now();
        } elseif ($validated['status'] === 'closed') {
            $ticket->closed_at = now();
        }
        $ticket->save();

        TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'action' => 'status_changed',
            'old_value' => $oldStatus,
            'new_value' => $newStatusEnum->label(),
        ]);

        return back()->with('success', 'Status tiket berhasil diperbarui ke: '.$newStatusEnum->label());
    }

    public function assign(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isEmployee()) {
            abort(403, 'Karyawan tidak dapat menetapkan teknisi.');
        }

        $validated = $request->validate([
            'assigned_to' => ['nullable', 'exists:users,id'],
        ]);

        $oldAssignee = $ticket->assignee ? $ticket->assignee->name : 'Belum ditugaskan';
        $newAssigneeUser = $validated['assigned_to'] ? User::find($validated['assigned_to']) : null;
        $newAssignee = $newAssigneeUser ? $newAssigneeUser->name : 'Belum ditugaskan';

        $ticket->assigned_to = $validated['assigned_to'];
        if ($ticket->status === TicketStatus::Open && $validated['assigned_to']) {
            $ticket->status = TicketStatus::InProgress;
        }
        $ticket->save();

        TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'action' => 'assignment_changed',
            'old_value' => $oldAssignee,
            'new_value' => $newAssignee,
        ]);

        return back()->with('success', "Penugasan teknisi tiket diperbarui ke: {$newAssignee}");
    }

    public function applyAiSuggestion(Ticket $ticket): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isEmployee()) {
            abort(403, 'Aksi ini hanya dapat dilakukan oleh Teknisi atau Admin.');
        }

        $changes = [];
        if ($ticket->ai_suggested_priority) {
            $oldPriority = $ticket->priority->label();
            $ticket->priority = TicketPriority::from($ticket->ai_suggested_priority);
            $changes[] = "Prioritas diubah ke {$ticket->priority->label()} (dari {$oldPriority})";
        }

        if ($ticket->ai_suggested_category) {
            $cat = Category::where('name', $ticket->ai_suggested_category)->first();
            if ($cat) {
                $ticket->category_id = $cat->id;
                $changes[] = "Kategori diubah ke {$cat->name}";
            }
        }

        $ticket->save();

        TicketActivity::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'action' => 'ai_applied',
            'old_value' => 'Rekomendasi AI diterapkan teknisi',
            'new_value' => implode(', ', $changes),
        ]);

        return back()->with('success', 'Rekomendasi AI berhasil diterapkan ke tiket!');
    }

    /**
     * Live preview endpoint for creating ticket
     */
    public function previewAi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ]);

        $result = $this->aiService->analyzeTicket($validated['title'], $validated['description']);

        return response()->json($result);
    }
}
