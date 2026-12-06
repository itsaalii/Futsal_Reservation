@extends('layouts.app')

@section('title', 'Login Admin & Owner | Jaya Futsal')

@section('content')
  <div class="min-h-screen bg-paper flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8 relative overflow-hidden">
    <!-- Subtle Background Ornaments -->
    <div class="absolute -top-24 -right-24 w-96 h-96 rounded-full bg-indigo-300/30 blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-24 -left-24 w-96 h-96 rounded-full bg-primary-300/25 blur-3xl pointer-events-none"></div>

    <div class="sm:mx-auto sm:w-full sm:max-w-md relative z-10">
      <!-- Brand Logo -->
      <a href="{{ url('/') }}" class="flex items-center justify-center gap-2.5 mb-6 group">
        <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-[#1E2A78] to-[#2F6BFF] text-white flex items-center justify-center shadow-md shadow-blue-900/20 group-hover:scale-105 transition-transform">
          <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
          </svg>
        </div>
        <div class="text-left">
          <span class="text-2xl font-black text-ink tracking-tight block leading-none">Jaya Futsal</span>
          <span class="text-xs font-bold text-[#1E2A78] uppercase tracking-widest">Management Hub</span>
        </div>
      </a>

      <!-- Admin Auth Glass Card -->
      <div class="bg-white/75 backdrop-blur-2xl rounded-3xl border border-white/90 p-8 sm:p-10 shadow-[0_20px_50px_rgba(30,42,120,0.1)]">
        <div class="mb-6">
          <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-[#1E2A78]/10 text-[#1E2A78] uppercase tracking-wider mb-3">
            <span class="w-1.5 h-1.5 rounded-full bg-[#2F6BFF]"></span>
            Portal Petugas &amp; Owner
          </span>
          <h2 class="text-2xl font-black text-[#12162B] tracking-tight">Login Admin / Superadmin</h2>
          <p class="text-xs sm:text-sm text-[#5B6478] mt-1">
            Khusus staf pengelola lapangan (Admin) dan pemilik (Superadmin).
          </p>
        </div>

        @if (session('success'))
          <div class="mb-5 bg-emerald-500/10 border border-emerald-300/40 text-emerald-700 rounded-2xl p-4 text-xs font-semibold">
            {{ session('success') }}
          </div>
        @endif

        @if (session('error'))
          <div class="mb-5 bg-rose-500/10 border border-rose-300/40 text-[#EF4F5F] rounded-2xl p-4 text-xs font-semibold">
            {{ session('error') }}
          </div>
        @endif

        @if ($errors->any())
          <div class="mb-5 bg-rose-500/10 border border-rose-300/40 text-[#EF4F5F] rounded-2xl p-4 text-xs">
            <ul class="list-disc pl-4 space-y-1 mb-0">
              @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        <form class="space-y-4" method="POST" action="{{ route('admin.proses-login') }}">
          @csrf

          <div>
            <label class="block text-xs font-bold text-[#5B6478] uppercase tracking-wider mb-1.5" for="adminEmail">
              Email Petugas / Owner <span class="text-[#EF4F5F]">*</span>
            </label>
            <input class="w-full px-4 py-3 rounded-xl border border-slate-200/80 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30 focus:border-[#2F6BFF] bg-white/80"
                   id="adminEmail" type="email" name="email" value="{{ old('email') }}" required placeholder="admin@gmail.com" autofocus />
          </div>

          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label class="block text-xs font-bold text-[#5B6478] uppercase tracking-wider" for="adminPassword">
                Kata Sandi <span class="text-[#EF4F5F]">*</span>
              </label>
            </div>
            <div class="relative">
              <input class="w-full pl-4 pr-11 py-3 rounded-xl border border-slate-200/80 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30 focus:border-[#2F6BFF] bg-white/80"
                     id="adminPassword" type="password" name="password" required placeholder="Masukkan kata sandi" />
              <button type="button" class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-[#8A93A6] hover:text-[#12162B] transition" onclick="toggleAdminPasswordVisibility()">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
              </button>
            </div>
          </div>

          <div class="pt-2">
            <button class="w-full py-3.5 px-4 rounded-xl text-sm font-bold bg-[#1E2A78] hover:bg-[#2F6BFF] text-white transition shadow-md shadow-blue-900/20" type="submit">
              Masuk ke Panel Manajemen
            </button>
          </div>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-200/60 text-center text-xs text-[#5B6478]">
          Bukan petugas?
          <a href="{{ route('login') }}" class="font-bold text-[#2F6BFF] hover:underline ml-1">
            Login Pelanggan di sini
          </a>
        </div>
      </div>

      <div class="text-center mt-6">
        <a href="{{ url('/') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#5B6478] hover:text-[#12162B] transition">
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
          </svg>
          <span>Kembali ke Halaman Depan</span>
        </a>
      </div>
    </div>
  </div>

  @push('scripts')
    <script>
      function toggleAdminPasswordVisibility() {
        const input = document.getElementById('adminPassword');
        input.type = input.type === 'password' ? 'text' : 'password';
      }
    </script>
  @endpush
@endsection
