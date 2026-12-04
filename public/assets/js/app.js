const summaryList = document.getElementById("summaryList");
const btnKonfirmasi = document.getElementById("btnKonfirmasi");
const btnBayar = document.getElementById("btnBayar");
const btnBatal = document.getElementById("btnBatal");
const estimasiTotal = document.getElementById("estimasiTotal");
const buktiReservasi = document.getElementById("buktiReservasi");
const buktiReservasiInfo = document.getElementById("buktiReservasiInfo");
const summaryListFinal = document.getElementById("summaryListFinal");
const paketMember = document.getElementById("paketMember");
const estimasiMember = document.getElementById("estimasiMember");
const buktiMembership = document.getElementById("buktiMembership");
const buktiMembershipInfo = document.getElementById("buktiMembershipInfo");
const btnDaftarMembership = document.getElementById("btnDaftarMembership");
const stepItems = document.querySelectorAll(".step-item[data-step]");
const stepPanels = document.querySelectorAll(".step-panel[data-step]");
const btnToConfirm = document.getElementById("btnToConfirm");
const btnBackToStep1 = document.getElementById("btnBackToStep1");
const btnBackToStep2 = document.getElementById("btnBackToStep2");
const btnResetBooking = document.getElementById("btnResetBooking");
const catatanPreview = document.getElementById("catatanPreview");
const bookingStatusText = document.getElementById("bookingStatusText");
const bookingStatusBadge = document.getElementById("bookingStatusBadge");

// Harga berdasarkan waktu (default jika belum dipilih):
const HARGA_PAGI = 60000;
const HARGA_MALAM = 70000;

function hitungEstimasi() {
    const jamMain = document.getElementById("jamMain")?.value;
    const jamSelesaiMain = document.getElementById("jamSelesaiMain")?.value;

    if (!jamMain || !jamSelesaiMain) return 0;

    const hMulai = parseInt(jamMain.split(":")[0]);
    const hSelesai = parseInt(jamSelesaiMain.split(":")[0]);

    if (hSelesai <= hMulai) return 0;

    const hargaSiang = window.CURRENT_TARIF_SIANG || HARGA_PAGI;
    const hargaMalam = window.CURRENT_TARIF_MALAM || HARGA_MALAM;

    let total = 0;
    for (let jam = hMulai; jam < hSelesai; jam++) {
        total += (jam < 17) ? hargaSiang : hargaMalam;
    }

    // Jika member aktif dan free hour belum dipakai, kurangi 1 jam termahal
    if (typeof window.MEMBER_FREE_HOUR === 'boolean' && window.MEMBER_FREE_HOUR) {
        let maxHarga = 0;
        for (let jam = hMulai; jam < hSelesai; jam++) {
            const h = (jam < 17) ? hargaSiang : hargaMalam;
            if (h > maxHarga) maxHarga = h;
        }
        total -= maxHarga;
        if (total < 0) total = 0;
    }

    // Jika member aktif, terapkan diskon 15% pada sisa harga
    if (typeof window.MEMBER_DISCOUNT === 'boolean' && window.MEMBER_DISCOUNT && total > 0) {
        total = Math.round(total * 0.85);
    }

    return total;
}

function formatRupiah(nominal) {
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(nominal);
}

function tampilkanNamaFile(inputFile, targetInfo) {
    if (!targetInfo) {
        return;
    }

    const fileName = inputFile?.files?.[0]?.name;
    targetInfo.textContent = fileName
        ? `File dipilih: ${fileName}`
        : "Belum ada file dipilih.";
}

function setSummary(statusText, overrideTotal = null) {
    const tanggal = document.getElementById("tanggalMain")?.value || "-";
    const jamMulai = document.getElementById("jamMain")?.value || "-";
    const jamSelesai = document.getElementById("jamSelesaiMain")?.value || "-";
    const selectedCourtRadio = document.querySelector('input[name="id_lapangan"]:checked');
    const namaLapangan = selectedCourtRadio?.dataset?.nama || window.CURRENT_LAPANGAN_NAMA || "Lapangan Utama";
    const namaPemesanInput = document.getElementById("namaPemesan")?.value?.trim();

    let durasi = "-";
    if (jamMulai !== "-" && jamSelesai !== "-") {
        durasi =
            parseInt(jamSelesai.split(":")[0]) -
            parseInt(jamMulai.split(":")[0]);
    }

    const jamText = jamMulai !== "-" ? `${jamMulai} s/d ${jamSelesai}` : "-";
    const estimasi = overrideTotal !== null ? overrideTotal : hitungEstimasi();

    if (overrideTotal === null && !window.BASE_PAYMENT_TOTAL) {
        window.BASE_PAYMENT_TOTAL = estimasi;
    }

    if (!summaryList) {
        return;
    }

    const pemesanItem = namaPemesanInput
        ? `<li class="mb-2">Pemesan: <span class="badge text-bg-light border text-dark ms-1">${namaPemesanInput}</span></li>`
        : "";

    summaryList.innerHTML = [
        pemesanItem,
        `<li class="mb-2">Lapangan: <span class="badge text-bg-secondary ms-1">${namaLapangan}</span></li>`,
        `<li class="mb-2">Tanggal: <span class="badge text-bg-success ms-1">${tanggal}</span></li>`,
        `<li class="mb-2">Jam: <span class="badge text-bg-primary ms-1">${jamText}</span></li>`,
        `<li class="mb-2">Durasi: <span class="badge text-bg-info ms-1">${durasi} jam</span></li>`,
        `<li class="mb-2">Harga: <span class="badge text-bg-dark ms-1">${formatRupiah(estimasi)}</span></li>`,
        `<li>Status: <span class="badge text-bg-warning ms-1">${statusText}</span></li>`,
    ].join("");

    if (estimasiTotal) {
        estimasiTotal.textContent = formatRupiah(estimasi);
    }

    if (summaryListFinal) {
        summaryListFinal.innerHTML = [
            pemesanItem,
            `<li class="mb-2">Lapangan: <span class="badge text-bg-secondary ms-1">${namaLapangan}</span></li>`,
            `<li class="mb-2">Tanggal: <span class="badge text-bg-success ms-1">${tanggal}</span></li>`,
            `<li class="mb-2">Jam: <span class="badge text-bg-primary ms-1">${jamText}</span></li>`,
            `<li class="mb-2">Durasi: <span class="badge text-bg-info ms-1">${durasi} jam</span></li>`,
            `<li class="mb-2">Total Harga: <span class="badge text-bg-dark ms-1">${formatRupiah(estimasi)}</span></li>`,
            `<li>Status: <span class="badge text-bg-warning ms-1">${statusText}</span></li>`,
        ].join("");
    }

    if (typeof window.updateStep3PaymentTotals === "function") {
        window.updateStep3PaymentTotals(window.BASE_PAYMENT_TOTAL || estimasi);
    } else {
        const totalPembayaranElems = document.querySelectorAll(
            '.step-panel[data-step="3"] .estimated-total strong',
        );
        totalPembayaranElems.forEach((el) => {
            el.textContent = formatRupiah(estimasi);
        });
    }
}

function updateCatatanPreview() {
    if (!catatanPreview) {
        return;
    }

    const catatanValue = document.getElementById("catatan")?.value?.trim();
    catatanPreview.textContent = catatanValue || "-";
}

const stepState = {
    current: 1,
    max: 1,
};

function setStep(step) {
    if (!stepPanels.length || !stepItems.length) {
        return;
    }

    const nextStep = Number(step);
    if (Number.isNaN(nextStep) || nextStep < 1 || nextStep > 4) {
        return;
    }

    if (nextStep > stepState.max) {
        return;
    }

    stepState.current = nextStep;
    stepPanels.forEach((panel) => {
        const panelStep = Number(panel.dataset.step || 0);
        panel.classList.toggle("is-active", panelStep === nextStep);
    });

    stepItems.forEach((item) => {
        const itemStep = Number(item.dataset.step || 0);
        item.classList.toggle("active", itemStep === nextStep);
        item.disabled = itemStep > stepState.max;
    });
}

function setMaxStep(step) {
    const nextMax = Math.max(stepState.max, Number(step));
    stepState.max = Math.min(nextMax, 4);
    setStep(stepState.current);
}

function setStatus(text, badgeClass) {
    if (bookingStatusText) {
        bookingStatusText.textContent = text;
    }
    if (bookingStatusBadge) {
        bookingStatusBadge.className = `badge ${badgeClass}`;
    }
}

["tanggalMain", "jamMain", "jamSelesaiMain", "durasiMain"].forEach((id) => {
    const element = document.getElementById(id);
    element?.addEventListener("change", () => {
        window.BASE_PAYMENT_TOTAL = hitungEstimasi();
        setSummary("Konfirmasi Pesanan");
    });
});

document
    .getElementById("catatan")
    ?.addEventListener("input", updateCatatanPreview);

setSummary("Konfirmasi Pesanan");
updateCatatanPreview();
setStep(1);

buktiReservasi?.addEventListener("change", () => {
    tampilkanNamaFile(buktiReservasi, buktiReservasiInfo);
    const errEl = document.getElementById("buktiReservasiError");
    if (errEl) errEl.textContent = "";
    document.getElementById("buktiReservasi")?.classList.remove("is-invalid");
});

buktiMembership?.addEventListener("change", () => {
    tampilkanNamaFile(buktiMembership, buktiMembershipInfo);
});

btnBayar?.addEventListener("click", () => {
    const metode = document.getElementById("metodeBayar")?.value;
    if (metode !== "QRIS Dinamis" && !buktiReservasi?.files?.length) {
        alert("Silakan upload bukti pembayaran reservasi terlebih dahulu.");
        return;
    }

    const reservasiId = document.getElementById("reservasiId")?.value;
    if (!reservasiId) {
        return;
    }
});

btnBatal?.addEventListener("click", () => {
    const reservasiId = document.getElementById("reservasiId")?.value;
    if (!reservasiId) {
        setStep(1);
        return;
    }
    setSummary("Pesanan dibatalkan");
    setStatus(
        "Pesanan dibatalkan. Silakan pilih jadwal baru.",
        "text-bg-danger",
    );
    setMaxStep(4);
    setStep(4);
});

btnToConfirm?.addEventListener("click", () => {
    const namaInput = document.getElementById("namaPemesan");
    const hpInput = document.getElementById("noHpPemesan");
    if (namaInput && !namaInput.value.trim()) {
        alert("Silakan isi nama pemesan terlebih dahulu.");
        namaInput.focus();
        return;
    }
    if (hpInput && !hpInput.value.trim()) {
        alert("Silakan isi nomor WhatsApp / HP terlebih dahulu.");
        hpInput.focus();
        return;
    }

    const tanggal = document.getElementById("tanggalMain")?.value;
    if (!tanggal) {
        alert("Silakan pilih tanggal main terlebih dahulu.");
        return;
    }

    const jamMain = document.getElementById("jamMain")?.value;
    const jamSelesai = document.getElementById("jamSelesaiMain")?.value;
    if (!jamMain || !jamSelesai) {
        alert("Silakan pilih jam mulai dan jam selesai terlebih dahulu.");
        return;
    }

    window.BASE_PAYMENT_TOTAL = hitungEstimasi();
    updateCatatanPreview();
    setSummary("Konfirmasi Pesanan");
    setMaxStep(2);
    setStep(2);
});

btnBackToStep1?.addEventListener("click", () => {
    setStep(1);
});

btnBackToStep2?.addEventListener("click", () => {
    setStep(2);
});

btnResetBooking?.addEventListener("click", () => {
    window.location.href = "/reservasi";
});

stepItems.forEach((item) => {
    item.addEventListener("click", () => {
        setStep(item.dataset.step);
    });
});
