<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(): View
    {
        return view('users.index', [
            'pageTitle' => 'Manajemen Pengguna',
            'teams' => Team::orderBy('display_name')->get(),
            'users' => User::with('team')->orderBy('role')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'email' => ['required', 'string', 'max:255', 'unique:users,email'],
            'nip' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'team_id' => ['nullable', 'exists:teams,id'],
            'role' => ['required', 'in:admin,ketua_tim,anggota_tim,kepala'],
            'password' => ['required', 'string', Password::defaults()],
        ], $this->passwordMessages());

        User::create($validated);

        return back()->with('success', 'Pengguna berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username,' . $user->id],
            'email' => ['required', 'string', 'max:255', 'unique:users,email,' . $user->id],
            'nip' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'team_id' => ['nullable', 'exists:teams,id'],
            'role' => ['required', 'in:admin,ketua_tim,anggota_tim,kepala'],
            'is_active' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', Password::defaults()],
        ], $this->passwordMessages());

        if (! filled($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $validated['is_active'] = $request->boolean('is_active');

        $user->update($validated);

        return back()->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        try {
            $user->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), '1451') || str_contains($e->getMessage(), 'foreign key')) {
                return back()->with('error', 'Pengguna tidak dapat dihapus karena masih memiliki data SOP yang terkait.');
            }
            throw $e;
        }

        return back()->with('success', 'Pengguna berhasil dihapus.');
    }

    /**
     * Pesan validasi kata sandi dalam Bahasa Indonesia.
     *
     * @return array<string, string>
     */
    private function passwordMessages(): array
    {
        return [
            'password.min' => 'Kata sandi minimal :min karakter.',
            'password.mixed' => 'Kata sandi harus mengandung huruf besar dan huruf kecil.',
            'password.letters' => 'Kata sandi harus mengandung huruf.',
            'password.numbers' => 'Kata sandi harus mengandung angka.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ];
    }
}
