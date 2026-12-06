@extends('layouts.admin')

@section('title', 'SOP & Info Gaji | Jaya Futsal')

@section('content')
  @include('partials.admin.header', [
    'title' => 'SOP Penggajian & Info Gaji',
    'active' => 'sop-penggajian',
  ])

  <main class="flex-1 p-4 sm:p-6 lg:p-8 space-y-6">
    @if(session('success'))
      <div class="bg-emerald-500/10 border border-emerald-500/30 text-emerald-800 rounded-2xl p-4 flex items-center gap-3 text-sm">
        <svg class="w-5 h-5 text-[#22B14C] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <span>{{ session('success') }}</span>
      </div>
    @endif

    @if($errors->any())
      <div class="bg-rose-500/10 border border-rose-500/30 text-rose-800 rounded-2xl p-4 text-sm">
        <div class="font-bold mb-1">Gagal memperbarui SOP:</div>
        <ul class="list-disc pl-4 space-y-1">
          @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    <!-- Header Banner SOP -->
    <section class="glass-card p-5 sm:p-7">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-start gap-3.5">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-[#2F6BFF] to-[#3A4BD1] text-white flex items-center justify-center shrink-0 shadow-md shadow-blue-500/20">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
          </div>
          <div>
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-primary-100 text-[#2F6BFF] border border-primary-200 mb-1.5">
              <span>Panduan Resmi Operasional</span>
            </div>
            <h2 class="text-lg sm:text-xl font-extrabold text-[#12162B]">{{ $sop->judul }}</h2>
            <p class="text-xs sm:text-sm text-[#5B6478] mt-0.5">
              Pedoman resmi absensi shift RFID, komponen pendapatan, potongan ketidakhadiran, serta prosedur pembayaran gaji pegawai.
            </p>
            @if($sop->updated_at)
              <p class="text-[11px] text-[#8A93A6] mt-1">
                Terakhir diperbarui: {{ $sop->updated_at->translatedFormat('d F Y, H:i') }}
                @if($sop->editor)
                  oleh {{ $sop->editor->nama }}
                @endif
              </p>
            @endif
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 self-start sm:self-auto shrink-0">
          <a href="{{ route('admin.shift') }}" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-white/75 hover:bg-white text-[#12162B] border border-white/80 transition shadow-2xs">
            Lihat Jadwal Shift
          </a>
          @if($user->isSuperAdmin())
            <button type="button" onclick="openModal('modalEditSop')" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold bg-[#2F6BFF] hover:bg-[#3A4BD1] text-white transition shadow-sm shadow-blue-500/25 inline-flex items-center gap-1.5">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
              </svg>
              <span>Edit SOP</span>
            </button>
            <a href="{{ route('admin.penggajian') }}" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-slate-900 hover:bg-slate-800 text-white transition">
              Kelola Penggajian
            </a>
          @endif
        </div>
      </div>
    </section>

    <!-- Skema Gaji Pribadi Pegawai -->
    <section class="space-y-3">
      <div class="flex items-center justify-between px-1">
        <h3 class="text-xs font-extrabold text-[#5B6478] uppercase tracking-wider">Skema Gaji & Ketentuan Akun Anda ({{ $user->nama }})</h3>
        <span class="text-xs text-[#5B6478]">
          Penugasan: <strong class="text-[#12162B]">{{ $user->lapangan ? $user->lapangan->nama : ($user->isSuperAdmin() ? 'Semua Lapangan (Owner)' : 'Umum / Rotasi') }}</strong>
        </span>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="glass-card p-5">
          <span class="text-xs font-bold text-[#5B6478] uppercase tracking-wider block">Gaji Pokok / Bulan</span>
          <div class="mt-2 text-2xl font-extrabold text-[#12162B]">
            Rp {{ number_format($user->gaji_pokok ?: 2500000, 0, ',', '.') }}
          </div>
          <p class="text-[11px] text-[#8A93A6] mt-1">Gaji dasar sebelum potongan</p>
        </div>

        <div class="glass-card p-5">
          <span class="text-xs font-bold text-[#5B6478] uppercase tracking-wider block">Tunjangan Tetap</span>
          <div class="mt-2 text-2xl font-extrabold text-[#12162B]">
            Rp {{ number_format($user->tunjangan ?: 300000, 0, ',', '.') }}
          </div>
          <p class="text-[11px] text-[#8A93A6] mt-1">Tunjangan tetap bulanan</p>
        </div>

        <div class="bg-emerald-500/10 backdrop-blur-md rounded-2xl border border-emerald-300/40 p-5 shadow-2xs">
          <span class="text-xs font-bold text-[#22B14C] uppercase tracking-wider block">Insentif / Shift Hadir</span>
          <div class="mt-2 text-2xl font-extrabold text-[#22B14C]">
            + Rp {{ number_format($user->tarif_per_shift ?: 50000, 0, ',', '.') }}
          </div>
          <p class="text-[11px] text-[#22B14C]/80 mt-1">Per kehadiran terverifikasi RFID</p>
        </div>

        <div class="bg-rose-500/10 backdrop-blur-md rounded-2xl border border-rose-300/40 p-5 shadow-2xs">
          <span class="text-xs font-bold text-[#EF4F5F] uppercase tracking-wider block">Potongan Alpha / Shift</span>
          <div class="mt-2 text-2xl font-extrabold text-[#EF4F5F]">
            - Rp {{ number_format($user->potongan_absen ?? 50000, 0, ',', '.') }}
          </div>
          <p class="text-[11px] text-[#EF4F5F]/80 mt-1">Memotong gaji pokok bila tidak masuk shift</p>
        </div>
      </div>
    </section>

    <!-- Isi SOP Penggajian (4 Kartu Aturan) -->
    <section class="grid grid-cols-1 lg:grid-cols-2 gap-5">
      <div class="glass-card p-5 sm:p-6 space-y-3">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-blue-500/10 text-[#2F6BFF] border border-blue-500/20 flex items-center justify-center shrink-0">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 004 11m0 0a8 8 0 002.83 6.13" />
            </svg>
          </div>
          <h3 class="text-base font-extrabold text-[#12162B]">1. Ketentuan Absensi & Shift</h3>
        </div>
        <div class="text-xs sm:text-sm text-[#5B6478] leading-relaxed whitespace-pre-line bg-white/55 rounded-xl p-4 border border-white/75">{{ $sop->aturan_absensi }}</div>
      </div>

      <div class="glass-card p-5 sm:p-6 space-y-3">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-[#22B14C] border border-emerald-500/20 flex items-center justify-center shrink-0">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
          </div>
          <h3 class="text-base font-extrabold text-[#12162B]">2. Komponen & Rumus Gaji</h3>
        </div>
        <div class="text-xs sm:text-sm text-[#5B6478] leading-relaxed whitespace-pre-line bg-white/55 rounded-xl p-4 border border-white/75">{{ $sop->aturan_komponen_gaji }}</div>
      </div>

      <div class="glass-card p-5 sm:p-6 space-y-3">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-rose-500/10 text-[#EF4F5F] border border-rose-500/20 flex items-center justify-center shrink-0">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
          </div>
          <h3 class="text-base font-extrabold text-[#12162B]">3. Aturan Potongan Tidak Masuk Shift</h3>
        </div>
        <div class="text-xs sm:text-sm text-[#5B6478] leading-relaxed whitespace-pre-line bg-white/55 rounded-xl p-4 border border-white/75">{{ $sop->aturan_potongan }}</div>
      </div>

      <div class="glass-card p-5 sm:p-6 space-y-3">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-amber-500/10 text-[#F5A524] border border-amber-500/20 flex items-center justify-center shrink-0">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
          </div>
          <h3 class="text-base font-extrabold text-[#12162B]">4. Jadwal & Prosedur Pembayaran</h3>
        </div>
        <div class="text-xs sm:text-sm text-[#5B6478] leading-relaxed whitespace-pre-line bg-white/55 rounded-xl p-4 border border-white/75">{{ $sop->jadwal_pembayaran }}</div>
      </div>
    </section>

    @if(!empty($sop->catatan_tambahan))
      <section class="glass-card p-4 sm:p-5 border-l-4 border-l-[#2F6BFF]">
        <div class="text-xs font-extrabold text-[#2F6BFF] uppercase tracking-wider mb-1">Catatan Tambahan</div>
        <p class="text-xs sm:text-sm text-[#5B6478] leading-relaxed whitespace-pre-line">{{ $sop->catatan_tambahan }}</p>
      </section>
    @endif

    <!-- Riwayat Slip Gaji Pribadi -->
   
  </main>

  @if($user->isSuperAdmin())
    <!-- Modal Edit SOP Penggajian (Superadmin Only) -->
    <div id="modalEditSop" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
      <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl relative max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
          <div>
            <h3 class="font-bold text-lg text-[#12162B]">Edit SOP Penggajian Pegawai</h3>
            <p class="text-xs text-[#5B6478]">Perubahan akan langsung terlihat oleh seluruh pegawai pada menu SOP & Info Gaji.</p>
          </div>
          <button type="button" onclick="closeModal('modalEditSop')" class="p-1 rounded-lg text-slate-400 hover:text-[#12162B] hover:bg-slate-100 transition">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <form action="{{ route('admin.sop-penggajian.update') }}" method="POST" class="mt-4 space-y-4">
          @csrf
          @method('PUT')

          <div>
            <label class="block text-xs font-bold text-[#12162B] mb-1">Judul SOP</label>
            <input type="text" name="judul" value="{{ old('judul', $sop->judul) }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30" />
          </div>

          <div>
            <label class="block text-xs font-bold text-[#12162B] mb-1">1. Ketentuan Absensi & Shift</label>
            <textarea name="aturan_absensi" rows="4" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30">{{ old('aturan_absensi', $sop->aturan_absensi) }}</textarea>
          </div>

          <div>
            <label class="block text-xs font-bold text-[#12162B] mb-1">2. Komponen & Rumus Gaji</label>
            <textarea name="aturan_komponen_gaji" rows="4" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30">{{ old('aturan_komponen_gaji', $sop->aturan_komponen_gaji) }}</textarea>
          </div>

          <div>
            <label class="block text-xs font-bold text-[#12162B] mb-1">3. Aturan Potongan Tidak Masuk Shift</label>
            <textarea name="aturan_potongan" rows="4" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30">{{ old('aturan_potongan', $sop->aturan_potongan) }}</textarea>
          </div>

          <div>
            <label class="block text-xs font-bold text-[#12162B] mb-1">4. Jadwal & Prosedur Pembayaran</label>
            <textarea name="jadwal_pembayaran" rows="4" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30">{{ old('jadwal_pembayaran', $sop->jadwal_pembayaran) }}</textarea>
          </div>

          <div>
            <label class="block text-xs font-bold text-[#12162B] mb-1">Catatan Tambahan (Opsional)</label>
            <textarea name="catatan_tambahan" rows="2" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#2F6BFF]/30">{{ old('catatan_tambahan', $sop->catatan_tambahan) }}</textarea>
          </div>

          <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
            <button type="button" onclick="closeModal('modalEditSop')" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 transition">
              Batal
            </button>
            <button type="submit" class="px-5 py-2 rounded-xl text-xs sm:text-sm font-bold bg-[#2F6BFF] hover:bg-[#3A4BD1] text-white transition shadow-sm">
              Simpan Perubahan SOP
            </button>
          </div>
        </form>
      </div>
    </div>
  @endif
@endsection
