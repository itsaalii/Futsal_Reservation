@extends('layouts.app')

@section('title', 'Dashboard Reservasi | Jaya Futsal')
@section('body-class', 'page-reservasi')

@section('content')
    @include('partials.user.reservasi-navbar')

    @push('styles')
        <style>
            #btnToConfirm {
                transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            }
            #btnToConfirm:hover:not(:disabled) {
                transform: translateY(-2px);
                box-shadow: 0 12px 24px -4px rgba(47, 107, 255, 0.45);
            }
            #btnToConfirm:hover:not(:disabled) i {
                transform: translateX(4px);
            }
            #btnToConfirm i {
                transition: transform 0.2s ease;
            }
        </style>
    @endpush

    @push('scripts')
        <script>
            toastr.options = {
                closeButton: true,
                progressBar: true,
                positionClass: 'toast-top-right',
                timeOut: 3000
            };

            @if (session('success'))
                toastr.success(@json(session('success')));
            @endif
            
            @if(session('error'))
                toastr.error(@json(session('error')));
            @endif

            @if(!empty($expiredMessage))
                toastr.error(@json($expiredMessage), 'Reservasi Kadaluarsa', { timeOut: 8000 });
            @endif

            // Fungsi untuk menangani reservasi yang sudah kadaluarsa (batas waktu habis)
            // Membatalkan reservasi via API lalu reload halaman agar user kembali ke step 1
            let isHandlingExpiry = false;
            async function handleExpiredReservation(reservasiId) {
                if (isHandlingExpiry) return; // Cegah pemanggilan berulang
                isHandlingExpiry = true;

                // Disable tombol agar user tidak bisa klik saat proses redirect
                const btnBayar = document.getElementById('btnBayar');
                const btnBack = document.getElementById('btnBackToStep2');
                if (btnBayar) btnBayar.disabled = true;
                if (btnBack) btnBack.disabled = true;

                try {
                    const csrfToken = document.querySelector('input[name="_token"]')?.value
                        || document.querySelector('meta[name="csrf-token"]')?.content;

                    await fetch(`{{ url('/reservasi') }}/${reservasiId}/batal`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json'
                        }
                    });
                } catch (err) {
                    console.error('Gagal membatalkan reservasi kadaluarsa:', err);
                }

                // Reload halaman setelah jeda singkat agar user bisa membaca pesan
                setTimeout(() => {
                    window.location.href = '{{ route("reservasi.index") }}';
                }, 2000);
            }

            // Logika menampilkan QRIS
            let countdownIntervalId = null;
            window.startPaymentCountdown = function(expiryTimeMs, rId) {
                const countdownBox = document.getElementById('paymentCountdown');
                if (!countdownBox) return;
                const timerText = countdownBox.querySelector('[data-countdown-text]');
                countdownBox.classList.remove('d-none');
                
                if (countdownIntervalId) clearInterval(countdownIntervalId);

                const updateCountdown = () => {
                    const now = Date.now();
                    const diff = expiryTimeMs - now;

                    if (diff <= 0) {
                        if (timerText) timerText.textContent = 'Waktu pembayaran habis. Membatalkan...';
                        handleExpiredReservation(rId);
                        return false;
                    }

                    const totalSeconds = Math.floor(diff / 1000);
                    const hours = Math.floor(totalSeconds / 3600);
                    const minutes = Math.floor((totalSeconds % 3600) / 60);
                    const seconds = totalSeconds % 60;

                    if (timerText) timerText.textContent = `Sisa waktu: ${hours}j ${minutes}m ${seconds}d`;
                    return true;
                };

                updateCountdown();
                countdownIntervalId = setInterval(() => {
                    if (!updateCountdown()) {
                        clearInterval(countdownIntervalId);
                    }
                }, 1000);
            };

            // Helper update total pembayaran di Step 3 (termasuk tax Rp1.000 untuk QRIS Dinamis)
            window.BASE_PAYMENT_TOTAL = {{ $unpaidReservasi ? (int) $unpaidReservasi->total_harga : 0 }};
            window.updateStep3PaymentTotals = function(baseTotal) {
                if (typeof baseTotal === 'number' && !isNaN(baseTotal)) {
                    window.BASE_PAYMENT_TOTAL = baseTotal;
                }
                const base = Number(window.BASE_PAYMENT_TOTAL || 0);
                const metode = document.getElementById('metodeBayar')?.value || 'Transfer Bank';
                const tax = (metode === 'QRIS Dinamis') ? 1000 : 0;
                const grandTotal = base + tax;

                const fmt = (n) => "Rp" + new Intl.NumberFormat("id-ID").format(n);

                const subtotalEl = document.getElementById('subtotalPembayaranDisplay');
                const taxRow = document.getElementById('taxQrisDinamisRow');
                const totalEl = document.getElementById('totalPembayaranDisplay');
                const dinamisNominalEl = document.getElementById('qrisDinamisNominal');

                if (subtotalEl) subtotalEl.textContent = fmt(base);
                if (taxRow) taxRow.classList.toggle('d-none', tax === 0);
                if (totalEl) totalEl.textContent = fmt(grandTotal);
                if (dinamisNominalEl) dinamisNominalEl.textContent = fmt(grandTotal);
            };

            function copyRekening(text) {
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text).then(() => {
                        toastr.success('Nomor rekening disalin: ' + text);
                    });
                }
            }

            document.addEventListener("DOMContentLoaded", function() {
                const mtBayar = document.getElementById("metodeBayar");
                const transferBox = document.getElementById("transferBox");
                const qrisStatisBox = document.getElementById("qrisStatisBox");
                const qrisDinamisBox = document.getElementById("qrisDinamisBox");
                const uploadProofContainer = document.getElementById("uploadProofContainer");
                const btnBayarText = document.getElementById("btnBayarText");

                function updatePaymentMethodUI() {
                    if (!mtBayar) return;
                    const val = mtBayar.value;

                    transferBox?.classList.toggle("d-none", val !== "Transfer Bank");
                    qrisStatisBox?.classList.toggle("d-none", val !== "QRIS Statis");
                    qrisDinamisBox?.classList.toggle("d-none", val !== "QRIS Dinamis");
                    uploadProofContainer?.classList.toggle("d-none", val === "QRIS Dinamis");

                    if (btnBayarText) {
                        btnBayarText.textContent = (val === "QRIS Dinamis")
                            ? "Bayar Sekarang (Verifikasi Otomatis)"
                            : "Upload Bukti & Bayar";
                    }

                    window.updateStep3PaymentTotals();
                }

                if (mtBayar) {
                    mtBayar.addEventListener("change", updatePaymentMethodUI);
                    updatePaymentMethodUI();
                }

                // Cek jika ada unfinished payment saat render awal
                const unpaidId = "{{ $unpaidReservasi ? $unpaidReservasi->id : '' }}";
                const unpaidTotal = Number("{{ $unpaidReservasi ? (int) $unpaidReservasi->total_harga : 0 }}");

                if (unpaidId) {
                    window.BASE_PAYMENT_TOTAL = unpaidTotal;
                    if (typeof setSummary === 'function') {
                        setSummary('Menunggu Pembayaran', unpaidTotal);
                    }

                    window.currentUnpaidId = unpaidId;
                    window.updateStep3PaymentTotals(unpaidTotal);

                    // Otomatis buka step ke 3
                    if (typeof setStep === 'function' && typeof setMaxStep === 'function') {
                        setMaxStep(3);
                        setStep(3);
                    }

                    const countdownBox = document.getElementById('paymentCountdown');
                    if (countdownBox) {
                        const expiry = countdownBox.getAttribute('data-expiry');
                        if (expiry && new Date(expiry).getTime() > Date.now()) {
                            window.startPaymentCountdown(new Date(expiry).getTime(), unpaidId);
                        } else if (expiry && new Date(expiry).getTime() <= Date.now()) {
                            handleExpiredReservation(unpaidId);
                        }
                    }
                }
            });
        </script>
    @endpush
    <main class="py-4 py-lg-5">
        <div class="container">
            <section class="mb-4">
                <div class="pitch-banner">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <p class="section-kicker mb-2">Reservasi Futsal</p>
                            <h1 class="h3 mb-1">Siapkan Jadwal, Atur Lapangan, Gas Main</h1>
                            <p class="mb-0 text-dark-70">
                                Lihat slot kosong, isi detail tim, dan lanjutkan pembayaran tanpa ribet.
                            </p>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="badge text-bg-dark">Lapangan Ada</span>
                            <div class="pitch-visual">
                                <img class="pitch-img" src="{{ asset('assets/img/futsal-pitch.svg') }}"
                                    alt="Ilustrasi lapangan futsal" />
                            </div>
                        </div>
                    </div>
                    <div class="pitch-steps">
                        <span class="pitch-step">1. Pilih Jadwal</span>
                        <span class="pitch-step">2. Konfirmasi Pesanan</span>
                        <span class="pitch-step">3. Pembayaran</span>
                        <span class="pitch-step">4. Status Booking</span>
                    </div>
                </div>
            </section>
            <section class="mb-4 mb-lg-5">
                <div class="panel-box">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h2 class="h4 mb-0">Form Pemesanan Lapangan</h2>
                        <span class="badge text-bg-dark">Step by Step</span>
                    </div>
                    <p class="text-dark-70 mb-3 booking-caption">
                        Ikuti urutan ini: isi jadwal, cek ringkasan otomatis, lalu konfirmasi dan lakukan
                        pembayaran.
                        <br>
                        <span class="text-secondary">
                            <i class="bi bi-clock"></i> Jam Operasional: <strong>07:00 - 23:00</strong> |
                            <i class="bi bi-sun"></i> Pagi (07:00-17:00): <strong>Rp60.000/jam</strong> |
                            <i class="bi bi-moon-stars"></i> Malam (17:00-23:00): <strong>Rp70.000/jam</strong>
                        </span>
                        @if(Auth::user() && Auth::user()->membership_status === 'active' && Auth::user()->status_member == 1)
                            <br><span class="text-success fw-bold"><i class="bi bi-tags-fill"></i> Member Aktif!
                                @if(!Auth::user()->membership_free_hour_used)
                                    Anda memiliki <u>FREE 1 JAM</u> (voucher sekali pakai) + <u>Diskon 15%</u> yang akan otomatis diterapkan.
                                @else
                                    Voucher free 1 jam sudah digunakan. <u>Diskon 15%</u> tetap aktif setiap reservasi.
                                @endif
                            </span>
                        @endif
                    </p>
                    <div class="steps-wrap mb-4" id="bookingSteps">
                        <button class="step-item active" id="step-1" type="button" data-step="1">
                            1. Pilih Jadwal
                        </button>
                        <button class="step-item" id="step-2" type="button" data-step="2" disabled>
                            2. Konfirmasi Pesanan
                        </button>
                        <button class="step-item" id="step-3" type="button" data-step="3" disabled>
                            3. Pembayaran
                        </button>
                        <button class="step-item" id="step-4" type="button" data-step="4" disabled>
                            4. Status Booking
                        </button>
                    </div>

            

                    <div class="row g-4 booking-layout" id="bookingFlow">
                        <div class="col-lg-12">
                            <div class="step-panel is-active" data-step="1">
                                <form class="row g-3" id="bookingForm">
                                    @csrf
                                    <input type="hidden" id="reservasiId" value="{{ $unpaidReservasi ? $unpaidReservasi->id : '' }}">
                                    <input type="hidden" id="id_jadwal" name="id_jadwal" value="1">
                                    <div class="col-12 mb-3">
                                        @if($unpaidReservasi)
                                            <div class="alert alert-danger mb-0">
                                                <strong>Menunggu Pembayaran!</strong> Anda memiliki pesanan yang belum dibayar. <br>
                                                Silakan selesaikan pembayaran terlebih dahulu pada langkah Pembayaran sebelum membuat jadwal baru.
                                            </div>
                                        @else
                                            <div class="form-hint-card">
                                                <strong>Mulai dari sini:</strong>
                                                @guest
                                                    isi identitas singkat (tanpa perlu buat akun), pilih lapangan, tanggal, dan jam main.
                                                @else
                                                    isi tanggal, jam, dan durasi. Ringkasan pesanan akan muncul di langkah berikutnya.
                                                @endguest
                                            </div>
                                        @endif
                                    </div>
                                    <div class="col-12">
                                        <div class="booking-input-group row g-3">
                                            @guest
                                                <div class="col-12">
                                                    <div class="p-3 rounded-3 bg-primary-50 border border-primary-200 d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                                                        <span>
                                                            <i class="bi bi-person-check-fill text-primary me-1"></i>
                                                            <strong>Booking Tanpa Akun:</strong> Cukup isi nama &amp; nomor WhatsApp Anda, tidak perlu mendaftar akun.
                                                        </span>
                                                        <a href="{{ route('login') }}" class="text-primary fw-bold text-decoration-none">Punya akun Member? Login</a>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-semibold" for="namaPemesan">
                                                        Nama Pemesan / Tim <span class="text-danger">*</span>
                                                    </label>
                                                    <input type="text" class="form-control" id="namaPemesan" name="nama_pemesan"
                                                        value="{{ $unpaidReservasi ? $unpaidReservasi->nama_pemesan : old('nama_pemesan') }}"
                                                        placeholder="Contoh: Budi / Tim Garuda"
                                                        {{ $unpaidReservasi ? 'disabled' : 'required' }} />
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-semibold" for="noHpPemesan">
                                                        No. WhatsApp / HP <span class="text-danger">*</span>
                                                    </label>
                                                    <input type="text" class="form-control" id="noHpPemesan" name="no_hp_pemesan"
                                                        value="{{ $unpaidReservasi ? $unpaidReservasi->no_hp_pemesan : old('no_hp_pemesan') }}"
                                                        placeholder="Contoh: 081234567890"
                                                        {{ $unpaidReservasi ? 'disabled' : 'required' }} />
                                                </div>
                                            @endguest
                                            <div class="col-12">
                                                <label class="form-label fw-bold mb-2">
                                                    Pilih Lapangan Futsal <span class="text-danger">*</span>
                                                </label>
                                                <div class="row g-2" id="courtSelectorContainer">
                                                    @foreach($lapangans as $idx => $lap)
                                                        @php
                                                            $isActiveCourt = ($unpaidReservasi ? $unpaidReservasi->id_lapangan == $lap->id : $idx === 0);
                                                        @endphp
                                                        <div class="col-md-4">
                                                            <label class="court-card-label d-block h-100 p-3.5 sm:p-4 border rounded-4 text-start position-relative cursor-pointer transition-all {{ $isActiveCourt ? 'border-success bg-success-subtle active-court shadow-sm' : 'bg-light' }}" style="cursor: pointer; transition: all 0.2s ease;">
                                                                <input type="radio" name="id_lapangan" value="{{ $lap->id }}" class="form-check-input court-radio position-absolute top-0 end-0 m-3" 
                                                                    {{ $isActiveCourt ? 'checked' : '' }}
                                                                    {{ $unpaidReservasi ? 'disabled' : 'required' }}
                                                                    data-nama="{{ $lap->nama }}"
                                                                    data-tarif-siang="{{ $lap->tarif_siang }}"
                                                                    data-tarif-malam="{{ $lap->tarif_malam }}">
                                                                <div class="fw-bold text-dark mb-1 pe-4">{{ $lap->nama }}</div>
                                                                <div class="text-success small fw-medium mb-1"><i class="bi bi-layers"></i> {{ $lap->tipe_lantai }}</div>
                                                                <div class="text-secondary small mt-2 pt-2 border-top">
                                                                    <span>Siang: <strong>Rp{{ number_format($lap->tarif_siang, 0, ',', '.') }}</strong></span><br>
                                                                    <span>Malam: <strong>Rp{{ number_format($lap->tarif_malam, 0, ',', '.') }}</strong></span>
                                                                </div>
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label" for="tanggalMain">Tanggal Main</label>
                                                <input class="form-control" type="date" id="tanggalMain" name="tanggal" 
                                                    min="{{ date('Y-m-d') }}"
                                                    value="{{ $unpaidReservasi ? $unpaidReservasi->tanggal : '' }}"
                                                    {{ $unpaidReservasi ? 'disabled' : 'required' }} />
                                                <div id="tanggalError" class="invalid-feedback d-none" style="display: block;">
                                                    Maaf, jadwal di tanggal ini tidak tersedia / penuh.
                                                </div>
                                                <div id="tanggalSuccess" class="valid-feedback d-none" style="display: block; color: green;">
                                                    Jadwal tersedia! Silakan pilih jam mulai.
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="jamMain">Jam Mulai</label>
                                                <select class="form-select" id="jamMain" name="jam_mulai" disabled>
                                                    @if($unpaidReservasi)
                                                        <option value="{{ substr($unpaidReservasi->jam_mulai, 0, 5) }}" selected>
                                                            {{ substr($unpaidReservasi->jam_mulai, 0, 5) }}
                                                        </option>
                                                    @else
                                                        <option value="">Pilih Tanggal Main Terlebih Dahulu...</option>
                                                    @endif
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="jamSelesaiMain">Jam Selesai</label>
                                                <select class="form-select" id="jamSelesaiMain" name="jam_selesai" disabled>
                                                    @if($unpaidReservasi)
                                                        <option value="{{ substr($unpaidReservasi->jam_selesai, 0, 5) }}" selected>
                                                            {{ substr($unpaidReservasi->jam_selesai, 0, 5) }}
                                                        </option>
                                                    @else
                                                        <option value="">Pilih Jam Mulai Terlebih Dahulu...</option>
                                                    @endif
                                                </select>
                                            </div>
                                 
                                            <div class="col-12">
                                                <label class="form-label" for="catatan">Catatan Tambahan</label>
                                                <textarea class="form-control" id="catatan" rows="3" name="catatan" placeholder="Contoh: sparing internal, butuh bola 2" {{ $unpaidReservasi ? 'disabled' : '' }}>{{ $unpaidReservasi ? $unpaidReservasi->catatan : '' }}</textarea>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-12 d-flex justify-content-end pt-3 border-top mt-3">
                                        <button class="btn btn-accent px-4 py-2.5 rounded-3 fw-bold d-inline-flex align-items-center gap-2 shadow-sm" id="btnToConfirm" type="button" {{ $unpaidReservasi ? 'disabled' : '' }}>
                                            <span>Lanjut ke Konfirmasi</span>
                                            <i class="bi bi-arrow-right fs-5"></i>
                                        </button>
                                    </div>
                                </form>
                            </div>
                            <div class="step-panel" data-step="2">
                                <div class="form-hint-card mb-4">
                                    <strong>Konfirmasi Pesanan:</strong> Cek ulang detail jadwal dan ringkasan pesanan sebelum lanjut ke pembayaran.
                                </div>
                                <div class="order-summary mb-4">
                                    <h3 class="h5 mb-3 fw-bold text-dark"><i class="bi bi-receipt me-2 text-primary"></i>Ringkasan Pesanan</h3>
                                    <ul class="list-unstyled mb-3 small" id="summaryList">
                                        <li>Tanggal: -</li>
                                        <li>Jam: -</li>
                                        <li>Durasi: -</li>
                                        <li>Status: Konfirmasi Pesanan</li>
                                    </ul>
                                    <div class="estimated-total mb-3">
                                        Estimasi Total
                                        <strong id="estimasiTotal">Rp120.000</strong>
                                    </div>
                                    @if(Auth::user() && Auth::user()->membership_status === 'active' && Auth::user()->status_member == 1 && !Auth::user()->membership_free_hour_used)
                                        <div class="alert alert-success py-2 small mb-0" id="voucherUsedInfo">
                                            <i class="bi bi-gift-fill me-1"></i> <strong>Voucher Free 1 Jam berhasil digunakan!</strong> Potongan 1 jam gratis telah diterapkan pada pesanan ini.
                                        </div>
                                    @endif

                                    <div class="mt-3 pt-3 border-top">
                                        <span class="text-secondary d-block mb-1 fw-semibold small">Catatan Tambahan:</span>
                                        <div class="booking-note" id="catatanPreview">-</div>
                                    </div>
                                </div>

                                <!-- Tombol di bagian bawah form -->
                                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center pt-3 border-top">
                                    <button class="btn btn-outline-dark px-3 py-2 d-inline-flex align-items-center gap-1 rounded-3 fw-semibold" id="btnBackToStep1" type="button">
                                        <i class="bi bi-arrow-left"></i> Kembali
                                    </button>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button class="btn btn-outline-danger px-3 py-2 d-inline-flex align-items-center gap-1 rounded-3 fw-semibold" id="btnBatal" type="button">
                                            <i class="bi bi-x-circle"></i> Batalkan Pesanan
                                        </button>
                                        <button class="btn btn-accent px-4 py-2 d-inline-flex align-items-center gap-2 rounded-3 fw-bold shadow-sm" id="btnKonfirmasi" type="button">
                                            <span>Konfirmasi Pesanan</span>
                                            <i class="bi bi-arrow-right"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="step-panel" data-step="3">
                                <div class="form-hint-card mb-4">
                                    <strong>Pembayaran:</strong> Pilih metode pembayaran. Untuk Transfer Bank &amp; QRIS Statis unggah bukti pembayaran (konfirmasi admin). Untuk QRIS Dinamis verifikasi otomatis tanpa cek admin (+biaya layanan Rp1.000).
                                </div>
                                <div class="order-summary mb-4">
                                    <h3 class="h5 mb-3 fw-bold text-dark"><i class="bi bi-wallet2 me-2 text-primary"></i>Pembayaran Reservasi</h3>

                                    <div class="bg-white border rounded-3 p-3 mb-3 small">
                                        <div class="d-flex justify-content-between mb-1">
                                            <span class="text-secondary">Subtotal Sewa Lapangan</span>
                                            <strong id="subtotalPembayaranDisplay">Rp120.000</strong>
                                        </div>
                                        <div class="d-flex justify-content-between mb-1 text-primary d-none" id="taxQrisDinamisRow">
                                            <span>Biaya Layanan / Tax QRIS Dinamis</span>
                                            <strong>+ Rp1.000</strong>
                                        </div>
                                        <hr class="my-2">
                                        <div class="estimated-total d-flex justify-content-between align-items-center mb-0">
                                            <span class="fw-bold">Total Pembayaran</span>
                                            <strong id="totalPembayaranDisplay">Rp120.000</strong>
                                        </div>
                                    </div>

                                    <div
                                        class="alert alert-danger py-2 small d-none"
                                        id="paymentCountdown"
                                        data-expiry="{{ $unpaidReservasi ? \Carbon\Carbon::parse($unpaidReservasi->created_at)->addHour()->toIso8601String() : '' }}">
                                        <div class="fw-semibold"><i class="bi bi-clock-history me-1"></i>Batas Waktu Pembayaran</div>
                                        <div data-countdown-text>Sisa waktu: -</div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold" for="metodeBayar">Metode Pembayaran</label>
                                        <select class="form-select" id="metodeBayar" name="metode_pembayaran">
                                            <option value="Transfer Bank">Transfer Bank (Verifikasi Admin)</option>
                                            <option value="QRIS Statis">QRIS Statis (Verifikasi Admin)</option>
                                            <option value="QRIS Dinamis">QRIS Dinamis (Otomatis Lunas, +Tax Rp1.000)</option>
                                        </select>
                                    </div>

                                    <!-- Transfer Bank Box -->
                                    <div class="mb-3 d-none p-4 border rounded-4 bg-light shadow-2xs" id="transferBox">
                                        <p class="mb-2 fw-bold text-dark"><i class="bi bi-bank me-1 text-primary"></i> Rekening Transfer Bank Tujuan:</p>
                                        <div class="row g-2 small">
                                            <div class="col-sm-6">
                                                <div class="bg-white border rounded-3 p-3 d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <div class="fw-bold text-primary">Bank BCA</div>
                                                        <div class="font-monospace fw-bold fs-6 text-dark">1234567890</div>
                                                        <div class="text-secondary">a.n. Jaya Futsal Arena</div>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="copyRekening('1234567890')">Salin</button>
                                                </div>
                                            </div>
                                            <div class="col-sm-6">
                                                <div class="bg-white border rounded-3 p-3 d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <div class="fw-bold text-primary">Bank BRI</div>
                                                        <div class="font-monospace fw-bold fs-6 text-dark">098765432100</div>
                                                        <div class="text-secondary">a.n. Jaya Futsal Arena</div>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="copyRekening('098765432100')">Salin</button>
                                                </div>
                                            </div>
                                        </div>
                                        <small class="text-secondary d-block mt-2">
                                            Silakan transfer sesuai nominal lalu unggah bukti transfer di bawah ini untuk dikonfirmasi admin.
                                        </small>
                                    </div>

                                    <!-- QRIS Statis Box -->
                                    <div class="mb-3 d-none text-center p-4 sm:p-5 border rounded-4 bg-light shadow-2xs" id="qrisStatisBox">
                                        <span class="badge text-bg-secondary mb-2">QRIS Statis (Tanpa Biaya Tambahan)</span>
                                        <p class="mb-3 fw-bold text-dark">Scan QRIS Statis Berikut &amp; Masukkan Nominal Secara Manual:</p>
                                        <img src="{{ asset('assets/img/qris.png') }}" alt="QRIS Statis Futsal" class="img-fluid rounded-3 border bg-white p-2 shadow-xs" style="max-height: 250px;">
                                        <small class="text-secondary d-block mt-3">
                                            Pembayaran QRIS Statis tetap diterima. Unggah screenshot bukti bayar untuk diverifikasi admin.
                                        </small>
                                    </div>

                                    <!-- QRIS Dinamis Box -->
                                    <div class="mb-3 d-none text-center p-4 sm:p-5 border border-primary rounded-4 bg-white shadow-2xs" id="qrisDinamisBox">
                                        <span class="badge text-bg-primary mb-2"><i class="bi bi-lightning-charge-fill me-1"></i>QRIS Dinamis — Verifikasi Otomatis</span>
                                        <p class="mb-2 fw-bold text-dark">Scan QRIS Dinamis (Nominal &amp; Tax Rp1.000 Sudah Terisi Otomatis):</p>
                                        <div class="my-2">
                                            <span class="badge bg-primary-subtle text-primary fs-6 px-3 py-2 border border-primary-subtle" id="qrisDinamisNominal">Rp121.000</span>
                                        </div>
                                        <img src="{{ asset('assets/img/qris.png') }}" alt="QRIS Dinamis Futsal" class="img-fluid rounded-3 border bg-white p-2 shadow-xs mt-2" style="max-height: 230px;">
                                        <div class="alert alert-success py-2 px-3 small mt-3 mb-0 text-start">
                                            <i class="bi bi-check-circle-fill me-1"></i>
                                            <strong>Tanpa Double Cek Admin:</strong> Sudah termasuk tax Rp1.000. Setelah klik tombol bayar, status reservasi langsung <strong>Disetujui</strong> dan tiket siap dicetak.
                                        </div>
                                    </div>

                                    <div class="upload-proof mb-2" id="uploadProofContainer">
                                        <label class="form-label fw-semibold" for="buktiReservasi">
                                            Upload Bukti Pembayaran Reservasi <span class="text-danger">*</span>
                                        </label>
                                        <input class="form-control" type="file" id="buktiReservasi" accept="image/*,.pdf" name="bukti_pembayaran" />
                                        <small class="text-secondary d-block mt-2" id="buktiReservasiInfo">
                                            Belum ada file dipilih.
                                        </small>
                                        <div class="invalid-feedback d-block" id="buktiReservasiError"></div>

                                        <!-- Container Preview Bukti Bayar -->
                                        <div id="buktiPreviewContainer" class="d-none mt-3 p-3 bg-white border rounded-4 shadow-xs">
                                            <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                                <span class="small fw-bold text-dark d-flex align-items-center gap-1">
                                                    <i class="bi bi-image text-primary"></i> Pratinjau Bukti Bayar:
                                                </span>
                                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 small rounded-pill" id="btnHapusBukti" title="Ganti atau hapus file">
                                                    <i class="bi bi-trash3 me-1"></i>Hapus
                                                </button>
                                            </div>
                                            <div id="buktiPreviewContent" class="text-center">
                                                <img id="buktiPreviewImage" src="#" alt="Preview Bukti Pembayaran" class="img-fluid rounded-3 border bg-light shadow-2xs d-none" style="max-height: 280px; max-width: 100%; object-fit: contain;">
                                                <div id="buktiPreviewPdf" class="d-none p-3 bg-light rounded-3 border text-start d-flex align-items-center gap-3">
                                                    <i class="bi bi-file-earmark-pdf-fill text-danger fs-1"></i>
                                                    <div>
                                                        <div class="fw-bold text-dark" id="buktiPdfName">dokumen.pdf</div>
                                                        <small class="text-secondary" id="buktiPdfSize">0 KB</small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tombol di bagian bawah form -->
                                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center pt-3 border-top">
                                    <button class="btn btn-outline-dark px-3 py-2 d-inline-flex align-items-center gap-1 rounded-3 fw-semibold" id="btnBackToStep2" type="button">
                                        <i class="bi bi-arrow-left"></i> Kembali
                                    </button>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button class="btn btn-outline-danger px-3 py-2 d-inline-flex align-items-center gap-1 rounded-3 fw-semibold" id="btnBatalPembayaran" type="button">
                                            <i class="bi bi-x-circle"></i> Batalkan Pembayaran
                                        </button>
                                        <button class="btn btn-accent px-4 py-2 d-inline-flex align-items-center gap-2 rounded-3 fw-bold shadow-sm" id="btnBayar" type="button">
                                            <i class="bi bi-check2-circle"></i>
                                            <span id="btnBayarText">Upload Bukti &amp; Bayar</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="step-panel" data-step="4">
                                <div class="order-summary mb-4">
                                    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                                        <h3 class="h5 mb-0 fw-bold text-dark"><i class="bi bi-check-circle-fill text-success me-2"></i>Status Booking</h3>
                                        <span class="badge text-bg-warning fs-6" id="bookingStatusBadge">Menunggu Konfirmasi</span>
                                    </div>
                                    <p class="mb-3 text-dark-70" id="bookingStatusText">Pembayaran diterima. Menunggu konfirmasi admin.</p>

                                    <div class="alert alert-info py-2 px-3 small mb-3 d-none" id="kodeBookingInfoBox">
                                        Kode Booking Anda: <strong class="font-monospace fs-6" id="kodeBookingStep4">-</strong>
                                        <div class="text-muted mt-1">Simpan kode booking ini untuk melacak status atau mencetak tiket Anda.</div>
                                    </div>

                                    <h4 class="h6 mb-2 fw-bold text-dark border-top pt-3">Ringkasan Booking</h4>
                                    <ul class="list-unstyled mb-3 small" id="summaryListFinal"></ul>
                                    <small class="text-secondary d-block" id="step4Footnote">
                                        Simpan bukti pembayaran untuk verifikasi admin.
                                    </small>
                                </div>

                                <!-- Tombol di bagian bawah -->
                                <div class="d-flex flex-wrap justify-content-end gap-2 pt-3 border-top">
                                    <a href="#" target="_blank" class="btn btn-outline-primary px-4 py-2.5 rounded-3 fw-bold d-none align-items-center gap-2" id="btnCetakTiketStep4">
                                        <i class="bi bi-printer"></i>
                                        <span>Cetak Tiket</span>
                                    </a>
                                    <button class="btn btn-accent px-4 py-2.5 rounded-3 fw-bold d-inline-flex align-items-center gap-2 shadow-sm" id="btnResetBooking" type="button">
                                        <i class="bi bi-plus-circle"></i>
                                        <span>Buat Reservasi Baru</span>
                                    </button>
                                </div>
                            </div>
                        </div>


                    </div>
                </div>
            </section>

            <section id="riwayat" class="mb-4 mb-lg-5">
                <div class="panel-box">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <h2 class="h4 mb-0">Riwayat Booking Terakhir</h2>
                        <div>
                            <span class="badge text-bg-secondary me-2">3 Data Terakhir</span>
                            <a href="{{ route('reservasi.riwayat-lengkap') }}" class="btn btn-sm btn-outline-dark">Lihat Semua</a>
                        </div>
                    </div>

                    @php
                        $adaBelumBayar = collect($riwayat ?? [])->contains(function ($item) {
                            return $item->status === 'menunggu' && empty($item->bukti_pembayaran);
                        });
                    @endphp

                    @if($adaBelumBayar)
                        <div class="alert alert-warning mb-3" id="adaBelumBayarAlert">
                            <strong>Perhatian!</strong> Kamu memiliki reservasi yang belum selesai pembayarannya. Silakan selesaikan pembayaran pada formulir di atas agar jadwal tidak dibatalkan otomatis.
                        </div>
                    @endif

                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Kode Booking</th>
                                    <th>Tanggal</th>
                                    <th>Lapangan</th>
                                    <th>Durasi</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($riwayat ?? [] as $item)
                                    <tr>
                                        <td class="font-monospace small fw-bold text-primary">
                                            {{ $item->kode_booking ?: '#RSV-' . str_pad($item->id, 4, '0', STR_PAD_LEFT) }}
                                        </td>
                                        <td>{{ \Carbon\Carbon::parse($item->tanggal)->format('d M Y') }}</td>
                                        <td>{{ $item->lapangan ? $item->lapangan->nama : 'Lapangan Utama' }}</td>
                                        <td>{{ substr($item->jam_mulai, 0, 5) }} - {{ substr($item->jam_selesai, 0, 5) }}</td>
                                        <td>Rp{{ number_format($item->total_harga, 0, ',', '.') }}</td>
                                        <td>
                                            @if ($item->status === 'selesai')
                                                <span class="badge text-bg-primary">Selesai</span>
                                            @elseif (in_array($item->status, ['disetujui', 'dibayar']))
                                                @if ($item->isSedangBerjalan())
                                                    <span class="badge text-bg-success"><i class="bi bi-play-circle-fill me-1"></i>Sedang Main</span>
                                                @else
                                                    <span class="badge text-bg-success">Disetujui</span>
                                                @endif
                                            @elseif ($item->status === 'pending')
                                                <span class="badge text-bg-info">Menunggu Konfirmasi</span>
                                            @elseif ($item->status === 'dibatalkan')
                                                <span class="badge text-bg-danger">Dibatalkan</span>
                                            @else
                                                <span class="badge text-bg-warning">Menunggu Pembayaran</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="d-inline-flex align-items-center gap-1 flex-wrap">
                                                @if (in_array($item->status, ['disetujui', 'dibayar']) && $item->isSedangBerjalan())
                                                    <form action="{{ route('reservasi.selesai', $item->id) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-teal text-white fw-bold shadow-xs px-2.5 py-1 rounded-2" style="background-color: #0d9488;" onclick="return confirm('Apakah sesi bermain Anda sudah selesai?')">
                                                            <i class="bi bi-check2-circle me-1"></i>Selesai Main
                                                        </button>
                                                    </form>
                                                @endif
                                                @if (in_array($item->status, ['disetujui', 'dibayar', 'selesai']))
                                                    <a href="{{ route('reservasi.cetak', $item->id) }}" target="_blank" class="btn btn-sm btn-outline-primary fw-semibold px-2.5 py-1 rounded-2">
                                                        <i class="bi bi-printer me-1"></i>Cetak Tiket
                                                    </a>
                                                @elseif (!(in_array($item->status, ['disetujui', 'dibayar']) && $item->isSedangBerjalan()))
                                                    -
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-secondary">Belum ada data booking.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @guest
                        <div class="mt-4 pt-3 border-top">
                            <h3 class="h6 fw-bold text-dark mb-2">Lacak Booking Tanpa Akun</h3>
                            <p class="text-secondary small mb-3">
                                Pernah memesan dari perangkat atau browser lain? Masukkan Kode Booking dan No. WhatsApp Anda untuk melihat status atau mencetak tiket.
                            </p>
                            <form action="{{ route('reservasi.cari') }}" method="POST" class="row g-2 align-items-end">
                                @csrf
                                <div class="col-sm-5">
                                    <label class="form-label small fw-semibold mb-1" for="cariKodeBooking">Kode Booking</label>
                                    <input type="text" class="form-control form-control-sm" id="cariKodeBooking" name="kode_booking" value="{{ old('kode_booking') }}" placeholder="Contoh: JF-261205-AB12" required>
                                </div>
                                <div class="col-sm-5">
                                    <label class="form-label small fw-semibold mb-1" for="cariNoHp">No. WhatsApp / HP</label>
                                    <input type="text" class="form-control form-control-sm" id="cariNoHp" name="no_hp_pemesan" value="{{ old('no_hp_pemesan') }}" placeholder="Contoh: 081234567890" required>
                                </div>
                                <div class="col-sm-2">
                                    <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">Cari Booking</button>
                                </div>
                            </form>
                        </div>
                    @endguest
                </div>
            </section>

            <section id="membership-form" class="d-none mb-4 mb-lg-5">
                <div class="panel-box">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h2 class="h4 mb-0">Daftar Membership</h2>
                        <span class="badge text-bg-success">Promo Spesial</span>
                    </div>
                    <div class="alert alert-info border-0 shadow-sm rounded">
                        <strong>Mengapa Member?</strong> Jadilah member dan nikmati harga lebih murah di reservasi kamu berikutnya, prioritas booking, serta beragam promo menarik lainnya. <br>
                        <em>Catatan:</em> Jika kamu mendaftar member sekarang, pengajuanmu akan diproses oleh admin (Pending). Proses reservasi saat ini dibatalkan sementara. Silakan buat reservasi kembali setelah status member kamu Aktif untuk mendapatkan harga spesial.
                    </div>
                    <p class="text-dark-70 mb-4">
                        Isi form di bawah ini lalu lakukan pembayaran via QRIS untuk mengaktifkan membership.
                    </p>
                    <div class="row g-4">
                        <div class="col-lg-7">
                            <form class="booking-input-group row g-3" id="formDaftarMembership" onsubmit="event.preventDefault(); submitMembership();">
                                @csrf
                                <div class="col-md-6">
                                    <label class="form-label" for="paketMember">Paket Membership</label>
                                    <select class="form-select" id="paketMember" name="membership_type" required>
                                        <option value="150000">Member Jaya Futsal - Rp150.000</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="metodeBayarMember">Metode Pembayaran</label>
                                    <select class="form-select" id="metodeBayarMember" disabled>
                                        <option value="QRIS" selected>QRIS Resmi</option>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <div class="alert alert-success mb-0">
                                        <strong>Keuntungan Member:</strong>
                                        <ul class="mb-0 mt-1">
                                            <li>Free 1 jam bermain (voucher sekali pakai selama masa membership)</li>
                                            <li><strong>Diskon 15%</strong> untuk setiap reservasi selama masa aktif</li>
                                            <li>Masa aktif 3 bulan</li>
                                            <li>Prioritas konfirmasi booking</li>
                                        </ul>
                                    </div>
                                </div>

                                <div class="col-12 mt-3 text-center p-4 sm:p-5 border rounded-4 bg-light shadow-2xs">
                                    <p class="mb-3 fw-bold text-dark">Scan QRIS Untuk Bayar Membership:</p>
                                    <img src="{{ asset('assets/img/qris.png') }}" alt="QRIS Futsal" class="img-fluid rounded-3 border bg-white p-2 shadow-xs" style="max-height: 250px;">
                                </div>

                                <div class="col-12 mt-3">
                                    <label class="form-label" for="buktiMembership">
                                        Upload Bukti Bayar Membership
                                    </label>
                                    <input class="form-control" type="file" id="buktiMembership" name="bukti_membership" accept="image/*,.pdf" required />
                                </div>
                            </form>
                        </div>
                        <div class="col-lg-5">
                            <div class="order-summary membership-summary">
                                <h3 class="h5 mb-3">Ringkasan Membership</h3>
                                <ul class="list-unstyled mb-3 small">
                                    <li>Paket: <b>Member Jaya Futsal</b></li>
                                    <li>Masa Aktif: <b>3 Bulan</b></li>
                                    <li>Benefit: <b>Free 1 Jam (sekali pakai)</b></li>
                                    <li>Benefit: <b>Diskon 15% setiap reservasi</b></li>
                                </ul>
                                <div class="estimated-total mb-3">
                                    Total Harga
                                    <strong id="estimasiMemberText">Rp150.000</strong>
                                </div>
                                <button class="btn btn-accent w-100" id="btnDaftarMembership" type="button" onclick="submitMembership()">
                                    Kirim Data Membership
                                </button>
                                <small class="text-secondary d-block mt-2">
                                    Format file bukti: JPG, PNG. Maksimal 2MB.
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <!-- Modal Penawaran Member -->
    <div class="modal fade" id="modalTawaranMember" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header bg-dark text-white border-0">
                    <h5 class="modal-title"><i class="bi bi-star-fill text-warning me-2"></i>Tawaran Spesial Member!</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <img src="{{ asset('assets/img/undraw_discount.svg') }}" onerror="this.style.display='none'" class="img-fluid mb-4" width="150" alt="Promo">
                    <h5>Mau Gabung Member Jaya Futsal?</h5>
                    <p class="text-muted">
                        Dapatkan banyak keuntungan, diskon rutin, dan prioritas booking saat turnamen atau event!
                    </p>
                </div>
                <div class="modal-footer border-0 d-flex justify-content-center pb-4">
                    <button type="button" class="btn btn-outline-secondary px-4 rounded-pill" id="btnTolakMember">Tidak, Cuma Booking</button>
                    <button type="button" class="btn btn-warning px-4 rounded-pill text-dark fw-bold" id="btnTerimaMember">Ya, Saya Mau!</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Set flag member free hour (untuk kalkulasi harga di frontend)
        window.MEMBER_FREE_HOUR = {{ (Auth::user() && Auth::user()->membership_status === 'active' && Auth::user()->status_member == 1 && !Auth::user()->membership_free_hour_used) ? 'true' : 'false' }};
        // Set flag member discount 15% (untuk kalkulasi harga di frontend)
        window.MEMBER_DISCOUNT = {{ (Auth::user() && Auth::user()->membership_status === 'active' && Auth::user()->status_member == 1 && Auth::user()->membership_expires_at && \Carbon\Carbon::parse(Auth::user()->membership_expires_at)->isFuture()) ? 'true' : 'false' }};
    </script>
    <script src="{{ asset('assets/js/app.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const bookingForm = document.getElementById('bookingForm');
            const btnKonfirmasi = document.getElementById('btnKonfirmasi');
            const btnBatal = document.getElementById('btnBatal');
            const btnBayar = document.getElementById('btnBayar');
            const reservasiIdInput = document.getElementById('reservasiId');
            
            // Override window.alert sementara untuk menangkap notif dari app.js jika perlu
            // (Opsional, karena kode fetch kita sendiri yang urus prosesnya)

            const getCsrf = () => bookingForm.querySelector('input[name="_token"]').value;

            let wantMembership = false;
            let tawaranModal = null;
            
            const isAuthenticated = {{ Auth::check() ? 'true' : 'false' }};
            const isUserMember = {{ (Auth::check() && !(empty(Auth::user()->membership_type) || Auth::user()->membership_status === 'rejected')) ? 'true' : 'false' }};

            // Cek apakah ada request dari landing page untuk daftar membership
            const urlParams = new URLSearchParams(window.location.search);
            const showMembership = urlParams.get('show_membership');

            if (showMembership === '1' && isAuthenticated && !isUserMember) {
                // Tampilkan form membership tanpa membuat reservasi
                const mForm = document.getElementById('membership-form');
                if (mForm) {
                    mForm.classList.remove('d-none');
                    setTimeout(() => {
                        mForm.scrollIntoView({ behavior: 'smooth' });
                    }, 500);
                }
                if(btnKonfirmasi) btnKonfirmasi.disabled = true;
                window.history.replaceState({}, document.title, window.location.pathname);
            }

            // --- 1. Buat Pesanan ---
            btnKonfirmasi?.addEventListener('click', async () => {
                if (isAuthenticated && !isUserMember) {
                    if (!tawaranModal) {
                        tawaranModal = new bootstrap.Modal(document.getElementById('modalTawaranMember'));
                    }
                    tawaranModal.show();
                    return; // pending until modal interacted
                } else {
                    processBooking(false);
                }
            });

            document.getElementById('btnTolakMember')?.addEventListener('click', () => {
                if(tawaranModal) tawaranModal.hide();
                processBooking(false);
            });

            document.getElementById('btnTerimaMember')?.addEventListener('click', () => {
                if(tawaranModal) tawaranModal.hide();
                
                // Tampilkan form membership tanpa membuat reservasi
                const mForm = document.getElementById('membership-form');
                mForm.classList.remove('d-none');
                mForm.scrollIntoView({ behavior: 'smooth' });
                
                // Nonaktifkan tombol booking
                if(btnKonfirmasi) btnKonfirmasi.disabled = true;
            });

            async function processBooking() {
                const formData = new FormData(bookingForm);
                formData.append('metode_pembayaran', 'Belum bayar');

                try {
                    const res = await fetch("{{ route('reservasi.buat') }}", {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': getCsrf(),
                            'Accept': 'application/json'
                        },
                        body: formData
                    });

                    const data = await res.json();
                    if (!res.ok) {
                        let errorMsg = data.message || 'Gagal membuat reservasi.';
                        if (data.errors) {
                            const firstError = Object.values(data.errors)[0][0];
                            if (firstError) errorMsg = firstError;
                        }
                        alert(errorMsg);
                        return;
                    }

                    reservasiIdInput.value = data.reservasi.id;
                    window.BASE_PAYMENT_TOTAL = Number(data.reservasi.total_harga || 0);
                    window.CURRENT_KODE_BOOKING = data.reservasi.kode_booking || '';
                    toastr.success(data.message);
                    
                    // Start countdown for newly created reservation (1 hour from now)
                    window.startPaymentCountdown(Date.now() + 3600000, data.reservasi.id);

                    setSummary("Menunggu Pembayaran", window.BASE_PAYMENT_TOTAL);
                    if (typeof window.updateStep3PaymentTotals === 'function') {
                        window.updateStep3PaymentTotals(window.BASE_PAYMENT_TOTAL);
                    }
                    setMaxStep(3);
                    setStep(3);

                } catch (err) {
                    console.error(err);
                }
            }

            // Membership UI: hanya 1 paket, tidak perlu update dinamis
            // (Summary sudah static di HTML)

            // Submit Membership
            window.submitMembership = async function() {
                const f = document.getElementById('formDaftarMembership');
                const btn = document.getElementById('btnDaftarMembership');
                const formData = new FormData(f);
                
                if(!document.getElementById('buktiMembership').files.length) {
                    alert("Harap upload bukti pembayaran membership!");
                    return;
                }

                btn.disabled = true;
                btn.innerHTML = 'Mengirim...';

                try {
                    const res = await fetch("{{ route('membership.register') }}", {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': getCsrf(),
                            'Accept': 'application/json'
                        },
                        body: formData
                    });
                    const d = await res.json();

                    if (!res.ok) {
                        let eMsg = d.message || 'Gagal.';
                        alert(eMsg);
                    } else {
                        toastr.success(d.message);
                        f.reset();
                        document.getElementById('membership-form').classList.add('d-none');
                        setTimeout(() => {
                            window.location.href = "{{ route('profile') }}"; 
                        }, 2000);
                    }
                } catch(e) {
                    console.error(e);
                }
                btn.disabled = false;
                btn.innerHTML = 'Kirim Data Membership';
            };

            // --- 2. Proses Pembayaran ---
            btnBayar?.addEventListener('click', async () => {
                const reservasiId = reservasiIdInput.value;
                if (!reservasiId) {
                    alert('Reservasi belum dibuat (ID kosong).');
                    return;
                }

                const bukti = document.getElementById('buktiReservasi').files[0];
                const metode = document.getElementById('metodeBayar').value;

                if (metode !== 'QRIS Dinamis' && !bukti) {
                    // alert sudah di handle app.js, skip req
                    return;
                }

                const fd = new FormData();
                fd.append('metode_pembayaran', metode);
                if (bukti) {
                    fd.append('bukti_pembayaran', bukti);
                }

                btnBayar.disabled = true;
                try {
                    const res = await fetch(`{{ url('/reservasi') }}/${reservasiId}/bayar`, {
                        method: 'POST',
                        headers: { 
                            'X-CSRF-TOKEN': getCsrf(),
                            'Accept': 'application/json'
                        },
                        body: fd
                    });

                    const data = await res.json();
                    if (!res.ok) {
                        const errContainer = document.getElementById('buktiReservasiError');
                        if (data.errors && data.errors.bukti_pembayaran && errContainer) {
                            errContainer.textContent = data.errors.bukti_pembayaran[0];
                            document.getElementById('buktiReservasi').classList.add('is-invalid');
                        } else {
                            toastr.error(data.message || 'Gagal memproses pembayaran.', 'Error', { timeOut: 5000 });
                            setTimeout(() => {
                                window.location.href = '{{ route("reservasi.index") }}';
                            }, 2500);
                        }
                        btnBayar.disabled = false;
                        return;
                    }
                    
                    const errContainer = document.getElementById('buktiReservasiError');
                    if (errContainer) errContainer.textContent = '';
                    document.getElementById('buktiReservasi').classList.remove('is-invalid');
                    toastr.success(data.message);

                    const kodeBox = document.getElementById('kodeBookingInfoBox');
                    const kodeText = document.getElementById('kodeBookingStep4');
                    if (kodeBox && kodeText && data.reservasi?.kode_booking) {
                        kodeText.textContent = data.reservasi.kode_booking;
                        kodeBox.classList.remove('d-none');
                    }

                    const btnCetak = document.getElementById('btnCetakTiketStep4');
                    const footNote = document.getElementById('step4Footnote');
                    const badgeEl = document.getElementById('bookingStatusBadge');
                    const finalTotal = Number(data.reservasi?.total_harga ?? window.BASE_PAYMENT_TOTAL ?? 0);

                    if (data.auto_approved) {
                        setSummary("Disetujui (Lunas Otomatis)", finalTotal);
                        setStatus(data.message, "text-bg-success");
                        if (badgeEl) badgeEl.textContent = "Disetujui";
                        if (footNote) footNote.textContent = "Pembayaran QRIS Dinamis telah diverifikasi otomatis (termasuk biaya layanan Rp1.000). Anda dapat langsung mencetak tiket.";
                        if (btnCetak && data.cetak_url) {
                            btnCetak.href = data.cetak_url;
                            btnCetak.classList.remove('d-none');
                            btnCetak.classList.add('d-inline-flex');
                        }
                    } else {
                        setSummary("Menunggu Konfirmasi Admin", finalTotal);
                        setStatus("Pembayaran diterima. Menunggu konfirmasi admin.", "text-bg-warning");
                        if (badgeEl) badgeEl.textContent = "Menunggu Konfirmasi";
                        if (footNote) footNote.textContent = "Simpan kode booking & bukti pembayaran untuk verifikasi admin.";
                        if (btnCetak) {
                            btnCetak.classList.add('d-none');
                            btnCetak.classList.remove('d-inline-flex');
                        }
                    }

                    document.getElementById('adaBelumBayarAlert')?.classList.add('d-none');
                    setMaxStep(4);
                    setStep(4);
                } catch (err) {
                    console.error(err);
                    btnBayar.disabled = false;
                }
            });

            // --- Pratinjau Bukti Bayar Sebelum Upload ---
            const buktiInput = document.getElementById('buktiReservasi');
            const previewContainer = document.getElementById('buktiPreviewContainer');
            const previewImage = document.getElementById('buktiPreviewImage');
            const previewPdf = document.getElementById('buktiPreviewPdf');
            const pdfName = document.getElementById('buktiPdfName');
            const pdfSize = document.getElementById('buktiPdfSize');
            const btnHapusBukti = document.getElementById('btnHapusBukti');

            function handleBuktiPreview() {
                if (!buktiInput || !previewContainer) return;
                const file = buktiInput.files && buktiInput.files[0];

                if (!file) {
                    previewContainer.classList.add('d-none');
                    if (previewImage) {
                        previewImage.src = '#';
                        previewImage.classList.add('d-none');
                    }
                    if (previewPdf) {
                        previewPdf.classList.add('d-none');
                    }
                    return;
                }

                const formatBytes = (bytes) => {
                    if (bytes === 0) return '0 Bytes';
                    const k = 1024;
                    const sizes = ['Bytes', 'KB', 'MB'];
                    const i = Math.floor(Math.log(bytes) / Math.log(k));
                    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
                };

                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        if (previewImage) {
                            previewImage.src = e.target.result;
                            previewImage.classList.remove('d-none');
                        }
                        if (previewPdf) previewPdf.classList.add('d-none');
                        previewContainer.classList.remove('d-none');
                    };
                    reader.readAsDataURL(file);
                } else if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                    if (previewImage) {
                        previewImage.src = '#';
                        previewImage.classList.add('d-none');
                    }
                    if (previewPdf) {
                        if (pdfName) pdfName.textContent = file.name;
                        if (pdfSize) pdfSize.textContent = `${formatBytes(file.size)} (Dokumen PDF)`;
                        previewPdf.classList.remove('d-none');
                    }
                    previewContainer.classList.remove('d-none');
                } else {
                    if (previewImage) {
                        previewImage.src = '#';
                        previewImage.classList.add('d-none');
                    }
                    if (previewPdf) {
                        if (pdfName) pdfName.textContent = file.name;
                        if (pdfSize) pdfSize.textContent = formatBytes(file.size);
                        previewPdf.classList.remove('d-none');
                    }
                    previewContainer.classList.remove('d-none');
                }
            }

            buktiInput?.addEventListener('change', handleBuktiPreview);

            btnHapusBukti?.addEventListener('click', () => {
                if (buktiInput) {
                    buktiInput.value = '';
                    buktiInput.dispatchEvent(new Event('change'));
                }
            });

            document.getElementById('btnResetBooking')?.addEventListener('click', () => {
                if (buktiInput) {
                    buktiInput.value = '';
                    handleBuktiPreview();
                }
            });

            // --- 3. Batal Pesanan ---
            btnBatal?.addEventListener('click', async () => {
                const reservasiId = reservasiIdInput.value;
                if (!reservasiId) {
                    toastr.info('Draft pesanan dibatalkan.');
                    return;
                }

                try {
                    const res = await fetch(`{{ url('/reservasi') }}/${reservasiId}/batal`, {
                        method: 'POST',
                        headers: { 
                            'X-CSRF-TOKEN': getCsrf(),
                            'Accept': 'application/json'
                        }
                    });

                    const data = await res.json();
                    if (!res.ok) {
                        alert(data.message || 'Gagal membatalkan.');
                        return;
                    }
                    toastr.success(data.message);
                } catch (err) {
                    console.error(err);
                }
            });

            // --- 3b. Batal Pembayaran (dari Step 3) ---
            document.getElementById('btnBatalPembayaran')?.addEventListener('click', async () => {
                const reservasiId = reservasiIdInput.value;
                if (!reservasiId) {
                    alert('Reservasi belum dibuat (ID kosong).');
                    return;
                }

                if (!confirm('Yakin ingin membatalkan pembayaran? Reservasi akan dibatalkan.')) return;

                try {
                    const res = await fetch(`{{ url('/reservasi') }}/${reservasiId}/batal`, {
                        method: 'POST',
                        headers: { 
                            'X-CSRF-TOKEN': getCsrf(),
                            'Accept': 'application/json'
                        }
                    });

                    const data = await res.json();
                    if (!res.ok) {
                        alert(data.message || 'Gagal membatalkan.');
                        return;
                    }
                    toastr.success('Pembayaran berhasil dibatalkan.');
                    setTimeout(() => {
                        window.location.href = '{{ route("reservasi.index") }}';
                    }, 1500);
                } catch (err) {
                    console.error(err);
                }
            });

            // --- 4. Cek Ketersediaan Jadwal AJAX ---
            const tanggalMainInput = document.getElementById('tanggalMain');
            const jamSelesaiSelect = document.getElementById('jamSelesaiMain');
            const btnToConfirmEl = document.getElementById('btnToConfirm');

            if (tanggalMainInput && !tanggalMainInput.min) {
                const now = new Date();
                const year = now.getFullYear();
                const month = String(now.getMonth() + 1).padStart(2, '0');
                const day = String(now.getDate()).padStart(2, '0');
                tanggalMainInput.min = `${year}-${month}-${day}`;
            }

            async function handleScheduleChange() {
                const tanggalPilih = tanggalMainInput?.value;
                const jamMainSelect = document.getElementById('jamMain');
                const errMessage = document.getElementById('tanggalError');
                const successMessage = document.getElementById('tanggalSuccess');

                const selectedCourtRadio = document.querySelector('input[name="id_lapangan"]:checked');
                const lapanganId = selectedCourtRadio ? selectedCourtRadio.value : '';

                // Reset state
                jamMainSelect.innerHTML = '<option value="">Memuat...</option>';
                jamMainSelect.disabled = true;
                if (jamSelesaiSelect) {
                    jamSelesaiSelect.innerHTML = '<option value="">Pilih jam mulai terlebih dahulu...</option>';
                    jamSelesaiSelect.disabled = true;
                }
                errMessage.classList.add('d-none');
                successMessage.classList.add('d-none');

                if (!tanggalPilih || !lapanganId) return;

                const today = new Date();
                today.setHours(0, 0, 0, 0);
                const pickedDate = new Date(tanggalPilih);

                if (pickedDate < today) {
                    tanggalMainInput.value = '';
                    jamMainSelect.innerHTML = '<option value="">Pilih jam mulai terlebih dahulu...</option>';
                    jamMainSelect.disabled = true;
                    if (btnToConfirmEl) btnToConfirmEl.disabled = true;
                    if (jamSelesaiSelect) {
                        jamSelesaiSelect.innerHTML = '<option value="">Pilih jam mulai terlebih dahulu...</option>';
                        jamSelesaiSelect.disabled = true;
                    }
                    return;
                }

                errMessage.textContent = 'Maaf, jadwal di tanggal ini tidak tersedia / penuh.';

                let jadwalOperasional = [];

                try {
                    const response = await fetch(`/reservasi/cek-jadwal?tanggal=${tanggalPilih}&id_lapangan=${lapanganId}`);
                    const result = await response.json();

                    if (result.status === 'tutup') {
                        errMessage.textContent = result.message || 'Lapangan TUTUP pada tanggal ini karena tidak ada pegawai bertugas.';
                        errMessage.classList.remove('d-none');
                        jamMainSelect.innerHTML = '<option value="">Lapangan Tutup</option>';
                        jamMainSelect.disabled = true;
                        if (btnToConfirmEl) btnToConfirmEl.disabled = true;
                        return;
                    }
                    
                    jadwalOperasional = result.data || [];

                    // Simpan tarif lapangan saat ini ke variabel global
                    if (result.lapangan) {
                        window.CURRENT_TARIF_SIANG = result.lapangan.tarif_siang;
                        window.CURRENT_TARIF_MALAM = result.lapangan.tarif_malam;
                        window.CURRENT_LAPANGAN_NAMA = result.lapangan.nama;
                    }

                    jamMainSelect.innerHTML = ''; // Kosongkan
                    
                    if(jadwalOperasional.length > 0) {
                        let adaTersedia = false;
                        
                        // Loop data jadwal yang tersedia ke option select
                        jadwalOperasional.forEach(j => {
                            const opt = document.createElement('option');
                            opt.value = j.jam; 
                            const hargaLabel = j.harga ? ` - Rp${new Intl.NumberFormat('id-ID').format(j.harga)}` : '';

                            if (j.status === 'Tersedia') {
                                opt.textContent = `${j.jam} (Tersedia${hargaLabel})`;
                                adaTersedia = true;
                            } else {
                                opt.textContent = `${j.jam} - ${j.keterangan}`;
                                opt.disabled = true;
                            }
                            
                            jamMainSelect.appendChild(opt);
                        });
                        
                        jamMainSelect.dataset.operasional = JSON.stringify(jadwalOperasional);

                        if (adaTersedia) {
                            successMessage.classList.remove('d-none');
                            jamMainSelect.disabled = false;
                            if (btnToConfirmEl) btnToConfirmEl.disabled = false;
                            
                            for (let i = 0; i < jamMainSelect.options.length; i++) {
                                if (!jamMainSelect.options[i].disabled) {
                                    jamMainSelect.selectedIndex = i;
                                    break;
                                }
                            }
                            
                            updateJamSelesai();
                        } else {
                            errMessage.textContent = 'Semua slot jadwal pada hari ini sudah terisi.';
                            errMessage.classList.remove('d-none');
                            jamMainSelect.innerHTML = '<option value="">Semua jadwal penuh</option>';
                            jamMainSelect.disabled = true;
                            if (btnToConfirmEl) btnToConfirmEl.disabled = true;
                        }

                    } else {
                        errMessage.classList.remove('d-none');
                        jamMainSelect.innerHTML = '<option value="">Tidak ada jadwal / penuh</option>';
                        jamMainSelect.disabled = true;
                        if (btnToConfirmEl) btnToConfirmEl.disabled = true;
                    }

                } catch(err) {
                    console.error(err);
                    jamMainSelect.innerHTML = '<option value="">Gagal memuat jadwal</option>';
                }
            }

            tanggalMainInput?.addEventListener('change', handleScheduleChange);

            // Handler perubahan radio lapangan
            document.querySelectorAll('.court-radio').forEach(radio => {
                radio.addEventListener('change', () => {
                    document.querySelectorAll('.court-card-label').forEach(lbl => {
                        lbl.classList.remove('border-success', 'bg-success-subtle', 'active-court', 'shadow-sm');
                        lbl.classList.add('bg-light');
                    });
                    const parentLabel = radio.closest('.court-card-label');
                    if (parentLabel) {
                        parentLabel.classList.remove('bg-light');
                        parentLabel.classList.add('border-success', 'bg-success-subtle', 'active-court', 'shadow-sm');
                    }
                    window.CURRENT_TARIF_SIANG = parseInt(radio.dataset.tarifSiang || '60000', 10);
                    window.CURRENT_TARIF_MALAM = parseInt(radio.dataset.tarifMalam || '70000', 10);
                    window.CURRENT_LAPANGAN_NAMA = radio.dataset.nama || 'Lapangan';

                    handleScheduleChange();
                    if (typeof setSummary === 'function') {
                        setSummary("Konfirmasi Pesanan");
                    }
                });
            });

            // Set initial court values
            const initialRadio = document.querySelector('.court-radio:checked');
            if (initialRadio) {
                window.CURRENT_TARIF_SIANG = parseInt(initialRadio.dataset.tarifSiang || '60000', 10);
                window.CURRENT_TARIF_MALAM = parseInt(initialRadio.dataset.tarifMalam || '70000', 10);
                window.CURRENT_LAPANGAN_NAMA = initialRadio.dataset.nama || 'Lapangan';
            }

            // Fungsi untuk update opsi Jam Selesai berdasarkan Jam Mulai yang dipilih
            function updateJamSelesai() {
                const jamMainSelect = document.getElementById('jamMain');
                const jamMainVal = jamMainSelect?.value;
                const jamSelesaiSelect = document.getElementById('jamSelesaiMain');
                
                jamSelesaiSelect.innerHTML = '';
                jamSelesaiSelect.disabled = true;
                
                if (!jamMainVal) return;
                
                const jadwalOperasional = JSON.parse(jamMainSelect.dataset.operasional || '[]');
                
                // Cari index jam mulai
                const startIndex = jadwalOperasional.findIndex(j => j.jam === jamMainVal);
                if (startIndex === -1) return;
                
                jamSelesaiSelect.disabled = false;
                
                // Maksimal booking mungkin bisa kita batasi misal 1-5 jam, pastikan jam berurut tersedia
                let maxDurasi = 5; 
                let curDurasi = 1;
                
                for (let i = startIndex + 1; i <= jadwalOperasional.length; i++) {
                    if (curDurasi > maxDurasi) break;
                    
                    let jamSelesaiStr = '';
                    if (i < jadwalOperasional.length) {
                        jamSelesaiStr = jadwalOperasional[i].jam;
                        
                        // Tambahkan option ini DULU. Karena ini merepresentasikan 
                        // AKHIR dari slot sebelumnya yang sudah dipastikan tersedia.
                        const opt = document.createElement('option');
                        opt.value = jamSelesaiStr;
                        opt.textContent = `${jamSelesaiStr} (${curDurasi} Jam)`;
                        jamSelesaiSelect.appendChild(opt);
                        
                        // Setelah ditambahkan, baru cek apakah slot ini (mulai jam i) tersedia?
                        // Kalau tidak tersedia, break agar tidak bisa lanjut ke durasi berikutnya.
                        if (jadwalOperasional[i].status !== 'Tersedia') break;
                    } else {
                        // Hitung manual untuk jam tutup (setelah slot terakhir)
                        let lastJam = parseInt(jadwalOperasional[i-1].jam.split(':')[0]);
                        jamSelesaiStr = (lastJam + 1).toString().padStart(2, '0') + ':00';
                        
                        const opt = document.createElement('option');
                        opt.value = jamSelesaiStr;
                        opt.textContent = `${jamSelesaiStr} (${curDurasi} Jam)`;
                        jamSelesaiSelect.appendChild(opt);
                    }
                    
                    curDurasi++;
                }

                jamSelesaiSelect.dispatchEvent(new Event('change'));
            }

            // Update Jam Selesai saat Jam Mulai dipilih
            document.getElementById('jamMain')?.addEventListener('change', updateJamSelesai);
            
            document.getElementById('jamSelesaiMain')?.addEventListener('change', function() {
                // Update hal lain jika diperlukan
            });

            if (tanggalMainInput?.value) {
                handleScheduleChange();
            }
        });
    </script>
@endpush
