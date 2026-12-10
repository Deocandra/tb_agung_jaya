/**
 * FILE: assets/js/main.js
 * JavaScript utama TB Agung Jaya
 * Berisi: tambahKeranjang (global), helper animasi, init,
 *         + Sistem Validasi Regex Real-time (Tugas 2)
 */

'use strict';

// ============================================================
// TAMBAH KE KERANJANG (dari card produk di beranda/katalog)
// ============================================================
function tambahKeranjang(produkId, btnEl) {
    if (btnEl) {
        btnEl.disabled = true;
        const orig = btnEl.innerHTML;
        btnEl.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Menambahkan...';

        fetch(BASE_URL + '/api/keranjang.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ aksi: 'tambah', produk_id: produkId, jumlah: 1 })
        })
        .then(r => r.json())
        .then(data => {
            btnEl.innerHTML = orig;
            btnEl.disabled = false;
            if (data.sukses) {
                const qty = data.produk_qty || 1;
                updateBadgeKeranjang(data.jumlah_keranjang);
                updateMiniCartBar(data);
                updateProdukCardQty(produkId, qty);
                showToast(`Masuk keranjang! Total: ${data.jumlah_keranjang} barang (${data.total_jenis} produk) 🛒`, 'success');
            } else {
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                showToast(data.pesan || 'Gagal menambahkan produk.', 'error');
            }
        })
        .catch(() => {
            showToast('Koneksi gagal. Coba lagi.', 'error');
            btnEl.innerHTML = orig;
            btnEl.disabled = false;
        });
    }
}

// ============================================================
// UBAH & EDIT LANGSUNG JUMLAH DI KARTU PRODUK (- | input | +)
// ============================================================
function ubahQtyKartu(produkId, delta) {
    const inp = document.getElementById('card-qty-' + produkId);
    if (!inp) return;
    const current = parseInt(inp.value, 10) || 0;
    const max     = parseInt(inp.max, 10) || 999999;
    const next    = current + delta;

    if (next > max) {
        showToast(`Stok tersedia hanya ${max} unit.`, 'warning');
        return;
    }
    inp.value = Math.max(0, next);
    setQtyKartu(produkId, inp.value, inp);
}

function setQtyKartu(produkId, rawVal, inputEl) {
    const inp = inputEl || document.getElementById('card-qty-' + produkId);
    if (!inp) return;

    const prevQty = parseInt(inp.dataset.lastQty || '1', 10);
    const max     = parseInt(inp.max, 10) || 999999;
    let jumlah    = parseInt(String(rawVal).replace(/\D/g, ''), 10);

    if (String(rawVal).trim() === '' || isNaN(jumlah)) {
        jumlah = 0;
    }

    if (jumlah > max) {
        showToast(`Stok tersedia hanya ${max} unit.`, 'warning');
        jumlah = max;
        inp.value = max;
    }

    if (jumlah === prevQty) {
        if (jumlah > 0) inp.value = jumlah;
        return;
    }

    inp.disabled = true;
    fetch(BASE_URL + '/api/keranjang.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ aksi: 'update', produk_id: produkId, jumlah: jumlah })
    })
    .then(r => r.json())
    .then(data => {
        if (data.sukses) {
            const qtyBaru = data.produk_qty || 0;
            updateBadgeKeranjang(data.jumlah_keranjang);
            updateMiniCartBar(data);
            updateProdukCardQty(produkId, qtyBaru);
            if (qtyBaru === 0) {
                showToast('Produk dihapus dari keranjang.', 'info');
            }
        } else {
            showToast(data.pesan || 'Gagal memperbarui jumlah.', 'error');
            inp.value = prevQty;
        }
    })
    .catch(() => {
        showToast('Koneksi gagal. Coba lagi.', 'error');
        inp.value = prevQty;
    })
    .finally(() => {
        inp.disabled = false;
    });
}

// ============================================================
// UPDATE KETERANGAN MINI-CART BAR & BADGE PER PRODUK
// ============================================================
function updateMiniCartBar(data) {
    if (!data) return;
    window.CART_STATE = Object.assign(window.CART_STATE || {}, {
        jumlah_keranjang: data.jumlah_keranjang || 0,
        total_jenis: data.total_jenis || 0,
        subtotal: data.subtotal || 0,
        min_order_kirim: data.min_order_kirim || (window.CART_STATE && window.CART_STATE.min_order_kirim) || 300000,
        qty_map: data.qty_map || {},
    });

    const bar = document.getElementById('mini-cart-bar');
    if (!bar) return;

    const totalBarang = Number(data.jumlah_keranjang || 0);
    const totalJenis  = Number(data.total_jenis || 0);
    const subtotal    = Number(data.subtotal || 0);
    const tier1       = Number(window.CART_STATE.min_order_kirim || 300000);
    const tier2       = Number(window.CART_STATE.tier2_ongkir || 700000);

    if (totalBarang <= 0) {
        bar.style.display = 'none';
        return;
    }

    bar.style.display = 'flex';
    const countEl = document.getElementById('mc-count');
    const subEl   = document.getElementById('mc-subtotal');
    const sopEl   = document.getElementById('mc-sop-info');
    if (countEl) countEl.textContent = `${totalJenis} jenis · ${totalBarang} barang`;
    if (subEl)   subEl.textContent   = 'Rp ' + Math.round(subtotal).toLocaleString('id-ID');
    if (sopEl) {
        if (subtotal > tier2) {
            sopEl.innerHTML = '<span class="text-success fw-600">✓ Gratis ongkir s.d. 40 km</span>';
        } else if (subtotal >= tier1) {
            const kurangT2 = Math.max(0, (tier2 + 1) - subtotal);
            sopEl.innerHTML = `<span class="text-success fw-600">✓ Gratis ongkir s.d. 20 km</span> · tambah Rp ${Math.round(kurangT2).toLocaleString('id-ID')} lagi untuk gratis s.d. 40 km`;
        } else {
            const kurangT1 = Math.max(0, tier1 - subtotal);
            sopEl.innerHTML = `Tarif normal · tambah Rp ${Math.round(kurangT1).toLocaleString('id-ID')} lagi untuk gratis ongkir s.d. 20 km`;
        }
    }
}

function updateProdukCardQty(produkId, qty) {
    const qtyNum  = Math.max(0, parseInt(qty, 10) || 0);
    const el      = document.getElementById('cart-qty-badge-' + produkId);
    const btnAdd  = document.getElementById('btn-add-' + produkId);
    const stepper = document.getElementById('card-stepper-' + produkId);
    const inp     = document.getElementById('card-qty-' + produkId);

    if (el) {
        if (qtyNum > 0) {
            el.style.display = 'inline-block';
            el.innerHTML = `<i class="fas fa-shopping-bag me-1"></i>Dipesan: ${qtyNum}`;
        } else {
            el.style.display = 'none';
        }
    }

    if (btnAdd && stepper) {
        if (qtyNum > 0) {
            btnAdd.style.display  = 'none';
            stepper.style.display = 'flex';
        } else {
            btnAdd.style.display  = 'block';
            stepper.style.display = 'none';
        }
    }

    if (inp) {
        inp.value = qtyNum > 0 ? qtyNum : 1;
        inp.dataset.lastQty = String(qtyNum);
    }
}

// ============================================================
// UPDATE BADGE KERANJANG DI NAVBAR
// ============================================================
function updateBadgeKeranjang(jumlah) {
    const badge = document.querySelector('.badge-cart');
    if (badge) {
        badge.textContent = jumlah;
        badge.style.display = jumlah > 0 ? 'flex' : 'none';
    } else if (jumlah > 0) {
        const cartBtn = document.querySelector('.btn-cart');
        if (cartBtn) {
            const newBadge = document.createElement('span');
            newBadge.className = 'badge bg-danger badge-cart';
            newBadge.textContent = jumlah;
            cartBtn.appendChild(newBadge);
        }
    }
}

// ============================================================
// TOAST NOTIFICATION RINGAN (tanpa SweetAlert popup)
// ============================================================
function showToast(pesan, tipe = 'info') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.style.cssText = 'position:fixed;bottom:90px;right:20px;z-index:9998;display:flex;flex-direction:column;gap:8px;';
        document.body.appendChild(container);
    }

    const bgMap   = { success: '#22c55e', error: '#ef4444', warning: '#f59e0b', info: '#3b82f6' };
    const iconMap = { success: 'check-circle', error: 'times-circle', warning: 'exclamation-triangle', info: 'info-circle' };

    const toast = document.createElement('div');
    toast.style.cssText = `
        background:${bgMap[tipe]||bgMap.info}; color:white;
        padding:10px 16px; border-radius:10px; font-size:13px; font-weight:600;
        display:flex; align-items:center; gap:8px;
        box-shadow:0 4px 20px rgba(0,0,0,0.15);
        animation:slideIn .3s ease; max-width:300px;
    `;
    toast.innerHTML = `<i class="fas fa-${iconMap[tipe]||'info-circle'}"></i>${pesan}`;
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.animation = 'slideOut .3s ease forwards';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

// ============================================================
// INJECT CSS UNTUK TOAST & VALIDASI REAL-TIME
// ============================================================
(function injectCSS() {
    if (document.getElementById('jm-css-injected')) return;
    const style = document.createElement('style');
    style.id = 'jm-css-injected';
    style.textContent = `
        @keyframes slideIn  { from { transform:translateX(100%); opacity:0; } to { transform:translateX(0); opacity:1; } }
        @keyframes slideOut { from { transform:translateX(0); opacity:1; } to { transform:translateX(100%); opacity:0; } }

        /* Gaya feedback validasi real-time */
        .field-feedback {
            font-size: 11.5px; margin-top: 4px; min-height: 16px;
            display: flex; align-items: center; gap: 4px; transition: opacity .2s;
        }
        .field-feedback.valid   { color: #16a34a; }
        .field-feedback.invalid { color: #dc2626; }
        .form-control.is-valid-regex   { border-color: #16a34a !important; box-shadow: 0 0 0 2px rgba(22,163,74,.15) !important; }
        .form-control.is-invalid-regex { border-color: #dc2626 !important; box-shadow: 0 0 0 2px rgba(220,38,38,.15) !important; }
    `;
    document.head.appendChild(style);
})();

// ============================================================
// ANIMASI SCROLL REVEAL
// ============================================================
(function initScrollReveal() {
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.opacity   = '1';
                entry.target.style.transform = 'translateY(0)';
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.1 });

    document.querySelectorAll('.produk-card, .kat-card, .stat-card').forEach(el => {
        el.style.opacity    = '0';
        el.style.transform  = 'translateY(20px)';
        el.style.transition = 'opacity .4s ease, transform .4s ease';
        observer.observe(el);
    });
})();

// ============================================================
// ACTIVE NAV LINK HIGHLIGHT
// ============================================================
(function highlightNav() {
    const path = window.location.pathname;
    document.querySelectorAll('.navbar .nav-link').forEach(a => {
        const href = a.getAttribute('href');
        if (href && path.endsWith(href.split('?')[0])) {
            a.style.color = 'var(--primary)';
        }
    });
})();

// ============================================================
// FORMAT INPUT HARGA (tampil titik ribuan saat ketik)
// ============================================================
document.querySelectorAll('input[data-format="currency"]').forEach(inp => {
    inp.addEventListener('input', function() {
        const raw = this.value.replace(/\D/g, '');
        this.value = raw ? parseInt(raw).toLocaleString('id-ID') : '';
    });
});

// ============================================================
// ★ SISTEM VALIDASI REGEX REAL-TIME (Tugas 2)
// ============================================================

/** Pola Regex (identik dengan konstanta di includes/validation.php) */
const REGEX = {
    nama:     /^[a-zA-Z\s]+$/,
    alamat:   /^[a-zA-Z0-9\s]+$/,
    kota:     /^[a-zA-Z\s]+$/,
    telepon:  /^(08|628)[0-9]{8,13}$/,
    kodepos:  /^[0-9]{5}$/,
    username: /^[a-zA-Z0-9]{4,30}$/,
    produk:   /^[a-zA-Z0-9\s]+$/,
    sku:      /^[A-Z0-9\-]+$/,
    angka:    /^[0-9]+$/,
    desimal:  /^[0-9]+(\.[0-9]+)?$/,
};

/** Karakter yang diblokir dan dihapus otomatis saat mengetik */
const BLOCK_CHARS = {
    nama:     /[^a-zA-Z\s]/g,
    alamat:   /[^a-zA-Z0-9\s]/g,
    kota:     /[^a-zA-Z\s]/g,
    telepon:  /[^0-9]/g,
    kodepos:  /[^0-9]/g,
    username: /[^a-zA-Z0-9]/g,
    produk:   /[^a-zA-Z0-9\s]/g,
    sku:      /[^A-Z0-9\-]/g,
    angka:    /[^0-9]/g,
    desimal:  /[^0-9.]/g,
};

/** Pesan error dalam Bahasa Indonesia */
const PESAN_ERROR = {
    nama:     'Hanya huruf dan spasi yang diizinkan.',
    alamat:   'Hanya huruf, angka, dan spasi yang diizinkan.',
    kota:     'Hanya huruf dan spasi yang diizinkan.',
    telepon:  'Diawali 08 atau 628, panjang 10–15 digit.',
    kodepos:  'Harus tepat 5 digit angka.',
    username: 'Huruf dan angka saja, panjang 4–30 karakter.',
    produk:   'Hanya huruf, angka, dan spasi yang diizinkan.',
    sku:      'Hanya huruf kapital, angka, dan tanda hubung (-) yang diizinkan.',
    angka:    'Harus berupa angka positif.',
    desimal:  'Harus berupa angka positif (boleh desimal).',
};

function getFeedback(input) {
    const existingId = input.dataset.feedbackId;
    if (existingId) {
        const el = document.getElementById(existingId);
        if (el) return el;
    }
    const fb  = document.createElement('div');
    const uid = 'fb_' + Math.random().toString(36).slice(2, 8);
    fb.id     = uid;
    fb.className = 'field-feedback';
    input.dataset.feedbackId = uid;
    // Sisipkan setelah input (atau setelah parent jika dalam input-group)
    const insertAfter = input.closest('.input-group') || input;
    insertAfter.parentNode.insertBefore(fb, insertAfter.nextSibling);
    return fb;
}

function setFeedback(input, isValid, pesan) {
    const fb = getFeedback(input);
    input.classList.remove('is-valid-regex', 'is-invalid-regex');
    if (isValid) {
        fb.className = 'field-feedback valid';
        fb.innerHTML = '<i class="fas fa-check-circle"></i> Format sudah benar.';
        input.classList.add('is-valid-regex');
    } else {
        fb.className = 'field-feedback invalid';
        fb.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + pesan;
        input.classList.add('is-invalid-regex');
    }
}

function clearFeedback(input) {
    const fb = getFeedback(input);
    fb.innerHTML = '';
    fb.className = 'field-feedback';
    input.classList.remove('is-valid-regex', 'is-invalid-regex');
}

/**
 * Inisialisasi validasi real-time.
 * Pasang atribut data-validate="tipe" pada elemen input di HTML.
 * Atribut opsional: data-label="Nama Field", data-required="false"
 */
function initValidasiRealtime() {
    document.querySelectorAll('[data-validate]').forEach(input => {
        const tipe     = input.dataset.validate;
        const regex    = REGEX[tipe];
        const block    = BLOCK_CHARS[tipe];
        const label    = input.dataset.label || 'Field ini';
        const required = input.dataset.required !== 'false';

        if (!regex) return;

        // SKU: otomatis uppercase saat mengetik
        if (tipe === 'sku') {
            input.addEventListener('input', () => {
                const pos = input.selectionStart;
                input.value = input.value.toUpperCase();
                try { input.setSelectionRange(pos, pos); } catch(e) {}
            });
        }

        // Blokir karakter terlarang secara real-time
        if (block) {
            input.addEventListener('input', function () {
                const sebelum = this.value;
                const sesudah = sebelum.replace(block, '');
                if (sesudah !== sebelum) {
                    const pos = this.selectionStart - (sebelum.length - sesudah.length);
                    this.value = sesudah;
                    try { this.setSelectionRange(Math.max(0, pos), Math.max(0, pos)); } catch(e) {}
                }
            });
        }

        // Validasi & feedback saat fokus hilang
        input.addEventListener('blur', function () {
            const val = this.value.trim();
            if (!val) {
                if (required) {
                    setFeedback(this, false, label + ' wajib diisi.');
                } else {
                    clearFeedback(this);
                }
                return;
            }
            if (regex.test(val)) {
                setFeedback(this, true, '');
            } else {
                setFeedback(this, false, PESAN_ERROR[tipe] || 'Format tidak valid.');
            }
        });

        // Hapus feedback saat fokus masuk kembali
        input.addEventListener('focus', function () {
            clearFeedback(this);
        });
    });
}

// ============================================================
// CEGAH SUBMIT JIKA ADA INPUT TIDAK VALID
// Tambahkan atribut data-validate-form ke elemen <form>
// ============================================================
function initFormSubmitValidation() {
    document.querySelectorAll('form[data-validate-form]').forEach(form => {
        form.addEventListener('submit', function (e) {
            let hasError = false;

            form.querySelectorAll('[data-validate]').forEach(input => {
                const tipe     = input.dataset.validate;
                const regex    = REGEX[tipe];
                const label    = input.dataset.label || 'Field ini';
                const required = input.dataset.required !== 'false';
                const val      = input.value.trim();

                if (!val && required) {
                    setFeedback(input, false, label + ' wajib diisi.');
                    hasError = true;
                } else if (val && regex && !regex.test(val)) {
                    setFeedback(input, false, PESAN_ERROR[tipe] || 'Format tidak valid.');
                    hasError = true;
                }
            });

            if (hasError) {
                e.preventDefault();
                const firstError = form.querySelector('.is-invalid-regex');
                if (firstError) {
                    firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstError.focus();
                }
                showToast('Perbaiki field yang ditandai merah terlebih dahulu.', 'warning');
            }
        });
    });
}

// Jalankan setelah DOM siap
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        initValidasiRealtime();
        initFormSubmitValidation();
    });
} else {
    initValidasiRealtime();
    initFormSubmitValidation();
}
