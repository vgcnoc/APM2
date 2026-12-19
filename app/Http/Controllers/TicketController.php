<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\Customer;
use App\Models\User;
use App\Services\DataScopeService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TicketController extends Controller
{
    private function authorizeTicketAccess(Request $request, ?Ticket $ticket = null): void
    {
        $user = $request->user();
        if (!$user) {
            abort(403, 'Silakan login terlebih dahulu.');
        }

        $roleLower = strtolower(trim((string) $user->role));
        $loginPortal = $request->hasSession() ? (string) $request->session()->get('login_portal', '') : '';

        $portalRoles = ['customer', 'pelanggan', 'reseller', 'biller', 'affiliate'];
        if (in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)
            || in_array($roleLower, $portalRoles, true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($portalRoles) && !$user->isAdmin())) {
            abort(403, 'Akses tiket gangguan hanya untuk staf operasional ISP.');
        }

        $isAdmin = $user->isAdmin()
            || in_array($roleLower, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']));

        if (!$isAdmin && method_exists($user, 'can')) {
            $hasPerm = $user->can('menu_tickets')
                || $user->can('tickets_view')
                || $user->can('tickets_create')
                || $user->can('tickets_update')
                || $user->can('tickets_delete')
                || in_array($roleLower, ['teknisi', 'kepala teknisi', 'maintenance', 'cs', 'customer care', 'manager', 'noc', 'dispatcher', 'auditor', 'management'], true);
            if (!$hasPerm) {
                abort(403, 'Anda tidak memiliki hak akses ke modul Tiket Gangguan.');
            }
        }

        if ($ticket) {
            $scoped = Ticket::whereKey($ticket->id);
            DataScopeService::applyTicketScope($scoped);
            if (!$scoped->exists()) {
                abort(403, 'Anda tidak memiliki akses ke tiket ini.');
            }
        }
    }

    public function index(Request $request)
    {
        $this->authorizeTicketAccess($request);
        $query = Ticket::with(['customer', 'assignee']);

        DataScopeService::applyTicketScope($query);

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('subject', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($qc) use ($search) {
                      $qc->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('priority') && $request->priority != '') {
            $query->where('priority', $request->priority);
        }

        $tickets = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();
        
        return Inertia::render('Tickets/Index', [
            'tickets' => $tickets,
            'customers' => fn () => Customer::excludeTerminatedAndPencabutan()->where('status', 'active')->select('id', 'name', 'customer_code', 'address')->get(),
            'technicians' => function () {
                return User::forAssignment()->where(function($q) {
                    $q->whereHas('roles', fn($r) => $r->whereIn('name', ['teknisi', 'kepala teknisi', 'maintenance', 'teknisi lapangan', 'teknisi tim serbu', 'tim serbu'])->orWhere('name', 'like', '%teknisi%')->orWhere('name', 'like', '%serbu%'))
                      ->orWhereIn('role', ['teknisi', 'kepala teknisi', 'maintenance', 'teknisi lapangan', 'teknisi tim serbu', 'tim serbu'])
                      ->orWhere('role', 'like', '%teknisi%')
                      ->orWhere('role', 'like', '%serbu%');
                })->select('id', 'name')->orderBy('name')->get();
            },
            'filters' => $request->only(['search', 'status', 'priority'])
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeTicketAccess($request);

        $validated = $request->validate([
            'customer_id' => ['required', \Illuminate\Validation\Rule::exists('customers', 'id')->where(function ($q) {
                $companyId = Customer::resolveActiveCompanyId();
                if ($companyId && $companyId !== 'all') {
                    $q->where('company_id', (int) $companyId);
                }
            })],
            'category' => 'required|string',
            'priority' => 'required|in:low,medium,high,critical',
            'subject' => 'required|string|max:255',
            'description' => 'required|string',
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        $validated['status'] = 'open';

        Ticket::create($validated);

        return back()->with('success', 'Tiket gangguan berhasil dibuat.');
    }

    public function update(Request $request, Ticket $ticket)
    {
        $this->authorizeTicketAccess($request, $ticket);

        $validated = $request->validate([
            'category' => 'sometimes|required|string',
            'priority' => 'sometimes|required|in:low,medium,high,critical',
            'status' => 'sometimes|required|in:open,in_progress,resolved,closed',
            'assigned_to' => 'nullable|exists:users,id',
            'subject' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
        ]);

        if (isset($validated['status'])) {
            if ($validated['status'] === 'resolved' && $ticket->status !== 'resolved') {
                $validated['resolved_at'] = now();
            }
            if ($validated['status'] === 'closed' && $ticket->status !== 'closed') {
                $validated['closed_at'] = now();
            }
        }

        $ticket->update($validated);

        return back()->with('success', 'Tiket berhasil diupdate.');
    }

    public function destroy(Ticket $ticket)
    {
        $this->authorizeTicketAccess(request(), $ticket);
        $ticket->delete();
        return back()->with('success', 'Tiket berhasil dihapus.');
    }
}
