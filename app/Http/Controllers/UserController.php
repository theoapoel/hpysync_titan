<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Http\Request;
use App\Services\ErpNextService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query();

        if ($search = $request->get('search')) {
            $query->where(fn($q) => $q->where('name', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%"));
        }

        if ($role = $request->get('role')) {
            $query->where('role', $role);
        }

        $users = $query->orderBy('name')->paginate(20)->withQueryString();

        return view('users.index', compact('users'));
    }

    public function create()
    {
        $roles    = Role::allOrdered();
        $rolePerms = $this->buildRolePermsForJs($roles);
        return view('users.create', compact('roles', 'rolePerms'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'      => 'required|string|max:100',
            'email'     => 'required|email|max:150|unique:users,email',
            'password'  => ['nullable', Password::min(8)],
            'role'      => 'required|exists:roles,name',
            'pin'       => 'nullable|digits:6',
            'is_active' => 'boolean',
        ]);

        User::create([
            'name'      => $request->name,
            'email'     => $request->email,
            'password'  => Hash::make($request->filled('password') ? $request->password : \Illuminate\Support\Str::random(32)),
            'role'      => $request->role,
            'pin'       => $request->filled('pin') ? $request->pin : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('users.index')
            ->with('success', "User {$request->name} berhasil ditambahkan.");
    }

    public function edit(User $user)
    {
        $roles     = Role::allOrdered();
        $rolePerms = $this->buildRolePermsForJs($roles);
        return view('users.edit', compact('user', 'roles', 'rolePerms'));
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'name'      => 'required|string|max:100',
            'email'     => 'required|email|max:150|unique:users,email,' . $user->id,
            'password'  => ['nullable', Password::min(8)],
            'role'      => 'required|exists:roles,name',
            'pin'       => 'nullable|digits:6',
            'is_active' => 'boolean',
        ]);

        if ($user->id === auth()->id() && $request->role !== 'admin') {
            return back()->withErrors(['role' => 'Anda tidak dapat mengubah role akun Anda sendiri.'])->withInput();
        }

        $data = [
            'name'      => $request->name,
            'email'     => $request->email,
            'role'      => $request->role,
            'is_active' => $user->id === auth()->id() ? true : $request->boolean('is_active', true),
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        if ($request->filled('pin')) {
            $data['pin'] = $request->pin;
        } elseif ($request->boolean('clear_pin')) {
            $data['pin'] = null;
        }

        $user->update($data);

        return redirect()->route('users.index')
            ->with('success', "User {$user->name} berhasil diperbarui.");
    }

    public function toggleActive(User $user)
    {
        if ($user->id === auth()->id()) {
            return response()->json(['success' => false, 'error' => 'Tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $user->update(['is_active' => !$user->is_active]);

        return response()->json([
            'success'   => true,
            'is_active' => $user->is_active,
            'message'   => $user->is_active ? "{$user->name} diaktifkan." : "{$user->name} dinonaktifkan.",
        ]);
    }

    /**
     * Tarik user dari ERP HPY. Dicocokkan lewat erp_user_name lalu email.
     * User baru dibuat sebagai cashier dengan password acak (admin wajib
     * mengatur password/PIN sebelum user bisa login). Password ERP tidak ditarik.
     */
    public function pullFromErp(ErpNextService $erp)
    {
        $pageSize = 100;
        $start    = 0;
        $now      = now();
        $stats    = ['created' => 0, 'linked' => 0, 'updated' => 0, 'deactivated' => 0, 'skipped' => 0];

        do {
            $result = $erp->pullUsers($pageSize, $start);

            if (!$result['success']) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Gagal menarik user dari ERP HPY: ' . ($result['error'] ?? 'Koneksi gagal.'),
                ], 500);
            }

            $rows = $result['data'];

            foreach ($rows as $row) {
                $erpName = trim((string) ($row['name'] ?? ''));
                $email   = strtolower(trim((string) ($row['email'] ?? '') ?: $erpName));
                $enabled = (bool) ($row['enabled'] ?? false);

                if ($erpName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $stats['skipped']++;
                    continue;
                }

                $user = User::where('erp_user_name', $erpName)->first()
                    ?? User::where('email', $email)->first();

                if (!$user) {
                    if (!$enabled) {
                        $stats['skipped']++;
                        continue;
                    }

                    User::create([
                        'name'          => Str::limit($row['full_name'] ?? $email, 100, ''),
                        'email'         => $email,
                        'erp_user_name' => $erpName,
                        'erp_last_sync' => $now,
                        'password'      => Hash::make(Str::random(40)),
                        'role'          => 'cashier',
                        'pin'           => null,
                        'is_active'     => true,
                    ]);
                    $stats['created']++;
                    continue;
                }

                $data = ['erp_user_name' => $erpName, 'erp_last_sync' => $now];

                // User yang dinonaktifkan di ERP ikut nonaktif di POS (kecuali akun sendiri).
                // Sebaliknya tidak otomatis diaktifkan: admin POS mungkin sengaja menonaktifkannya.
                if (!$enabled && $user->is_active && $user->id !== auth()->id()) {
                    $data['is_active'] = false;
                    $stats['deactivated']++;
                }

                $user->erp_user_name ? $stats['updated']++ : $stats['linked']++;
                $user->update($data);
            }

            $start += $pageSize;
        } while (count($rows) === $pageSize);

        $message = "{$stats['created']} user baru, {$stats['linked']} user lokal ditautkan, "
            . "{$stats['updated']} diperbarui, {$stats['deactivated']} dinonaktifkan.";

        if ($stats['created'] > 0) {
            $message .= ' Atur password/PIN user baru sebelum dipakai login.';
        }

        return response()->json(['success' => true, 'message' => $message, 'stats' => $stats]);
    }

    private function buildRolePermsForJs($roles): array
    {
        $modules = array_keys(RolePermission::modules());
        $result  = [];
        foreach ($roles as $role) {
            if ($role->name === 'admin') {
                $result[$role->name] = array_fill_keys($modules, true);
            } else {
                $perms = RolePermission::forRole($role->name);
                $result[$role->name] = array_fill_keys($modules, false);
                foreach ($modules as $m) {
                    $result[$role->name][$m] = (bool) ($perms[$m] ?? false);
                }
            }
        }
        return $result;
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak dapat menghapus akun Anda sendiri.');
        }

        if ($user->transactions()->exists()) {
            return back()->with('error', "User {$user->name} memiliki data transaksi dan tidak dapat dihapus. Nonaktifkan saja.");
        }

        $name = $user->name;
        $user->delete();

        return redirect()->route('users.index')
            ->with('success', "User {$name} berhasil dihapus.");
    }
}
