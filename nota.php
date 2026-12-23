<?php
require 'config/database.php';
session_start();
require 'config/akses.php';
if (!isset($_SESSION['id_penjual'])) { header("Location: index.php"); exit; }

// ===== Data toko (ubah di sini) =====
$nama_toko   = 'SEBLAK 3 SAUDARA';
$alamat_toko = 'Jl. Raya Seblak No. 1, Kota Anda';

$id_pesanan = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$uang_diterima = isset($_GET['uang']) ? (int)$_GET['uang'] : 0;

$q_pesanan = $conn->query("
    SELECT p.*, pm.metode_pembayaran
    FROM pesanan p
    LEFT JOIN pembayaran pm ON p.id_pesanan = pm.id_pesanan
    WHERE p.id_pesanan = $id_pesanan" . filter_cabang($conn, 'p', true) . "
");
$pesanan = $q_pesanan->fetch_assoc();
if (!$pesanan) { die("Pesanan tidak ditemukan."); }

$q_detail = $conn->query("
    SELECT d.jumlah, d.subtotal, i.nama_isian, i.harga
    FROM detail_pesanan d
    JOIN isian i ON d.id_isian = i.id_isian
    WHERE d.id_pesanan = $id_pesanan
");
$items = [];
while($d = $q_detail->fetch_assoc()) { $items[] = $d; }

function rp($n) { return number_format((float)$n, 0, ',', '.'); }
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$no_nota  = $pesanan['nomor_antrean'] ?? $pesanan['id_pesanan'];
$metode   = $pesanan['metode_pembayaran'] ?? 'Tunai';
$kembalian = max(0, $uang_diterima - (int)$pesanan['total_harga']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nota #<?= e($no_nota) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <!-- Ukuran kertas cetak diisi otomatis oleh JavaScript (lebar kertas x tinggi nota) -->
    <style id="pageSize">@page { size: 80mm 200mm; margin: 0; }</style>

    <style>
        /* ===== Halaman (layar) ===== */
        body { background: #F5F0E8; font-family: 'Inria Serif', serif; }
        .btn-lebar { padding: 6px 14px; border-radius: 10px; border: 1px solid #e5e7eb; background: #fff; color: #4b5563; font-weight: 700; font-size: 12px; transition: .15s; }
        .btn-lebar.aktif { background: #7B1E1E; border-color: #7B1E1E; color: #fff; }

        /* ===== NOTA / STRUK ===== */
        .nota, .nota * { font-family: 'Courier New', Courier, monospace; box-sizing: border-box; }
        .nota {
            width: 80mm;               /* lebar kertas thermal 80mm */
            padding: 5mm 4mm 6mm;
            background: #fff; color: #000;
            font-size: 11px; line-height: 1.35;
            box-shadow: 0 8px 24px rgba(0,0,0,.12);
        }
        .nota.k58 { width: 58mm; padding: 4mm 2.5mm 5mm; font-size: 10px; }

        .nota .tengah { text-align: center; }
        .nota .nama-toko { font-size: 1.35em; font-weight: 700; letter-spacing: .08em; margin-top: 2px; }
        .nota .kecil { font-size: .9em; color: #333; }
        .nota .garis { border-top: 1px dashed #000; margin: 6px 0; }
        .nota .row { display: flex; justify-content: space-between; gap: 8px; }
        .nota .row > :first-child { flex-shrink: 0; }
        .nota .row > :last-child { text-align: right; min-width: 0; overflow-wrap: anywhere; }
        .nota .judul { font-weight: 700; margin-bottom: 3px; }
        .nota .item-nama { font-weight: 700; margin-top: 3px; overflow-wrap: anywhere; }
        .nota .abu { color: #444; }
        .nota .total { font-size: 1.3em; font-weight: 700; }
        .nota .tebal { font-weight: 700; }

        /* ===== CETAK ===== */
        @media print {
            html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; min-height: 0 !important; }
            .no-print { display: none !important; }
            .wrap { display: block !important; padding: 0 !important; margin: 0 !important; }
            .nota { box-shadow: none !important; margin: 0 !important; }
        }
    </style>
</head>
<body class="min-h-screen py-5 px-3">

<div class="wrap flex flex-col items-center">

    <!-- Pilihan lebar kertas -->
    <div class="no-print mb-3 flex items-center gap-2 text-xs text-gray-600">
        <span>Lebar kertas:</span>
        <button type="button" class="btn-lebar" data-lebar="58" onclick="pilihLebar(58)">58 mm</button>
        <button type="button" class="btn-lebar" data-lebar="80" onclick="pilihLebar(80)">80 mm</button>
    </div>

    <!-- ===== STRUK ===== -->
    <div id="printSection" class="nota">

        <div class="tengah">
            <svg width="30" height="30" viewBox="0 0 100 100" fill="none" style="display:inline-block">
                <path d="M15 45 H85 C85 65 70 80 50 80 C30 80 15 65 15 45 Z" stroke="#000" stroke-width="5" fill="none"/>
                <path d="M50 20 C50 15 48 12 50 8" stroke="#000" stroke-width="5" stroke-linecap="round"/>
                <path d="M38 22 C38 17 36 14 38 10" stroke="#000" stroke-width="5" stroke-linecap="round"/>
                <path d="M62 22 C62 17 60 14 62 10" stroke="#000" stroke-width="5" stroke-linecap="round"/>
                <ellipse cx="50" cy="45" rx="35" ry="5" stroke="#000" stroke-width="5" fill="none"/>
            </svg>
            <div class="nama-toko"><?= e($nama_toko) ?></div>
            <div class="kecil"><?= e($alamat_toko) ?></div>
        </div>

        <div class="garis"></div>

        <div class="row"><span>No. Nota</span><span class="tebal">#<?= str_pad($no_nota, 4, '0', STR_PAD_LEFT) ?></span></div>
        <div class="row"><span>Tanggal</span><span><?= date('d/m/y H:i', strtotime($pesanan['tanggal_pesanan'])) ?></span></div>
        <div class="row"><span>Kasir</span><span><?= e($_SESSION['nama_pengguna'] ?? 'Admin') ?></span></div>
        <div class="row"><span>Pelanggan</span><span class="tebal"><?= e($pesanan['nama_pembeli']) ?></span></div>
        <div class="row"><span>Tipe</span><span style="text-transform:uppercase"><?= e($pesanan['jenis_penyajian']) ?></span></div>

        <div class="garis"></div>

        <div class="judul">Seblak Lvl <?= e($pesanan['level_pedas']) ?> - <?= e($pesanan['jenis_kuah']) ?></div>
        <?php foreach ($items as $item): ?>
            <div class="item-nama"><?= e($item['nama_isian']) ?></div>
            <div class="row abu"><span><?= (int)$item['jumlah'] ?> x <?= rp($item['harga']) ?></span><span><?= rp($item['subtotal']) ?></span></div>
        <?php endforeach; ?>

        <div class="garis"></div>

        <div class="row total"><span>TOTAL</span><span>Rp <?= rp($pesanan['total_harga']) ?></span></div>
        <div class="row" style="margin-top:3px"><span>Metode</span><span style="text-transform:uppercase"><?= e($metode) ?></span></div>
        <?php if ($metode === 'Tunai' && $uang_diterima > 0): ?>
            <div class="row"><span>Tunai</span><span>Rp <?= rp($uang_diterima) ?></span></div>
            <div class="row tebal"><span>Kembali</span><span>Rp <?= rp($kembalian) ?></span></div>
        <?php endif; ?>

        <?php if (!empty($pesanan['catatan'])): ?>
            <div class="garis"></div>
            <div><span class="tebal">Catatan:</span> <?= e($pesanan['catatan']) ?></div>
        <?php endif; ?>

        <div class="garis"></div>

        <div class="tengah">
            <div class="tebal">Terima kasih!</div>
            <div class="kecil">Dukung UMKM Lokal</div>
            <div class="kecil" style="margin-top:3px"><?= date('d-m-Y H:i:s') ?></div>
        </div>
    </div>

    <!-- Tombol aksi -->
    <div class="no-print mt-4 flex gap-2 w-full" style="max-width: 320px">
        <a href="dashboard.php" class="flex-1 bg-gray-200 text-gray-700 text-center font-bold py-3 rounded-xl hover:bg-gray-300 transition">
            <i class="fa-solid fa-arrow-left mr-1"></i> Kembali
        </a>
        <button type="button" onclick="cetakNota()" class="flex-1 bg-[#D94A3D] text-white font-bold py-3 rounded-xl hover:bg-[#B8382D] transition shadow-md">
            <i class="fa-solid fa-print mr-1"></i> Cetak
        </button>
    </div>
</div>

<script>
    const KUNCI = 'lebarKertasNota';
    let lebar = 80;
    try { const s = parseInt(localStorage.getItem(KUNCI)); if (s === 58 || s === 80) lebar = s; } catch (e) {}

    // Atur ukuran kertas cetak = lebar kertas x tinggi nota, supaya keluar sebagai struk kecil (bukan A4)
    function aturUkuranKertas() {
        const el = document.getElementById('printSection');
        const tinggiMm = Math.ceil(el.getBoundingClientRect().height * 25.4 / 96) + 4;
        document.getElementById('pageSize').textContent = '@page { size: ' + lebar + 'mm ' + tinggiMm + 'mm; margin: 0; }';
    }

    function terapkanLebar() {
        document.getElementById('printSection').classList.toggle('k58', lebar === 58);
        document.querySelectorAll('.btn-lebar').forEach(function (b) {
            b.classList.toggle('aktif', parseInt(b.dataset.lebar) === lebar);
        });
        aturUkuranKertas();
    }

    function pilihLebar(n) {
        lebar = n;
        try { localStorage.setItem(KUNCI, String(n)); } catch (e) {}
        terapkanLebar();
    }

    function cetakNota() { aturUkuranKertas(); window.print(); }
    window.addEventListener('beforeprint', aturUkuranKertas);

    terapkanLebar();
    window.addEventListener('load', function () {
        terapkanLebar();
        // Opsional: buka nota.php?id=..&uang=..&cetak=1 untuk langsung membuka dialog cetak
        if (new URLSearchParams(location.search).get('cetak') === '1') { setTimeout(cetakNota, 300); }
    });
</script>
</body>
</html>