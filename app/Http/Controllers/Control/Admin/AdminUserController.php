<?php

namespace App\Http\Controllers\Control\Admin;

use App\Http\Controllers\Controller;
use App\Models\Control\AuditTrail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class AdminUserController extends Controller
{
    /**
     * Display unified system audit trail / activity history (Log Aktivitas).
     * Ultra-fast indexed query, zero heavy stock mutations.
     */
    public function auditTrails(Request $request)
    {
        $query = AuditTrail::with('user:id,name,role')
            ->select(['id', 'user_id', 'action', 'description', 'auditable_type', 'auditable_id', 'performed_at'])
            ->latest('performed_at');

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($sub) use ($s) {
                $sub->where('description', 'like', "%{$s}%")
                    ->orWhere('action', 'like', "%{$s}%")
                    ->orWhereHas('user', fn($qu) => $qu->where('name', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('role')) {
            $query->whereHas('user', fn($qu) => $qu->where('role', $request->role));
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('performed_at', [
                "{$request->start_date} 00:00:00",
                "{$request->end_date} 23:59:59"
            ]);
        }

        $audits = $query->paginate(10)->withQueryString();

        $todayStart = Carbon::today()->startOfDay();
        $kpi = [
            'total' => AuditTrail::count(),
            'today' => AuditTrail::where('performed_at', '>=', $todayStart)->count(),
            'active_users' => AuditTrail::distinct('user_id')->count('user_id'),
            'critical' => AuditTrail::where(function ($q) {
                $q->where('action', 'like', '%DELETE%')
                  ->orWhere('action', 'like', '%REJECT%')
                  ->orWhere('description', 'like', '%harga%');
            })->count(),
        ];

        return Inertia::render('Control/Admin/ActivityLogs', [
            'audits' => $audits,
            'kpi' => $kpi,
            'filters' => $request->only(['search', 'role', 'start_date', 'end_date'])
        ]);
    }

    /**
     * Redirect legacy stock logs route to Activity Logs.
     */
    public function stockLogs(Request $request)
    {
        return redirect()->route('control.admin.audit-trails', $request->query());
    }

    /**
     * Display list of users/staff.
     */
    public function users()
    {
        return Inertia::render('Control/Admin/Users', [
            'users' => User::latest()->paginate(15),
        ]);
    }

    /**
     * Store a newly created user/staff account.
     */
    public function storeUser(Request $request)
    {
        $v = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users',
            'role' => 'required|in:admin,apoteker,kasir',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $v['name'],
            'email' => $v['email'],
            'role' => $v['role'],
            'password' => Hash::make($v['password']),
        ]);

        AuditTrail::log($request->user()->id, 'CREATE_USER', "Tambah user baru: {$user->name} ({$user->role})", User::class, $user->id);

        return redirect()->back()->with('success', 'User berhasil ditambahkan.');
    }

    /**
     * Update user/staff information.
     */
    public function updateUser(Request $request, User $user)
    {
        $v = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'role' => 'required|in:admin,apoteker,kasir',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        $old = $user->toArray();
        $user->update([
            'name' => $v['name'],
            'email' => $v['email'],
            'role' => $v['role'],
        ]);

        if (!empty($v['password'])) {
            $user->update(['password' => Hash::make($v['password'])]);
        }

        AuditTrail::log($request->user()->id, 'UPDATE_USER', "Update user: {$user->name}", User::class, $user->id, $old, $v);

        return redirect()->back()->with('success', 'User berhasil diperbarui.');
    }

    /**
     * Remove a user/staff account.
     */
    public function destroyUser(Request $request, User $user)
    {
        if ($request->user()->id === $user->id) {
            return redirect()->back()->with('error', 'Anda tidak bisa menghapus diri sendiri.');
        }

        $name = $user->name;
        $user->delete();

        AuditTrail::log($request->user()->id, 'DELETE_USER', "Hapus user: {$name}");

        return redirect()->back()->with('success', 'User berhasil dihapus.');
    }
}
