<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Kalkulator Material';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="text-center mb-5">
        <h2 class="section-title mx-auto" style="display:block">🧮 Kalkulator Material</h2>
        <p class="text-muted">Estimasi kebutuhan bahan bangunan berdasarkan dimensi proyek Anda</p>
    </div>

    <div class="row g-4">
        <!-- ====== FORM KALKULATOR ====== -->
        <div class="col-lg-5">
            <div class="kalkulator-card">
                <ul class="nav nav-tabs mb-4" id="kalkTab">
                    <li class="nav-item">
                        <a class="nav-link active fw-600" data-bs-toggle="tab" href="#kal-dinding">Dinding & Plester</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link fw-600" data-bs-toggle="tab" href="#kal-lantai">Lantai Keramik</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link fw-600" data-bs-toggle="tab" href="#kal-cat">Cat</a>
                    </li>
                </ul>

                <div class="tab-content">

                    <!-- ==== TAB DINDING ==== -->
                    <div class="tab-pane fade show active" id="kal-dinding">
                        <h6 class="fw-700 mb-3">Konstruksi Dinding Bata Merah</h6>

                        <div class="mb-3">
                            <label class="form-label fw-600">Panjang Dinding (meter)</label>
                            <input type="number" id="d-panjang" class="form-control" value="10" min="1" step="0.5">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Tinggi Dinding (meter)</label>
                            <input type="number" id="d-tinggi" class="form-control" value="3" min="1" step="0.5">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Ketebalan Dinding</label>
                            <select id="d-tebal" class="form-select">
                                <option value="0.5">½ Bata (±11 cm)</option>
                                <option value="1">1 Bata (±23 cm)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Luas Bukaan (pintu+jendela, m²)</label>
                            <input type="number" id="d-bukaan" class="form-control" value="4" min="0" step="0.5">
                        </div>
                        <button class="btn btn-warning w-100 fw-700"
                                onclick="hitungDinding()">
                            <i class="fas fa-calculator me-2"></i>Hitung Kebutuhan
                        </button>

                        <div class="kalkulator-result d-none" id="res-dinding">
                            <h6 class="text-white fw-700 mb-3">📋 Hasil Estimasi Dinding</h6>
                            <div class="item"><span>Luas Dinding Efektif</span><span class="nilai" id="r-luasdinding">–</span></div>
                            <div class="item"><span>Bata Merah (pcs)</span><span class="nilai" id="r-bata">–</span></div>
                            <div class="item"><span>Semen (sak 40kg)</span><span class="nilai" id="r-semen-d">–</span></div>
                            <div class="item"><span>Pasir (m³)</span><span class="nilai" id="r-pasir-d">–</span></div>
                            <div class="item"><span>Estimasi Biaya Material</span><span class="nilai" id="r-biaya-d">–</span></div>
                        </div>
                    </div>

                    <!-- ==== TAB LANTAI ==== -->
                    <div class="tab-pane fade" id="kal-lantai">
                        <h6 class="fw-700 mb-3">Pemasangan Keramik Lantai</h6>

                        <div class="mb-3">
                            <label class="form-label fw-600">Panjang Ruangan (meter)</label>
                            <input type="number" id="l-panjang" class="form-control" value="5" min="1" step="0.5">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Lebar Ruangan (meter)</label>
                            <input type="number" id="l-lebar" class="form-control" value="4" min="1" step="0.5">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Ukuran Keramik</label>
                            <select id="l-ukuran" class="form-select">
                                <option value="4">30×30 cm (11.1 pcs/m²)</option>
                                <option value="2.78" selected>40×40 cm (6.25 pcs/m²)</option>
                                <option value="1.39">60×60 cm (2.78 pcs/m²)</option>
                                <option value="1">80×80 cm (1.56 pcs/m²)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Waste / Pemotongan (%)</label>
                            <select id="l-waste" class="form-select">
                                <option value="1.05">5% (ruangan sederhana)</option>
                                <option value="1.10" selected>10% (standard)</option>
                                <option value="1.15">15% (banyak sudut/coakan)</option>
                            </select>
                        </div>
                        <button class="btn btn-warning w-100 fw-700" onclick="hitungLantai()">
                            <i class="fas fa-calculator me-2"></i>Hitung Kebutuhan
                        </button>

                        <div class="kalkulator-result d-none" id="res-lantai">
                            <h6 class="text-white fw-700 mb-3">📋 Hasil Estimasi Lantai</h6>
                            <div class="item"><span>Luas Lantai</span><span class="nilai" id="r-luas">–</span></div>
                            <div class="item"><span>Keramik (dos, 4 pcs/dos)</span><span class="nilai" id="r-keramik">–</span></div>
                            <div class="item"><span>Semen Nat (kg)</span><span class="nilai" id="r-nat">–</span></div>
                            <div class="item"><span>Semen Pasang (sak)</span><span class="nilai" id="r-semen-l">–</span></div>
                            <div class="item"><span>Pasir (m³)</span><span class="nilai" id="r-pasir-l">–</span></div>
                        </div>
                    </div>

                    <!-- ==== TAB CAT ==== -->
                    <div class="tab-pane fade" id="kal-cat">
                        <h6 class="fw-700 mb-3">Pengecatan Dinding</h6>

                        <div class="mb-3">
                            <label class="form-label fw-600">Luas Dinding yang Dicat (m²)</label>
                            <input type="number" id="c-luas" class="form-control" value="50" min="1">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Jumlah Lapisan Cat</label>
                            <select id="c-lapisan" class="form-select">
                                <option value="1">1 Lapisan (cat ulang)</option>
                                <option value="2" selected>2 Lapisan (standar)</option>
                                <option value="3">3 Lapisan (warna gelap)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-600">Daya Sebar Cat (m²/liter)</label>
                            <select id="c-sebar" class="form-select">
                                <option value="8">8 m²/liter (cat interior standar)</option>
                                <option value="10" selected>10 m²/liter (Dulux/Catylac)</option>
                                <option value="12">12 m²/liter (cat premium)</option>
                            </select>
                        </div>
                        <button class="btn btn-warning w-100 fw-700" onclick="hitungCat()">
                            <i class="fas fa-calculator me-2"></i>Hitung Kebutuhan
                        </button>

                        <div class="kalkulator-result d-none" id="res-cat">
                            <h6 class="text-white fw-700 mb-3">📋 Hasil Estimasi Cat</h6>
                            <div class="item"><span>Total Luas Cat</span><span class="nilai" id="r-luascat">–</span></div>
                            <div class="item"><span>Cat Dasar (liter)</span><span class="nilai" id="r-primer">–</span></div>
                            <div class="item"><span>Cat Warna (liter)</span><span class="nilai" id="r-catl">–</span></div>
                            <div class="item"><span>Cat Warna (ember 25kg)</span><span class="nilai" id="r-catemb">–</span></div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- ====== INFO KANAN ====== -->
        <div class="col-lg-7">
            <div class="row g-3">
                <!-- Tips -->
                <div class="col-12">
                    <div class="card border-0 shadow-sm" style="border-radius:var(--radius-lg)">
                        <div class="card-body p-4">
                            <h5 class="fw-700"><i class="fas fa-lightbulb text-warning me-2"></i>Tips Belanja Material</h5>
                            <div class="row g-3 mt-1">
                                <?php
                                $tips = [
                                    ['plus-circle','Selalu tambahkan 10–15% cadangan untuk waste dan pemotongan.'],
                                    ['shield-alt','Gunakan material berstandar SNI untuk keamanan dan daya tahan.'],
                                    ['calculator','Hitung ulang saat desain berubah — perubahan kecil bisa berpengaruh besar.'],
                                    ['phone','Konsultasikan dengan CS kami untuk proyek besar & pembelian grosir.'],
                                ];
                                foreach ($tips as [$icon, $teks]):
                                ?>
                                    <div class="col-md-6">
                                        <div class="d-flex gap-2 align-items-start">
                                            <i class="fas fa-<?= $icon ?> text-warning mt-1 flex-shrink-0"></i>
                                            <span class="small text-muted"><?= $teks ?></span>
                                        </div>
                                    </div>
                                <?php endforeach ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabel referensi -->
                <div class="col-12">
                    <div class="card border-0 shadow-sm" style="border-radius:var(--radius-lg)">
                        <div class="card-body p-4">
                            <h5 class="fw-700 mb-3"><i class="fas fa-table text-warning me-2"></i>Referensi Kebutuhan Material per m²</h5>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Pekerjaan</th>
                                            <th>Material</th>
                                            <th>Kebutuhan per m²</th>
                                        </tr>
                                    </thead>
                                    <tbody style="font-size:13px">
                                        <tr><td rowspan="3">Pasangan Bata ½</td><td>Bata Merah</td><td>60 pcs</td></tr>
                                        <tr><td>Semen</td><td>0.12 sak (40kg)</td></tr>
                                        <tr><td>Pasir</td><td>0.03 m³</td></tr>
                                        <tr class="table-light"><td rowspan="2">Plesteran (2cm)</td><td>Semen</td><td>0.08 sak (40kg)</td></tr>
                                        <tr class="table-light"><td>Pasir</td><td>0.02 m³</td></tr>
                                        <tr><td rowspan="2">Pemasangan Keramik</td><td>Semen</td><td>0.05 sak (40kg)</td></tr>
                                        <tr><td>Pasir</td><td>0.015 m³</td></tr>
                                        <tr class="table-light"><td>Pengecatan (2 lapisan)</td><td>Cat</td><td>0.2 liter</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- CTA Belanja -->
                <div class="col-12">
                    <div class="p-4 text-white rounded-lg" style="background:linear-gradient(135deg,#1e293b,#0f172a)">
                        <h5 class="fw-700">Sudah tahu kebutuhannya?</h5>
                        <p class="text-white-50 mb-3">Langsung pesan sekarang dan kami antar ke lokasi proyek Anda!</p>
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="katalog.php?kategori=semen" class="btn btn-warning btn-sm">Beli Semen</a>
                            <a href="katalog.php?kategori=keramik" class="btn btn-outline-light btn-sm">Beli Keramik</a>
                            <a href="katalog.php?kategori=cat" class="btn btn-outline-light btn-sm">Beli Cat</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function fmt(n) { return Math.ceil(n).toLocaleString('id-ID'); }
function fmtRp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }

function hitungDinding() {
    const p  = parseFloat(document.getElementById('d-panjang').value) || 0;
    const t  = parseFloat(document.getElementById('d-tinggi').value)  || 0;
    const tb = parseFloat(document.getElementById('d-tebal').value)   || 0.5;
    const bk = parseFloat(document.getElementById('d-bukaan').value)  || 0;
    const luas = Math.max(0, p * t - bk);

    // Koefisien per m²
    const bataPerM2   = tb === 0.5 ? 60 : 120;
    const semenPerM2  = (tb === 0.5 ? 0.12 : 0.22) + 0.08; // pasang + plester
    const pasirPerM2  = (tb === 0.5 ? 0.03 : 0.06) + 0.02;
    const cadangan    = 1.10; // 10% cadangan

    const jumlahBata  = luas * bataPerM2 * cadangan;
    const jumlahSemen = luas * semenPerM2 * cadangan;
    const jumlahPasir = luas * pasirPerM2 * cadangan;
    // Estimasi harga (pakai harga default jika tidak ada data)
    const estBiaya = (jumlahBata * 800) + (jumlahSemen * 63000) + (jumlahPasir * 220000);

    document.getElementById('r-luasdinding').textContent = luas.toFixed(1) + ' m²';
    document.getElementById('r-bata').textContent        = fmt(jumlahBata) + ' pcs';
    document.getElementById('r-semen-d').textContent     = Math.ceil(jumlahSemen) + ' sak';
    document.getElementById('r-pasir-d').textContent     = jumlahPasir.toFixed(2) + ' m³';
    document.getElementById('r-biaya-d').textContent     = fmtRp(estBiaya);
    document.getElementById('res-dinding').classList.remove('d-none');
}

function hitungLantai() {
    const p     = parseFloat(document.getElementById('l-panjang').value) || 0;
    const l     = parseFloat(document.getElementById('l-lebar').value)   || 0;
    const uk    = parseFloat(document.getElementById('l-ukuran').value)  || 2.78;
    const waste = parseFloat(document.getElementById('l-waste').value)   || 1.10;
    const luas  = p * l;

    const pcsPerDos = 4;
    const pcsPerM2  = uk;
    const totalPcs  = luas * pcsPerM2 * waste;
    const totalDos  = Math.ceil(totalPcs / pcsPerDos);
    const nat       = luas * 0.35;   // ~350 gr nat per m²
    const semenPsg  = Math.ceil(luas * 0.05 * waste);
    const pasirPsg  = (luas * 0.015 * waste).toFixed(2);

    document.getElementById('r-luas').textContent    = luas.toFixed(1) + ' m²';
    document.getElementById('r-keramik').textContent = totalDos + ' dos (' + fmt(totalPcs) + ' pcs)';
    document.getElementById('r-nat').textContent     = nat.toFixed(1) + ' kg';
    document.getElementById('r-semen-l').textContent = semenPsg + ' sak';
    document.getElementById('r-pasir-l').textContent = pasirPsg + ' m³';
    document.getElementById('res-lantai').classList.remove('d-none');
}

function hitungCat() {
    const luas    = parseFloat(document.getElementById('c-luas').value)    || 0;
    const lap     = parseInt(document.getElementById('c-lapisan').value)   || 2;
    const sebar   = parseFloat(document.getElementById('c-sebar').value)   || 10;

    const primerLiter = Math.ceil((luas / 8) * 1.1);       // cat dasar 1 lapis
    const catLiter    = Math.ceil((luas / sebar) * lap * 1.1);
    const catEmber    = Math.ceil(catLiter / 25);           // asumsi 1 ember = 25 liter

    document.getElementById('r-luascat').textContent = luas.toFixed(1) + ' m²';
    document.getElementById('r-primer').textContent  = primerLiter + ' liter';
    document.getElementById('r-catl').textContent    = catLiter + ' liter';
    document.getElementById('r-catemb').textContent  = catEmber + ' ember (25 liter)';
    document.getElementById('res-cat').classList.remove('d-none');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
