<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    //

    public function showLogin()
    {
        if (Auth::check()) {
            return Auth::user()->isStaff()
                ? redirect('/admin/dashboard')
                : redirect('/reservasi');
        }

        return view('pages.user.login');
    }

    public function showAdminLogin()
    {
        if (Auth::check()) {
            return Auth::user()->isStaff()
                ? redirect('/admin/dashboard')
                : redirect('/reservasi');
        }

        return view('pages.admin.login');
    }

    public function prosesRegister(Request $request)
    {
        $validatedData = $request->validate([
            'nama' => 'required|string|max:255',
            'no_hp' => 'required|string|max:12',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        // Simpan data pengguna ke database
        \App\Models\User::create([
            'nama' => $validatedData['nama'],
            'no_hp' => $validatedData['no_hp'],
            'email' => $validatedData['email'],
            'role' => 'user',
            'password' => bcrypt($validatedData['password']),
        ]);

        return redirect('/login')->with('success', 'Akun berhasil dibuat. Silakan login.');
    }

    public function prosesLogin(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if (Auth::attempt($credentials)) {
            $user = Auth::user();

            // Pisahkan login: Admin & Superadmin tidak diperbolehkan login di halaman user
            if ($user && $user->isStaff()) {
                return $this->logoutWithError(
                    $request,
                    'Akun Admin / Superadmin silakan login melalui halaman Login Admin.'
                );
            }

            if ($user && !$user->isActive()) {
                return $this->logoutWithError(
                    $request,
                    'Akun Anda telah dinonaktifkan. Silakan hubungi Superadmin.'
                );
            }

            $request->session()->regenerate();

            return redirect()->intended('/reservasi')->with(
                'success',
                'Login berhasil. Selamat datang! ' . $user->nama
            );
        }

        return back()->withInput($request->only('email'))->withErrors([
            'email' => 'Email atau password salah.',
        ]);
    }

    public function prosesAdminLogin(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if (Auth::attempt($credentials)) {
            $user = Auth::user();

            // Pisahkan login: User biasa tidak diperbolehkan login di halaman admin
            if (!$user || !$user->isStaff()) {
                return $this->logoutWithError(
                    $request,
                    'Akses ditolak. Halaman ini khusus untuk Admin dan Superadmin.'
                );
            }

            if (!$user->isActive()) {
                return $this->logoutWithError(
                    $request,
                    'Akun Anda telah dinonaktifkan. Silakan hubungi Superadmin.'
                );
            }

            $request->session()->regenerate();

            return redirect('/admin/dashboard')->with(
                'success',
                'Login berhasil. Selamat datang, ' . $user->nama
            );
        }

        return back()->withInput($request->only('email'))->withErrors([
            'email' => 'Email atau password salah.',
        ]);
    }

    private function logoutWithError(Request $request, string $message)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return back()->withInput($request->only('email'))->withErrors([
            'email' => $message,
        ]);
    }

    public function logout(Request $request)
    {
        $wasStaff = Auth::check() && Auth::user()->isStaff();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($wasStaff) {
            return redirect()->route('admin.login')->with('success', 'Anda telah berhasil logout.');
        }

        return redirect()->route('login')->with('success', 'Anda telah berhasil logout.');
    }
}
