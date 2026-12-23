<?php
session_start();
require 'config/database.php';

if (empty($_SESSION['nama_pelanggan']) || empty($_SESSION['google_id'])) {
    header("Location: dashboard_pelanggan.php");
    exit;
}

$nama_pelanggan = $_SESSION['nama_pelanggan'];
$pesan_error = "";

// ==========================================
// PENGATURAN MINIMAL PEMBELIAN
// ==========================================
$minimal_pembelian = 10000;

// ==========================================
// AMBIL DATA TOPPING DARI DATABASE
// ==========================================
$query = $conn->query("
    SELECT id_isian, nama_isian, gambar, harga, stok, status_isian
    FROM isian
    ORDER BY id_isian ASC
");

if (!$query) {
    die("Gagal mengambil data topping: " . htmlspecialchars($conn->error));
}

$daftar_isian = [];

while ($row = $query->fetch_assoc()) {
    $daftar_isian[(int)$row['id_isian']] = $row;
}

// ==========================================
// AMBIL KERANJANG DARI SESSION
// ==========================================
$keranjang = $_SESSION['keranjang'] ?? [];

if (!is_array($keranjang)) {
    $keranjang = [];
    $_SESSION['keranjang'] = [];
}

// ==========================================
// MENERIMA DATA DARI MENU.PHP
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_data'])) {

    $data = json_decode($_POST['cart_data'], true);

    $level = filter_var(
        $_POST['level_pedas'] ?? null,
        FILTER_VALIDATE_INT
    );

    $kuah = $_POST['jenis_kuah'] ?? '';
    $penyajian = $_POST['jenis_penyajian'] ?? '';

    $valid = true;
    $keranjang_baru = [];

    // Periksa format dan pilihan pesanan
    if (
        !is_array($data) ||
        $level === false ||
        $level === null ||
        $level < 0 ||
        $level > 5 ||
        !in_array($kuah, ['Nyemek', 'Kuah'], true) ||
        !in_array($penyajian, ['Dibungkus', 'Di makan di tempat'], true)
    ) {
        $valid = false;
        $pesan_error = "Data pesanan tidak valid. Silakan pilih pesanan kembali.";
    }

    // Periksa setiap topping
    if ($valid) {

        foreach ($data as $item) {

            if (!is_array($item)) {
                $valid = false;
                $pesan_error = "Format pilihan topping tidak valid.";
                break;
            }

            $id = filter_var(
                $item['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $jumlah = filter_var(
                $item['qty'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $id === false ||
                $jumlah === false ||
                $id === null ||
                $jumlah === null ||
                $id <= 0 ||
                $jumlah <= 0 ||
                !isset($daftar_isian[$id])
            ) {
                $valid = false;
                $pesan_error = "Pilihan topping tidak valid.";
                break;
            }

            $isian = $daftar_isian[$id];

            $stok = (int)$isian['stok'];
            $status = strtolower(trim($isian['status_isian']));

            if ($status !== 'tersedia') {
                $valid = false;
                $pesan_error = "Topping " . $isian['nama_isian'] . " sedang tidak tersedia.";
                break;
            }

            if ($jumlah > $stok) {
                $valid = false;
                $pesan_error = "Stok topping " . $isian['nama_isian'] . " tidak mencukupi.";
                break;
            }

            // Simpan ID dan jumlah topping
            $keranjang_baru[$id] = $jumlah;
        }
    }

    // Simpan data keranjang ke session
    if ($valid && count($keranjang_baru) > 0) {

        $_SESSION['keranjang'] = $keranjang_baru;
        $_SESSION['level_pedas'] = $level;
        $_SESSION['jenis_kuah'] = $kuah;
        $_SESSION['jenis_penyajian'] = $penyajian;

        header("Location: keranjang.php");
        exit;
    }

    if ($valid && count($keranjang_baru) === 0) {
        $pesan_error = "Keranjang masih kosong. Silakan pilih topping terlebih dahulu.";
    }
}

// ==========================================
// PROSES TOMBOL TAMBAH, KURANG, DAN HAPUS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {

    $id = filter_var(
        $_POST['id_isian'] ?? null,
        FILTER_VALIDATE_INT
    );

    $aksi = $_POST['aksi'];

    $keranjang = $_SESSION['keranjang'] ?? [];

    if (
        $id !== false &&
        $id !== null &&
        $id > 0 &&
        isset($daftar_isian[$id]) &&
        isset($keranjang[$id])
    ) {

        $stok = (int)$daftar_isian[$id]['stok'];

        $status = strtolower(
            trim($daftar_isian[$id]['status_isian'])
        );

        $jumlah_sekarang = (int)$keranjang[$id];

        if ($aksi === 'tambah') {

            if ($status !== 'tersedia') {

                $_SESSION['pesan_keranjang'] = "Topping tersebut sedang tidak tersedia.";

            } elseif ($jumlah_sekarang < $stok) {

                $keranjang[$id] = $jumlah_sekarang + 1;

            } else {

                $_SESSION['pesan_keranjang'] = "Jumlah topping sudah mencapai batas stok.";

            }

        } elseif ($aksi === 'kurang') {

            $keranjang[$id] = $jumlah_sekarang - 1;

            if ($keranjang[$id] <= 0) {
                unset($keranjang[$id]);
            }

        } elseif ($aksi === 'hapus') {

            unset($keranjang[$id]);

        }
    }

    $_SESSION['keranjang'] = $keranjang;

    header("Location: keranjang.php");
    exit;
}

// ==========================================
// AMBIL PESAN SEMENTARA
// ==========================================
if (isset($_SESSION['pesan_keranjang'])) {
    $pesan_error = $_SESSION['pesan_keranjang'];
    unset($_SESSION['pesan_keranjang']);
}

// ==========================================
// FUNGSI GAMBAR TOPPING (sama dengan menu.php)
// ==========================================
function getGambarTopping($nama, $gambar_db = null)
{
    // ISI SESUAI LOKASI FOLDER assets MILIK ADMIN, contoh:
    //   'https://situsadmin.com/assets/'  (admin beda domain)
    //   '../assets/'                      (pelanggan di subfolder admin)
    //   ''                                (admin & pelanggan satu folder assets)
    $url_assets_admin = '../assets/';

    // 1. Gambar yang diunggah lewat Kelola Isian (nama file ada di database)
    if (!empty($gambar_db)) {
        $gambar_db = basename((string)$gambar_db);

        if (file_exists(__DIR__ . '/assets/' . $gambar_db)) {
            return 'assets/' . rawurlencode($gambar_db);
        }

        if ($url_assets_admin !== '') {
            return rtrim($url_assets_admin, '/') . '/' . rawurlencode($gambar_db);
        }
    }

    // 2. Gambar bawaan berdasarkan nama topping
    $nama_bersih = strtolower(trim((string)$nama));

    $mapping = [
        'kerupuk bawang' => 'kerupuk bawang',
        'kerupuk udang' => 'kerupuk udang',
        'kerupuk mawar putih' => 'kerupuk mawar putih',
        'kerupuk mawar warna warni' => 'kerupuk mawar warna warni',
        'makaroni' => 'makaroni',
        'makaroni spiral' => 'makaroni spiral',
        'kerupuk rantai' => 'kerupuk rantai',
        'cikuwa' => 'cikuwa',
        'fishball' => 'fish ball',
        'salmonball' => 'salmon ball',
        'odeng' => 'odeng',
        'crabb stick' => 'crab stick',
        'otak-otak' => 'otak otak',
        'scallob' => 'scallop',
        'fish roll' => 'fish roll',
        'twister' => 'twister',
        'tempura' => 'tempura',
        'telur' => 'telur',
        'cumi' => 'cumi',
        'tofu' => 'tofu',
        'bihun' => 'mie bihun',
        'bakso' => 'bakso',
        'ceker' => 'ceker',
        'sosis kecil' => 'sosis kecil',
        'sosis merah' => 'sosis merah',
        'sosis besar' => 'sosis besar',
        'cuanki lidah' => 'cuanki lidah',
        'pilus cikur' => 'pilus cikur',
        'siomay kering' => 'siomay kering',
        'jamur enoki' => 'jamur enoki',
        'pokcoy' => 'pokcoy',
        'dumpling ayam' => 'dumpling ayam',
        'dumpling keju' => 'dumpling keju',
        'mie kuning' => 'mie kuning',
        'sawi putih' => 'sawi putih',
        'sawi hijau' => 'sawi hijau'
    ];

    $file_name = $mapping[$nama_bersih] ?? $nama_bersih;

    foreach (['jpg', 'jpeg', 'png', 'webp', 'JPG', 'JPEG', 'PNG'] as $ext) {
        $path = 'assets/' . $file_name . '.' . $ext;

        if (file_exists(__DIR__ . '/' . $path)) {
            return $path;
        }
    }

    return 'assets/gambar seblak full toping.jpg';
}

// ==========================================
// SIAPKAN DETAIL PESANAN DAN HITUNG TOTAL
// ==========================================
$keranjang = $_SESSION['keranjang'] ?? [];

$detail_keranjang = [];
$total_harga = 0;
$total_item = 0;
$ada_topping_tidak_valid = false;

foreach ($keranjang as $id => $jumlah) {

    $id = (int)$id;
    $jumlah = (int)$jumlah;

    // Periksa apakah topping masih ada di database
    if (!isset($daftar_isian[$id]) || $jumlah <= 0) {

        $ada_topping_tidak_valid = true;
        continue;
    }

    $item = $daftar_isian[$id];

    $stok = (int)$item['stok'];
    $status = strtolower(trim($item['status_isian']));

    // Topping yang tidak tersedia atau stoknya tidak mencukupi
    // tidak dihitung sebagai pesanan yang valid.
    $item_valid = (
        $status === 'tersedia' &&
        $stok > 0 &&
        $jumlah <= $stok
    );

    if (!$item_valid) {
        $ada_topping_tidak_valid = true;
    }

    // Harga diambil langsung dari database
    $harga = (float)$item['harga'];
    $subtotal = $harga * $jumlah;

    $detail_keranjang[] = [
        'id' => $id,
        'nama' => $item['nama_isian'],
        'gambar' => getGambarTopping($item['nama_isian'], $item['gambar'] ?? null),
        'harga' => $harga,
        'jumlah' => $jumlah,
        'stok' => $stok,
        'status' => $status,
        'valid' => $item_valid,
        'subtotal' => $subtotal
    ];

    // Hanya topping yang valid yang dihitung ke total
    if ($item_valid) {
        $total_harga += $subtotal;
        $total_item += $jumlah;
    }
}

// ==========================================
// PERIKSA MINIMAL PEMBELIAN
// ==========================================
$memenuhi_minimal = (
    $total_harga >= $minimal_pembelian &&
    !$ada_topping_tidak_valid
);

$kekurangan = max(
    0,
    $minimal_pembelian - $total_harga
);

$persen_minimal = $minimal_pembelian > 0
    ? (int)min(100, round(($total_harga / $minimal_pembelian) * 100))
    : 100;

// ==========================================
// AMBIL PILIHAN PELANGGAN DARI SESSION
// ==========================================
$level_pedas = (int)($_SESSION['level_pedas'] ?? 1);
$jenis_kuah = $_SESSION['jenis_kuah'] ?? 'Nyemek';
$jenis_penyajian = $_SESSION['jenis_penyajian'] ?? 'Dibungkus';

// ==========================================
// FUNGSI FORMAT RUPIAH
// ==========================================
function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Keranjang - Seblak 3 Saudara</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:wght@300;400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        * { font-family: 'Inria Serif', serif; }
        body { background: #F5F0E8; overflow-x: clip; }

        .sidebar { transition: transform .3s ease; height: 100vh; height: 100dvh; overflow-y: auto; }

        .card { background: #fff; border: 1px solid #EAD9CF; border-radius: 1rem; }
        .item-card { transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease; animation: naik .4s ease both; }
        .item-card:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(123, 30, 30, .09); border-color: #D9B8A8; }
        @keyframes naik { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        .avatar { background: linear-gradient(135deg, #7B1E1E 0%, #C94F4F 100%); }

        .qty-pill { display: inline-flex; align-items: center; background: #FDF6F0; border: 1px solid #EAD9CF; border-radius: 999px; padding: 3px; }
        .qty-btn { width: 34px; height: 34px; border-radius: 999px; font-weight: 700; color: #7B1E1E; transition: .15s ease; display: flex; align-items: center; justify-content: center; }
        .qty-btn:hover:not(:disabled) { background: #7B1E1E; color: #fff; }
        .qty-btn:disabled { color: #C9BDB8; cursor: not-allowed; }

        .btn-checkout { background: linear-gradient(135deg, #7B1E1E 0%, #A42A2A 100%); transition: .2s ease; box-shadow: 0 8px 20px rgba(123, 30, 30, .28); }
        .btn-checkout:hover { transform: translateY(-1px); box-shadow: 0 12px 26px rgba(123, 30, 30, .36); }
        .btn-disabled { background: #CDBDB7; cursor: not-allowed; box-shadow: none; }

        .progress-track { background: #F1E4DC; height: 10px; border-radius: 999px; overflow: hidden; }
        .progress-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #E08A3C, #D94A3D); transition: width .6s ease; }
        .progress-fill.selesai { background: linear-gradient(90deg, #4A7C59, #6BAA7C); }

        .bar-bawah { padding-bottom: max(.75rem, env(safe-area-inset-bottom)); }

        .main-content { padding-bottom: 110px; }
    </style>
    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>

<body class="min-h-screen">

<!-- HEADER MOBILE -->
<header class="md:hidden sticky top-0 z-40 bg-[#7B1E1E] text-white px-4 py-3 flex items-center justify-between shadow-md">
    <button type="button" onclick="bukaSidebar()" class="w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center" aria-label="Buka menu">
        <i class="fa-solid fa-bars"></i>
    </button>
    <div class="text-center">
        <p class="text-xs opacity-80 leading-none">Pelanggan</p>
        <p class="font-bold text-sm leading-tight">Seblak 3 Saudara</p>
    </div>
    <div class="relative w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center">
        <i class="fa-solid fa-cart-shopping"></i>
        <?php if ($total_item > 0): ?>
            <span class="absolute -top-1 -right-1 bg-[#F5B544] text-[#4A1111] text-[10px] font-bold min-w-[18px] h-[18px] px-1 rounded-full flex items-center justify-center"><?= (int)$total_item ?></span>
        <?php endif; ?>
    </div>
</header>

<div id="overlaySidebar" onclick="tutupSidebar()" class="hidden fixed inset-0 bg-black/50 z-40 md:hidden"></div>

<div class="flex min-h-screen">

    <!-- SIDEBAR -->
    <aside id="sidebar" class="sidebar fixed top-0 left-0 z-50 w-56 bg-[#7B1E1E] text-white flex flex-col p-4 -translate-x-full md:translate-x-0">
        <div class="flex flex-col items-center mb-8">
            <svg width="50" height="50" viewBox="0 0 100 100" fill="none">
                <path d="M15 45 H85 C85 65 70 80 50 80 C30 80 15 65 15 45 Z" stroke="white" stroke-width="3" fill="none"/>
                <path d="M50 20 C50 15 48 12 50 8" stroke="white" stroke-width="3" stroke-linecap="round"/>
                <path d="M38 22 C38 17 36 14 38 10" stroke="white" stroke-width="3" stroke-linecap="round"/>
                <path d="M62 22 C62 17 60 14 62 10" stroke="white" stroke-width="3" stroke-linecap="round"/>
                <ellipse cx="50" cy="45" rx="35" ry="5" stroke="white" stroke-width="3" fill="none"/>
            </svg>
            <h2 class="text-lg font-bold mt-2">Seblak</h2>
            <p class="text-sm">3 Saudara</p>
        </div>

        <nav class="space-y-2 text-sm flex-1 min-h-0">
            <a href="menu.php" class="flex items-center gap-3 px-3 py-3 rounded-lg hover:bg-[#5E1616] transition">
                <i class="fa-solid fa-bowl-food w-4"></i> Menu Seblak
            </a>
            <a href="keranjang.php" class="flex items-center justify-between px-3 py-3 rounded-lg bg-[#5E1616] font-bold">
                <span class="flex items-center gap-3"><i class="fa-solid fa-cart-shopping w-4"></i> Keranjang</span>
                <?php if ($total_item > 0): ?>
                    <span class="bg-[#F5B544] text-[#4A1111] text-xs px-2 rounded-full"><?= (int)$total_item ?></span>
                <?php endif; ?>
            </a>
        </nav>

        <div class="mt-4 pt-4 border-t border-white/20 shrink-0">
            <div class="flex items-center gap-3 px-3 py-2 mb-2">
                <div class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center shrink-0"><i class="fa-solid fa-user"></i></div>
                <div class="min-w-0">
                    <p class="font-bold text-sm truncate"><?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-[10px] text-white/70">Pelanggan</p>
                </div>
            </div>
            <a href="dashboard_pelanggan.php" class="flex items-center gap-3 px-3 py-2 rounded-lg bg-[#5E1616] text-sm hover:bg-[#4A1111] transition mb-2">
                <i class="fa-solid fa-user-pen w-4"></i> Ganti Nama
            </a>
        </div>
    </aside>

    <!-- KONTEN UTAMA -->
    <main class="main-content flex-1 min-w-0 ml-0 md:ml-56">
        <div class="p-4 sm:p-6 lg:p-8 max-w-[1400px] mx-auto">

            <!-- PROGRESS LANGKAH -->
            <nav class="flex items-center justify-center gap-2 sm:gap-4 mb-6 text-xs sm:text-sm" aria-label="Langkah pemesanan">
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-full bg-[#7B1E1E] text-white flex items-center justify-center text-xs font-bold"><i class="fa-solid fa-cart-shopping text-[11px]"></i></span>
                    <span class="font-bold text-[#7B1E1E]">Keranjang</span>
                </div>
                <span class="w-8 sm:w-16 h-[2px] bg-[#D9B8A8]"></span>
                <div class="flex items-center gap-2 opacity-60">
                    <span class="w-7 h-7 rounded-full bg-white border-2 border-[#D9B8A8] text-[#7B1E1E] flex items-center justify-center text-xs font-bold">2</span>
                    <span class="font-semibold text-gray-600">Checkout</span>
                </div>
                <span class="w-8 sm:w-16 h-[2px] bg-[#EAD9CF]"></span>
                <div class="flex items-center gap-2 opacity-60">
                    <span class="w-7 h-7 rounded-full bg-white border-2 border-[#D9B8A8] text-[#7B1E1E] flex items-center justify-center text-xs font-bold">3</span>
                    <span class="font-semibold text-gray-600">Selesai</span>
                </div>
            </nav>

            <!-- JUDUL -->
            <section class="mb-6">
                <h1 class="text-2xl sm:text-3xl font-bold text-[#1A1A1A]">Keranjang Saya</h1>
                <p class="text-sm text-gray-500 mt-1">
                    Halo, <span class="font-bold text-[#7B1E1E]"><?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?></span>. Periksa lagi pesananmu sebelum checkout.
                </p>
            </section>

            <!-- PESAN ERROR -->
            <?php if ($pesan_error !== ''): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 mb-5 text-sm flex items-start gap-3">
                    <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                    <span><?= htmlspecialchars($pesan_error, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <?php if (count($detail_keranjang) > 0): ?>

            <div class="grid grid-cols-1 gap-6 items-start">

                <!-- ============ DAFTAR TOPPING ============ -->
                <section class="min-w-0 space-y-4">

                    <!-- Bar minimal pembelian (gaya "gratis ongkir") -->
                    <div class="card p-4 sm:p-5">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-full <?= $memenuhi_minimal ? 'bg-green-100 text-green-600' : 'bg-orange-100 text-orange-500' ?> flex items-center justify-center shrink-0">
                                <i class="fa-solid <?= $memenuhi_minimal ? 'fa-circle-check' : 'fa-bag-shopping' ?>"></i>
                            </div>
                            <div class="min-w-0">
                                <?php if ($ada_topping_tidak_valid): ?>
                                    <p class="font-bold text-sm text-red-600">Ada topping yang bermasalah</p>
                                    <p class="text-xs text-gray-500">Hapus topping yang habis atau kurangi jumlahnya dulu.</p>
                                <?php elseif ($memenuhi_minimal): ?>
                                    <p class="font-bold text-sm text-green-700">Minimal pembelian terpenuhi</p>
                                    <p class="text-xs text-gray-500">Pesananmu siap untuk checkout.</p>
                                <?php else: ?>
                                    <p class="font-bold text-sm text-[#1A1A1A]">Tambah <span class="text-[#D94A3D]"><?= rupiah($kekurangan) ?></span> lagi untuk checkout</p>
                                    <p class="text-xs text-gray-500">Minimal pembelian <?= rupiah($minimal_pembelian) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill <?= $memenuhi_minimal ? 'selesai' : '' ?>" style="width: <?= $persen_minimal ?>%"></div>
                        </div>
                    </div>

                    <div class="flex items-end justify-between pt-2">
                        <div>
                            <h2 class="text-lg font-bold text-[#1A1A1A]">Topping Pilihan</h2>
                            <p class="text-xs text-gray-500"><?= (int)$total_item ?> topping dipilih</p>
                        </div>
                        <a href="menu.php" class="text-xs sm:text-sm text-[#7B1E1E] font-bold hover:underline">
                            <i class="fa-solid fa-plus mr-1"></i> Tambah topping
                        </a>
                    </div>

                    <?php foreach ($detail_keranjang as $i => $item): ?>
                        <div class="card item-card p-4 sm:p-5 <?= !$item['valid'] ? 'border-red-300 bg-red-50/40' : '' ?>" style="animation-delay: <?= $i * 0.05 ?>s">
                            <div class="flex gap-4">

                                <!-- Gambar topping -->
                                <div class="relative w-16 h-16 sm:w-20 sm:h-20 rounded-xl overflow-hidden bg-[#F5F0E8] border border-[#EAD9CF] shrink-0 shadow-md">
                                    <img src="<?= htmlspecialchars($item['gambar'], ENT_QUOTES, 'UTF-8') ?>"
                                         alt="<?= htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8') ?>"
                                         class="w-full h-full object-cover <?= !$item['valid'] ? 'grayscale opacity-70' : '' ?>"
                                         loading="lazy"
                                         onerror="this.onerror=null;this.src='assets/gambar%20seblak%20full%20toping.jpg';">
                                </div>

                                <div class="flex-1 min-w-0">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <h3 class="font-bold text-[#1A1A1A] text-base sm:text-lg leading-tight break-words"><?= htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8') ?></h3>
                                            <p class="text-xs text-gray-500 mt-1"><?= rupiah($item['harga']) ?> / item</p>
                                            <?php if ($item['valid']): ?>
                                                <?php if ($item['stok'] <= 5): ?>
                                                    <span class="inline-flex items-center gap-1 mt-2 text-[10px] font-bold text-orange-600 bg-orange-50 border border-orange-200 px-2 py-0.5 rounded-full">
                                                        <i class="fa-solid fa-fire"></i> Sisa <?= (int)$item['stok'] ?>
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="inline-flex items-center gap-1 mt-2 text-[10px] font-bold text-red-600 bg-red-100 px-2 py-0.5 rounded-full">
                                                    <i class="fa-solid fa-circle-exclamation"></i> Tidak tersedia / stok kurang
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <form method="POST">
                                            <input type="hidden" name="id_isian" value="<?= (int)$item['id'] ?>">
                                            <button type="submit" name="aksi" value="hapus" class="w-9 h-9 rounded-full text-gray-400 hover:bg-red-50 hover:text-red-500 transition" aria-label="Hapus topping" title="Hapus">
                                                <i class="fa-solid fa-trash-can text-sm"></i>
                                            </button>
                                        </form>
                                    </div>

                                    <div class="flex items-center justify-between gap-3 mt-3">
                                        <form method="POST" class="qty-pill">
                                            <input type="hidden" name="id_isian" value="<?= (int)$item['id'] ?>">
                                            <button type="submit" name="aksi" value="kurang" class="qty-btn" aria-label="Kurangi">−</button>
                                            <span class="font-bold text-sm w-8 text-center"><?= (int)$item['jumlah'] ?></span>
                                            <button type="submit" name="aksi" value="tambah" class="qty-btn" aria-label="Tambah"
                                                <?= (!$item['valid'] || $item['jumlah'] >= $item['stok']) ? 'disabled' : '' ?>>+</button>
                                        </form>

                                        <div class="text-right">
                                            <p class="text-[10px] uppercase tracking-wide text-gray-400">Subtotal</p>
                                            <p class="font-bold text-[#7B1E1E] text-base sm:text-lg"><?= rupiah($item['subtotal']) ?></p>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>
                    <?php endforeach; ?>

                </section>

                <!-- ============ PILIHAN SEBLAK ============ -->
                <aside>
                    <div class="card p-5">

                        <div class="flex items-center justify-between mb-4">
                            <h2 class="font-bold text-lg text-[#1A1A1A]">Pilihan Seblak</h2>
                            <a href="menu.php" class="text-xs text-[#7B1E1E] font-bold hover:underline">
                                <i class="fa-solid fa-pen mr-1"></i> Ubah
                            </a>
                        </div>

                        <div class="space-y-3 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500"><i class="fa-solid fa-pepper-hot w-5 text-[#D94A3D]"></i> Level pedas</span>
                                <span class="flex items-center gap-0.5">
                                    <?php if ($level_pedas === 0): ?>
                                        <span class="text-xs font-bold text-gray-500">Tidak pedas</span>
                                    <?php else: for ($f = 1; $f <= 5; $f++): ?>
                                        <i class="fa-solid fa-fire text-xs <?= $f <= $level_pedas ? 'text-[#D94A3D]' : 'text-gray-200' ?>"></i>
                                    <?php endfor; ?>
                                        <span class="ml-1 font-bold text-[#1A1A1A]"><?= $level_pedas ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500"><i class="fa-solid fa-bowl-rice w-5 text-[#7B1E1E]"></i> Jenis kuah</span>
                                <span class="font-bold bg-[#FDF6F0] border border-[#EAD9CF] px-3 py-0.5 rounded-full text-xs"><?= htmlspecialchars($jenis_kuah, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500"><i class="fa-solid fa-bag-shopping w-5 text-[#7B1E1E]"></i> Penyajian</span>
                                <span class="font-bold bg-[#FDF6F0] border border-[#EAD9CF] px-3 py-0.5 rounded-full text-xs text-right"><?= htmlspecialchars($jenis_penyajian, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </div>

                        <!-- Total + tombol: hanya desktop (di HP sudah ada bar bawah) -->
                        <div class="hidden">
                            <div class="flex justify-between items-end gap-3 mb-4">
                                <div>
                                    <p class="text-xs text-gray-400"><?= (int)$total_item ?> topping</p>
                                    <p class="font-bold text-[#1A1A1A]">Total</p>
                                </div>
                                <p class="text-2xl font-bold text-[#7B1E1E]"><?= rupiah($total_harga) ?></p>
                            </div>

                            <?php if ($memenuhi_minimal): ?>
                                <a href="checkout.php" class="btn-checkout w-full flex items-center justify-center gap-2 text-white font-bold py-3.5 rounded-xl">
                                    Lanjut ke Checkout <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            <?php else: ?>
                                <button type="button" disabled class="btn-disabled w-full flex items-center justify-center gap-2 text-white font-bold py-3.5 rounded-xl">
                                    <i class="fa-solid fa-lock"></i> Belum Bisa Checkout
                                </button>
                                <?php if (!$ada_topping_tidak_valid): ?>
                                    <a href="menu.php" class="block text-center text-xs font-bold text-[#7B1E1E] hover:underline mt-3">
                                        <i class="fa-solid fa-plus mr-1"></i> Tambah topping <?= rupiah($kekurangan) ?> lagi
                                    </a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>

                    </div>
                </aside>

            </div>

            <!-- BAR CHECKOUT MELAYANG (HP & tablet) -->
            <div class="fixed bottom-0 left-0 right-0 md:left-56 z-30 bg-white border-t border-[#EAD9CF] shadow-[0_-8px_24px_rgba(80,30,20,.1)] px-4 pt-3 bar-bawah">
                <div class="max-w-[1400px] mx-auto flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[11px] text-gray-400"><?= (int)$total_item ?> topping · Total</p>
                        <p class="text-xl sm:text-2xl font-bold text-[#7B1E1E] leading-tight"><?= rupiah($total_harga) ?></p>
                    </div>
                    <?php if ($memenuhi_minimal): ?>
                        <a href="checkout.php" class="btn-checkout flex items-center justify-center gap-2 text-white font-bold text-sm px-6 py-3 rounded-xl shrink-0">
                            Checkout <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    <?php else: ?>
                        <button type="button" disabled class="btn-disabled flex items-center justify-center gap-2 text-white font-bold text-sm px-5 py-3 rounded-xl shrink-0">
                            <i class="fa-solid fa-lock"></i> <?= $ada_topping_tidak_valid ? 'Cek Topping' : 'Min. ' . rupiah($minimal_pembelian) ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php else: ?>

            <!-- KERANJANG KOSONG -->
            <div class="card p-8 sm:p-14 text-center">
                <div class="w-24 h-24 mx-auto rounded-full bg-gradient-to-br from-[#7B1E1E]/10 to-[#C94F4F]/10 text-[#7B1E1E] flex items-center justify-center text-4xl mb-5">
                    <i class="fa-solid fa-cart-shopping"></i>
                </div>
                <h2 class="text-xl sm:text-2xl font-bold text-[#7B1E1E]">Keranjangmu Masih Kosong</h2>
                <p class="text-sm text-gray-500 mt-2 mb-7">Belum ada topping yang dipilih. Yuk, racik seblak favoritmu sekarang!</p>
                <a href="menu.php" class="btn-checkout inline-flex items-center gap-2 text-white font-bold text-sm px-7 py-3.5 rounded-xl">
                    <i class="fa-solid fa-bowl-food"></i> Mulai Pilih Topping
                </a>
            </div>

            <?php endif; ?>

            <footer class="text-center text-xs text-gray-400 mt-10 pb-5">
                © <?= date('Y') ?> Seblak 3 Saudara
            </footer>

        </div>
    </main>
</div>

<script>
    function bukaSidebar() {
        document.getElementById('sidebar').classList.remove('-translate-x-full');
        document.getElementById('overlaySidebar').classList.remove('hidden');
    }
    function tutupSidebar() {
        document.getElementById('sidebar').classList.add('-translate-x-full');
        document.getElementById('overlaySidebar').classList.add('hidden');
    }
</script>

</body>
</html>