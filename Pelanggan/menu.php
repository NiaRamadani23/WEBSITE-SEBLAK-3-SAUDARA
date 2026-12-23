<?php
session_start();
require 'config/database.php';

// ==========================================
// 1. CEK SESSION PELANGGAN
// ==========================================

if (empty($_SESSION['nama_pelanggan']) || empty($_SESSION['google_id'])) {
    header("Location: dashboard_pelanggan.php");
    exit;
}

$nama_pelanggan = $_SESSION['nama_pelanggan'];
$minimal_pembelian = 10000;

// ==========================================
// 2. PROSES RESET KERANJANG
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_keranjang'])) {
    $_SESSION['keranjang'] = [];
    $_SESSION['level_pedas'] = 1;
    $_SESSION['jenis_kuah'] = 'Nyemek';
    $_SESSION['jenis_penyajian'] = 'Dibungkus';

    header("Location: menu.php");
    exit;
}

// ==========================================
// 3. PASTIKAN PENYAJIAN SELALU DIBUNGKUS
// ==========================================

$_SESSION['jenis_penyajian'] = 'Dibungkus';

// ==========================================
// 4. AMBIL DATA TOPPING DARI DATABASE
// ==========================================

$query = $conn->query("
    SELECT *
    FROM isian
    ORDER BY id_isian ASC
");

if (!$query) {
    die("Gagal mengambil data topping: " . htmlspecialchars($conn->error));
}

$data_isian = [];

while ($row = $query->fetch_assoc()) {
    $data_isian[] = $row;
}

// ==========================================
// 5. FUNGSI GAMBAR TOPPING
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
// 6. SIAPKAN DATA UNTUK JAVASCRIPT
// ==========================================

$data_js = [];

foreach ($data_isian as $item) {
    $data_js[] = [
        'id' => (int)$item['id_isian'],
        'nama' => $item['nama_isian'],
        'harga' => (float)$item['harga'],
        'stok' => (int)$item['stok'],
        'status' => $item['status_isian']
    ];
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

    <title>Menu Pelanggan - Seblak 3 Saudara</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:ital,wght@0,300;0,400;0,700;1,400&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        * {
            font-family: 'Inria Serif', serif;
        }

        html {
            -webkit-text-size-adjust: 100%;
        }

        body {
            background: #F5F0E8;
            overflow-x: hidden;
        }

        body.kunci-scroll {
            overflow: hidden;
        }

        .menu-card {
            transition: transform .25s ease, box-shadow .25s ease;
        }

        @media (hover: hover) {
            .menu-card:hover {
                transform: translateY(-4px);
                box-shadow: 0 10px 25px rgba(0,0,0,.08);
            }
        }

        /* Sidebar selalu setinggi layar HP */
        .sidebar-tinggi {
            height: 100vh;
            height: 100dvh;
        }

        /* Header mobile aman dari poni / status bar */
        .header-mobile {
            padding-top: max(0.75rem, env(safe-area-inset-top));
        }

        /* Bar keranjang bawah (mobile) */
        .bar-keranjang {
            bottom: max(1rem, env(safe-area-inset-bottom));
        }

        .sheet-mobile {
            transition: transform .35s cubic-bezier(.22,.9,.35,1),
                        opacity .25s ease,
                        visibility .25s;
            transform: translateY(100%);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }

        .sheet-mobile.open {
            transform: translateY(0);
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .safe-bottom {
            padding-bottom: max(1rem, env(safe-area-inset-bottom));
        }

        .cart-scroll::-webkit-scrollbar,
        .sidebar-scroll::-webkit-scrollbar {
            width: 4px;
        }

        .cart-scroll::-webkit-scrollbar-thumb {
            background: #e5d5c8;
            border-radius: 10px;
        }

        .sidebar-scroll::-webkit-scrollbar-thumb {
            background: rgba(255,255,255,.25);
            border-radius: 10px;
        }

        @media (max-width: 360px) {
            .menu-grid {
                gap: 8px;
            }

            .menu-info {
                padding: 9px;
            }
        }
    </style>
    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>

<body class="bg-[#F5F0E8] min-h-screen">

<!-- ======================================
     HEADER MOBILE
====================================== -->

<header class="header-mobile md:hidden sticky top-0 z-40 bg-[#7B1E1E] text-white px-4 pb-3 flex items-center justify-between shadow-md">

    <button type="button"
            onclick="bukaSidebarMobile()"
            class="w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center"
            aria-label="Buka menu">
        <i class="fa-solid fa-bars"></i>
    </button>

    <div class="text-center">
        <p class="text-xs opacity-80 leading-none">Pelanggan</p>
        <p class="font-bold text-sm leading-tight">Seblak 3 Saudara</p>
    </div>

    <button type="button"
            onclick="bukaSheetMobile()"
            class="relative w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center"
            aria-label="Buka keranjang">
        <i class="fa-solid fa-cart-shopping"></i>
    </button>

</header>

<!-- ======================================
     SIDEBAR MOBILE OVERLAY
====================================== -->

<div id="overlaySidebarMobile"
     onclick="tutupSidebarMobile()"
     class="hidden fixed inset-0 bg-black/50 z-[59] md:hidden">
</div>

<div class="flex min-h-screen">

    <!-- ======================================
         SIDEBAR
    ====================================== -->

    <aside id="sidebarAsli"
           class="sidebar-tinggi w-64 max-w-[85vw] md:w-56 bg-[#7B1E1E] text-white flex flex-col fixed top-0 left-0 z-[60] -translate-x-full md:translate-x-0 transition-transform duration-300">

        <button type="button"
                onclick="tutupSidebarMobile()"
                class="md:hidden absolute top-3 right-3 w-9 h-9 rounded-lg bg-white/10 flex items-center justify-center"
                aria-label="Tutup menu">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="sidebar-scroll flex-1 overflow-y-auto p-4 pt-5">

            <div class="flex flex-col items-center mb-5 md:mb-8">

                <svg class="w-10 h-10 md:w-[50px] md:h-[50px]" viewBox="0 0 100 100" fill="none">

                    <path d="M15 45 H85 C85 65 70 80 50 80 C30 80 15 65 15 45 Z"
                          stroke="white" stroke-width="3" fill="none"/>

                    <path d="M50 20 C50 15 48 12 50 8"
                          stroke="white" stroke-width="3" stroke-linecap="round"/>

                    <path d="M38 22 C38 17 36 14 38 10"
                          stroke="white" stroke-width="3" stroke-linecap="round"/>

                    <path d="M62 22 C62 17 60 14 62 10"
                          stroke="white" stroke-width="3" stroke-linecap="round"/>

                    <ellipse cx="50" cy="45" rx="35" ry="5"
                             stroke="white" stroke-width="3" fill="none"/>

                </svg>

                <h2 class="text-lg font-bold mt-2 leading-tight">Seblak</h2>
                <p class="text-sm leading-tight">3 Saudara</p>

            </div>

            <!-- NAVIGASI SIDEBAR -->

            <nav class="space-y-2 text-sm">

                <a href="dashboard_pelanggan.php"
                   class="flex items-center gap-3 px-3 py-2.5 rounded hover:bg-[#5E1616] transition">

                    <i class="fa-solid fa-house w-4"></i>
                    Dashboard

                </a>

                <a href="menu.php"
                   class="flex items-center gap-3 px-3 py-2.5 rounded bg-[#5E1616] font-bold">

                    <i class="fa-solid fa-bowl-food w-4"></i>
                    Menu Seblak

                </a>

                <button type="button"
                        onclick="bukaKeranjang()"
                        class="w-full flex items-center justify-between px-3 py-2.5 rounded hover:bg-[#5E1616] text-left">

                    <span class="flex items-center gap-3">
                        <i class="fa-solid fa-cart-shopping w-4"></i>
                        Keranjang
                    </span>

                    <span id="badgeSidebar"
                          class="hidden bg-[#C94F4F] text-white text-xs px-2 rounded-full">
                        0
                    </span>

                </button>

            </nav>

        </div>

        <!-- BAGIAN BAWAH SIDEBAR -->

        <div class="shrink-0 p-4 border-t border-white/20 safe-bottom">

            <div class="flex items-center gap-3 px-1 mb-3">

                <div class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-user text-sm"></i>
                </div>

                <div class="text-sm min-w-0">

                    <p class="font-bold leading-tight truncate">
                        <?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <p class="text-[10px] text-white/70 leading-tight">
                        Pelanggan
                    </p>

                </div>

            </div>

            <a href="dashboard_pelanggan.php?ganti_nama=1"
               class="flex items-center justify-center gap-2 px-3 py-2.5 rounded bg-[#5E1616] text-sm font-semibold hover:bg-[#4A1111] transition">

                <i class="fa-solid fa-user-pen w-4"></i>
                Ganti Nama

            </a>

        </div>

    </aside>

    <!-- ======================================
         KONTEN UTAMA
    ====================================== -->

    <div class="flex-1 min-w-0 ml-0 md:ml-56 pb-28 lg:pb-0">

        <!-- BAGIAN KETERANGAN NAMA KHUSUS HP SUDAH DIHAPUS -->

        <!-- BANNER -->

        <div class="px-4 md:px-6 pt-3 md:pt-6">

            <div class="bg-[#FDF6F0] rounded-xl p-4 md:p-5 flex flex-col-reverse md:flex-row items-start md:items-center justify-between border border-[#EAD9CF] gap-4 relative overflow-hidden">

                <div class="z-10 w-full md:w-auto">

                    <span class="text-[10px] md:text-xs font-bold text-[#7B1E1E] tracking-wide uppercase">
                        Menu Pelanggan
                    </span>

                    <h1 class="text-xl md:text-2xl font-bold text-[#1A1A1A] mt-1 mb-2 leading-tight break-words">
                        Selamat Datang, <?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?>!
                    </h1>

                    <p class="text-xs md:text-sm text-[#4A4A4A] mb-3 leading-relaxed">
                        Pilih topping favoritmu dan racik seblak sesuai selera.
                    </p>

                    <div class="flex flex-wrap gap-2 text-[10px] md:text-xs">

                        <span class="bg-[#7B1E1E]/10 text-[#7B1E1E] px-2.5 py-1 rounded-full font-semibold">
                            <i class="fa-solid fa-pepper-hot"></i>
                            Bisa pilih level pedas
                        </span>

                        <span class="bg-[#4A7C59]/10 text-[#4A7C59] px-2.5 py-1 rounded-full font-semibold">
                            <i class="fa-solid fa-box"></i>
                            <?= count($data_isian) ?> pilihan topping
                        </span>

                    </div>

                </div>

                <img src="assets/gambar%20seblak%20full%20toping.jpg"
                     alt="Seblak 3 Saudara"
                     class="w-full h-36 md:w-40 md:h-28 object-cover rounded-lg shadow-md shrink-0">

            </div>

            <!-- INFORMASI MINIMAL PEMBELIAN -->

            <div class="mt-4 bg-[#7B1E1E] text-white rounded-xl px-4 py-3 flex items-center gap-3 shadow-sm">

                <div class="w-10 h-10 rounded-full bg-white/15 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-cart-shopping"></i>
                </div>

                <div class="min-w-0">

                    <p class="font-bold text-sm">
                        Minimal Pembelian Rp10.000
                    </p>

                    <p class="text-xs text-white/80">
                        Pilih topping dengan total minimal Rp10.000 untuk melanjutkan pembayaran QRIS.
                    </p>

                </div>

            </div>

        </div>

        <!-- ======================================
             AREA MENU DAN KERANJANG
        ====================================== -->

        <div class="flex flex-col lg:flex-row gap-6 p-4 md:p-6">

            <!-- DAFTAR TOPPING -->

            <div class="flex-1 min-w-0">

                <div class="flex items-center justify-between gap-3 mb-4">

                    <div>

                        <h2 class="font-bold text-lg text-[#1A1A1A]">
                            Isi / Isian
                        </h2>

                        <p class="text-xs text-gray-500 mt-1">
                            Pilih topping yang kamu inginkan.
                        </p>

                    </div>

                    <span class="text-xs bg-[#7B1E1E]/10 text-[#7B1E1E] px-3 py-1.5 rounded-full font-semibold whitespace-nowrap">
                        <?= count($data_isian) ?> topping
                    </span>

                </div>

                <div class="menu-grid grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3 lg:gap-4 items-stretch">

                    <?php foreach ($data_isian as $row): ?>

                        <?php
                        $stok = (int)$row['stok'];

                        $stok_habis = $stok <= 0 ||
                            strtolower(trim($row['status_isian'])) !== 'tersedia';

                        $stok_hampir = $stok > 0 && $stok <= 5;

                        $gambar = getGambarTopping($row['nama_isian'], $row['gambar'] ?? null);
                        ?>

                        <div class="menu-card h-full bg-white rounded-xl overflow-hidden shadow-sm border border-[#EAD9CF] <?= $stok_habis ? 'opacity-70' : '' ?> flex flex-col">

                            <div class="relative aspect-square bg-[#F5F0E8] overflow-hidden shrink-0">

                                <img src="<?= htmlspecialchars($gambar, ENT_QUOTES, 'UTF-8') ?>"
                                     alt="<?= htmlspecialchars($row['nama_isian'], ENT_QUOTES, 'UTF-8') ?>"
                                     class="w-full h-full object-cover"
                                     loading="lazy"
                                     onerror="this.onerror=null;this.src='assets/gambar%20seblak%20full%20toping.jpg';">

                                <?php if ($stok_habis): ?>

                                    <div class="absolute inset-0 bg-black/50 flex items-center justify-center">

                                        <span class="bg-[#C94F4F] text-white text-xs font-bold px-3 py-1 rounded-full">
                                            Stok habis
                                        </span>

                                    </div>

                                <?php elseif ($stok_hampir): ?>

                                    <div class="absolute top-2 right-2">

                                        <span class="bg-[#E89B3C] text-white text-[10px] font-bold px-2 py-0.5 rounded-full">
                                            Hampir habis
                                        </span>

                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="menu-info p-3 flex-1 flex flex-col justify-between">

                                <div>

                                    <h3 class="font-bold text-sm text-[#1A1A1A] leading-tight mb-1 min-h-[2.1rem] break-words">
                                        <?= htmlspecialchars($row['nama_isian'], ENT_QUOTES, 'UTF-8') ?>
                                    </h3>

                                    <p class="text-xs text-gray-500 mb-2">
                                        Rp <?= number_format((float)$row['harga'], 0, ',', '.') ?>
                                    </p>

                                </div>

                                <div>

                                    <?php if ($stok_habis): ?>

                                        <span class="text-[10px] bg-[#C94F4F]/10 text-[#C94F4F] px-2 py-0.5 rounded-full font-semibold inline-block mb-2">
                                            Tidak tersedia
                                        </span>

                                    <?php elseif ($stok_hampir): ?>

                                        <span class="text-[10px] bg-[#E89B3C]/15 text-[#E89B3C] px-2 py-0.5 rounded-full font-semibold inline-block mb-2">
                                            Sisa <?= $stok ?>
                                        </span>

                                    <?php else: ?>

                                        <span class="text-[10px] bg-[#4A7C59]/10 text-[#4A7C59] px-2 py-0.5 rounded-full font-semibold inline-block mb-2">
                                            Stok: <?= $stok ?>
                                        </span>

                                    <?php endif; ?>

                                    <div class="flex items-center justify-between border border-gray-200 rounded-lg mt-1 px-1 py-1">

                                        <button type="button"
                                                onclick="kurangItem(<?= (int)$row['id_isian'] ?>)"
                                                class="w-9 h-9 flex items-center justify-center text-[#7B1E1E] font-bold text-lg hover:bg-gray-100 active:bg-gray-100 rounded"
                                                aria-label="Kurangi">
                                            −
                                        </button>

                                        <span id="qty-<?= (int)$row['id_isian'] ?>"
                                              class="text-sm font-bold text-[#1A1A1A]">
                                            0
                                        </span>

                                        <button type="button"
                                                onclick="tambahItem(<?= (int)$row['id_isian'] ?>)"
                                                class="w-9 h-9 flex items-center justify-center text-[#7B1E1E] font-bold text-lg hover:bg-gray-100 active:bg-gray-100 rounded <?= $stok_habis ? 'opacity-40 cursor-not-allowed' : '' ?>"
                                                <?= $stok_habis ? 'disabled' : '' ?>
                                                aria-label="Tambah">
                                            +
                                        </button>

                                    </div>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </div>
                        <!-- ======================================
                 KERANJANG DESKTOP
            ====================================== -->

            <div id="keranjangDesktop" class="hidden lg:block w-80 shrink-0">

                <div class="bg-white rounded-xl shadow-sm border border-[#EAD9CF] sticky top-6 flex flex-col max-h-[calc(100vh-3rem)]">

                    <div class="p-5 overflow-y-auto cart-scroll flex-1">

                        <div class="flex justify-between items-center mb-4 pb-3 border-b border-gray-100">

                            <h2 class="font-bold text-[#1A1A1A]">
                                Pesanan Saya
                            </h2>

                            <button type="button"
                                    onclick="resetCart()"
                                    class="text-xs text-[#7B1E1E] hover:underline">
                                Reset
                            </button>

                        </div>

                        <div class="mb-4">

                            <p class="text-xs font-bold text-[#4A4A4A]">
                                Nama Pelanggan
                            </p>

                            <div class="flex items-center justify-between gap-2 mt-1">

                                <p class="text-sm text-[#7B1E1E] font-bold truncate">
                                    <?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?>
                                </p>

                                <a href="dashboard_pelanggan.php?ganti_nama=1"
                                   class="shrink-0 text-xs text-[#7B1E1E] hover:underline">
                                    <i class="fa-solid fa-user-pen"></i>
                                    Ganti nama
                                </a>

                            </div>

                        </div>

                        <!-- LEVEL PEDAS -->

                        <div class="mb-4">

                            <label class="text-xs font-bold text-[#4A4A4A] block mb-2">
                                Level Pedas
                            </label>

                            <div class="flex gap-2">

                                <?php for ($i = 0; $i <= 5; $i++): ?>

                                    <button type="button"
                                            onclick="setLevel(<?= $i ?>)"
                                            id="level-<?= $i ?>"
                                            class="level-btn flex-1 h-9 rounded-lg border border-gray-200 text-sm font-bold text-[#7B1E1E] transition">
                                        <?= $i ?>
                                    </button>

                                <?php endfor; ?>

                            </div>

                            <p class="text-[10px] text-gray-400 mt-1 italic">
                                Level 0 = Tidak Pedas
                            </p>

                        </div>

                        <!-- JENIS KUAH -->

                        <div class="mb-4">

                            <label class="text-xs font-bold text-[#4A4A4A] block mb-2">
                                Jenis Kuah
                            </label>

                            <div class="flex gap-2">

                                <button type="button"
                                        onclick="setKuah('Nyemek')"
                                        id="kuah-Nyemek"
                                        class="kuah-btn flex-1 border border-gray-200 rounded-lg py-2 text-xs font-semibold text-[#7B1E1E]">
                                    Nyemek
                                </button>

                                <button type="button"
                                        onclick="setKuah('Kuah')"
                                        id="kuah-Kuah"
                                        class="kuah-btn flex-1 border border-gray-200 rounded-lg py-2 text-xs font-semibold text-[#7B1E1E]">
                                    Kuah
                                </button>

                            </div>

                        </div>

                        <!-- DETAIL PESANAN -->

                        <div class="mb-4 pt-4 border-t border-gray-100">

                            <h3 class="text-xs font-bold text-[#4A4A4A] mb-3">
                                Detail Pesanan
                            </h3>

                            <div id="cartItems" class="space-y-3">

                                <p class="text-xs text-gray-400 italic text-center py-4">
                                    Belum ada isian dipilih
                                </p>

                            </div>

                        </div>

                        <div class="bg-[#FDF6F0] border border-[#EAD9CF] rounded-lg p-3 flex items-center gap-2">

                            <i class="fa-solid fa-circle-info text-[#E89B3C]"></i>

                            <p class="text-xs text-[#4A4A4A]">
                                Semua pesanan diproses dalam kemasan untuk pembelian online.
                            </p>

                        </div>

                    </div>

                    <!-- TOTAL DAN TOMBOL LANJUT -->

                    <div class="p-5 border-t border-gray-100 bg-white rounded-b-xl shrink-0">

                        <div class="flex justify-between items-center mb-3">

                            <span class="font-bold text-[#1A1A1A]">
                                Total
                            </span>

                            <span id="totalPrice" class="font-bold text-lg text-[#7B1E1E]">
                                Rp 0
                            </span>

                        </div>

                        <div id="minimumInfoDesktop"
                             class="text-xs rounded-lg p-3 mb-3 bg-orange-50 border border-orange-200 text-orange-800">
                            Minimal pembelian Rp10.000. Tambahkan topping untuk melanjutkan.
                        </div>

                        <button id="btnLanjutDesktop"
                                type="button"
                                onclick="lanjutKeranjang()"
                                disabled
                                class="w-full bg-gray-400 text-white text-sm font-bold py-3 rounded-lg transition shadow-md flex justify-center items-center gap-2 disabled:cursor-not-allowed">

                            <i class="fa-solid fa-arrow-right"></i>
                            Lanjutkan

                        </button>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- ======================================
     TOMBOL KERANJANG MOBILE
====================================== -->

<button id="btnKeranjangMobile"
        type="button"
        onclick="bukaSheetMobile()"
        class="bar-keranjang lg:hidden fixed left-4 right-4 z-40 bg-[#7B1E1E] text-white rounded-2xl shadow-2xl px-4 py-3 flex items-center justify-between active:scale-[.98] transition">

    <span class="flex items-center gap-2 font-semibold text-sm">

        <span class="relative">

            <i class="fa-solid fa-cart-shopping"></i>

            <span id="badgeMobile"
                  class="hidden absolute -top-2 -right-2 bg-[#E89B3C] text-white text-[10px] font-bold w-4 h-4 rounded-full items-center justify-center">
                0
            </span>

        </span>

        Keranjang

    </span>

    <span class="flex items-center gap-3">

        <span id="totalMobile" class="font-bold">
            Rp 0
        </span>

        <i class="fa-solid fa-chevron-up text-xs opacity-80"></i>

    </span>

</button>

<!-- ======================================
     OVERLAY KERANJANG MOBILE
====================================== -->

<div id="overlaySheetMobile"
     onclick="tutupSheetMobile()"
     class="hidden lg:hidden fixed inset-0 bg-black/50 z-50">
</div>

<!-- ======================================
     PANEL KERANJANG MOBILE
====================================== -->

<div id="sheetMobile"
     class="sheet-mobile lg:hidden fixed bottom-0 left-0 right-0 bg-white rounded-t-3xl shadow-2xl max-h-[92vh] z-[55] flex flex-col">

    <div class="flex justify-center pt-3 pb-1 shrink-0">

        <div class="w-12 h-1.5 bg-gray-300 rounded-full"></div>

    </div>

    <div class="flex items-center justify-between px-5 pt-2 pb-3 border-b border-gray-100 shrink-0">

        <h2 class="font-bold text-[#1A1A1A]">
            Pesanan Saya
        </h2>

        <div class="flex items-center gap-3">

            <button type="button"
                    onclick="resetCart()"
                    class="text-xs text-[#7B1E1E] hover:underline">
                Reset
            </button>

            <button type="button"
                    onclick="tutupSheetMobile()"
                    class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-500"
                    aria-label="Tutup keranjang">
                <i class="fa-solid fa-xmark text-sm"></i>
            </button>

        </div>

    </div>

    <div class="overflow-y-auto flex-1 px-5 py-4 cart-scroll">

        <!-- NAMA PELANGGAN -->

        <div class="mb-4">

            <label class="text-xs font-bold text-[#4A4A4A] block mb-1">
                Nama Pelanggan
            </label>

            <div class="flex items-center justify-between gap-2">

                <p class="text-sm text-[#7B1E1E] font-bold truncate">
                    <?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?>
                </p>

                <a href="dashboard_pelanggan.php?ganti_nama=1"
                   class="shrink-0 text-xs font-semibold text-[#7B1E1E] underline">
                    <i class="fa-solid fa-user-pen"></i>
                    Ganti nama
                </a>

            </div>

        </div>

        <!-- LEVEL PEDAS -->

        <div class="mb-4">

            <label class="text-xs font-bold text-[#4A4A4A] block mb-2">
                Level Pedas
            </label>

            <div class="flex gap-2">

                <?php for ($i = 0; $i <= 5; $i++): ?>

                    <button type="button"
                            onclick="setLevel(<?= $i ?>)"
                            id="level-<?= $i ?>-m"
                            class="level-btn-m flex-1 h-10 rounded-lg border border-gray-200 text-sm font-bold text-[#7B1E1E] transition">
                        <?= $i ?>
                    </button>

                <?php endfor; ?>

            </div>

            <p class="text-[10px] text-gray-400 mt-1 italic">
                Level 0 = Tidak Pedas
            </p>

        </div>

        <!-- JENIS KUAH -->

        <div class="mb-4">

            <label class="text-xs font-bold text-[#4A4A4A] block mb-2">
                Jenis Kuah
            </label>

            <div class="flex gap-2">

                <button type="button"
                        onclick="setKuah('Nyemek')"
                        id="kuah-Nyemek-m"
                        class="kuah-btn-m flex-1 border border-gray-200 rounded-lg py-2.5 text-xs font-semibold text-[#7B1E1E]">
                    Nyemek
                </button>

                <button type="button"
                        onclick="setKuah('Kuah')"
                        id="kuah-Kuah-m"
                        class="kuah-btn-m flex-1 border border-gray-200 rounded-lg py-2.5 text-xs font-semibold text-[#7B1E1E]">
                    Kuah
                </button>

            </div>

        </div>

        <!-- DETAIL PESANAN -->

        <div class="pt-4 border-t border-gray-100">

            <h3 class="text-xs font-bold text-[#4A4A4A] mb-3">
                Detail Pesanan
            </h3>

            <div id="cartItemsMobile" class="space-y-3">

                <p class="text-xs text-gray-400 italic text-center py-4">
                    Belum ada isian dipilih
                </p>

            </div>

        </div>

    </div>

    <!-- TOTAL DAN TOMBOL LANJUT MOBILE -->

    <div class="px-5 pt-4 border-t border-gray-100 bg-white rounded-b-xl shrink-0 safe-bottom">

        <div class="flex justify-between items-center mb-3">

            <span class="font-bold text-[#1A1A1A]">
                Total
            </span>

            <span id="totalPriceMobile" class="font-bold text-lg text-[#7B1E1E]">
                Rp 0
            </span>

        </div>

        <div id="minimumInfoMobile"
             class="text-xs rounded-lg p-3 mb-3 bg-orange-50 border border-orange-200 text-orange-800">
            Minimal pembelian Rp10.000. Tambahkan topping untuk melanjutkan.
        </div>

        <button id="btnLanjutMobile"
                type="button"
                onclick="lanjutKeranjang()"
                disabled
                class="w-full bg-gray-400 text-white text-sm font-bold py-3 rounded-lg transition shadow-md flex justify-center items-center gap-2 disabled:cursor-not-allowed">

            <i class="fa-solid fa-arrow-right"></i>
            Lanjutkan

        </button>

    </div>

</div>

<!-- ======================================
     FORM KIRIM DATA KE KERANJANG
====================================== -->

<form id="formKeranjang"
      method="POST"
      action="keranjang.php"
      class="hidden">

    <input type="hidden" name="cart_data" id="cartData">

    <input type="hidden" name="level_pedas" id="inputLevelPedas">

    <input type="hidden" name="jenis_kuah" id="inputJenisKuah">

    <input type="hidden" name="jenis_penyajian" value="Dibungkus">

</form>

<!-- FORM RESET SESSION -->

<form id="formReset"
      method="POST"
      action="menu.php"
      class="hidden">

    <input type="hidden" name="reset_keranjang" value="1">

</form>
<!-- ======================================
     JAVASCRIPT
====================================== -->

<script>

// ==========================================
// 1. DATA TOPPING DARI DATABASE
// ==========================================

const daftarIsian = <?= json_encode(
    $data_js,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;


// ==========================================
// 2. AMBIL KERANJANG DARI SESSION
// ==========================================

const keranjangTersimpan = <?= json_encode(
    $_SESSION['keranjang'] ?? [],
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;


// ==========================================
// 3. PULIHKAN TOPPING YANG SUDAH DIPILIH
// ==========================================

let cart = daftarIsian

    .filter(item => Number(keranjangTersimpan[item.id] || 0) > 0)

    .map(item => ({

        id: item.id,

        nama: item.nama,

        harga: Number(item.harga),

        qty: Math.min(
            Number(keranjangTersimpan[item.id]),
            Number(item.stok)
        ),

        stok: Number(item.stok)

    }))

    .filter(item => item.qty > 0);


let total = 0;

const MINIMAL_PEMBELIAN = 10000;


// ==========================================
// 4. PULIHKAN PILIHAN SEBELUMNYA
// ==========================================

let levelPedas = <?= (int)($_SESSION['level_pedas'] ?? 1) ?>;

let jenisKuah = <?= json_encode(
    $_SESSION['jenis_kuah'] ?? 'Nyemek',
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;


// Penyajian selalu dibungkus
let jenisPenyajian = 'Dibungkus';


// ==========================================
// 5. FORMAT HARGA RUPIAH
// ==========================================

function rupiah(angka) {
    return 'Rp ' + Number(angka).toLocaleString('id-ID');
}


// ==========================================
// 6. TAMBAH TOPPING
// ==========================================

function tambahItem(id) {

    const item = daftarIsian.find(i => i.id === Number(id));

    if (!item) return;

    if (
        Number(item.stok) <= 0 ||
        String(item.status).toLowerCase().trim() !== 'tersedia'
    ) {
        alert('Topping ini sedang tidak tersedia.');
        return;
    }

    const index = cart.findIndex(i => i.id === Number(id));

    if (index !== -1) {

        if (cart[index].qty >= Number(item.stok)) {
            alert('Jumlah topping melebihi stok yang tersedia.');
            return;
        }

        cart[index].qty++;

    } else {

        cart.push({
            id: Number(item.id),
            nama: item.nama,
            harga: Number(item.harga),
            qty: 1,
            stok: Number(item.stok)
        });

    }

    renderCart();
}


// ==========================================
// 7. KURANGI TOPPING
// ==========================================

function kurangItem(id) {

    const index = cart.findIndex(i => i.id === Number(id));

    if (index === -1) return;

    cart[index].qty--;

    if (cart[index].qty <= 0) {
        cart.splice(index, 1);
    }

    renderCart();
}


// ==========================================
// 8. TAMBAH DARI KERANJANG
// ==========================================

function tambahDariKeranjang(id) {

    const item = cart.find(i => i.id === Number(id));

    if (!item) return;

    if (item.qty >= item.stok) {
        alert('Jumlah melebihi stok yang tersedia.');
        return;
    }

    item.qty++;

    renderCart();
}


// ==========================================
// 9. AMANKAN TEKS HTML
// ==========================================

function escapeHTML(teks) {

    return String(teks).replace(/[&<>"']/g, function(karakter) {

        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[karakter];

    });

}


// ==========================================
// 10. TAMPILKAN KERANJANG DAN HITUNG TOTAL
// ==========================================

function renderCart() {

    // Perbarui jumlah di kartu menu

    document.querySelectorAll('[id^="qty-"]').forEach(el => {
        el.innerText = '0';
    });

    cart.forEach(item => {

        const el = document.getElementById('qty-' + item.id);

        if (el) {
            el.innerText = item.qty;
        }

    });

    // Hitung total harga

    total = 0;

    cart.forEach(item => {
        total += item.harga * item.qty;
    });

    const desktop = document.getElementById('cartItems');
    const mobile = document.getElementById('cartItemsMobile');

    const kosong = `
        <p class="text-xs text-gray-400 italic text-center py-4">
            Belum ada isian dipilih
        </p>
    `;

    // Tampilkan daftar topping

    function isiKeranjang(container) {

        if (!container) return;

        if (cart.length === 0) {
            container.innerHTML = kosong;
            return;
        }

        container.innerHTML = cart.map(item => `

            <div class="flex justify-between items-center gap-2">

                <div class="min-w-0">

                    <p class="font-bold text-xs text-[#1A1A1A] truncate">
                        ${escapeHTML(item.nama)}
                    </p>

                    <p class="text-[10px] text-gray-500">
                        ${rupiah(item.harga)}
                    </p>

                </div>

                <div class="flex items-center gap-1 shrink-0">

                    <button type="button"
                            onclick="kurangDariKeranjang(${item.id})"
                            class="w-8 h-8 bg-gray-100 rounded text-[#7B1E1E] font-bold">
                        −
                    </button>

                    <span class="text-xs font-bold w-6 text-center">
                        ${item.qty}
                    </span>

                    <button type="button"
                            onclick="tambahDariKeranjang(${item.id})"
                            class="w-8 h-8 bg-gray-100 rounded text-[#7B1E1E] font-bold">
                        +
                    </button>

                </div>

            </div>

        `).join('');

    }

    isiKeranjang(desktop);
    isiKeranjang(mobile);

    // Perbarui total harga

    document.getElementById('totalPrice').innerText = rupiah(total);

    document.getElementById('totalPriceMobile').innerText = rupiah(total);

    document.getElementById('totalMobile').innerText = rupiah(total);

    // ======================================
    // PERIKSA MINIMAL PEMBELIAN
    // ======================================

    const memenuhiMinimal = total >= MINIMAL_PEMBELIAN;

    const kekurangan = Math.max(
        0,
        MINIMAL_PEMBELIAN - total
    );

    let infoMinimal;

    if (memenuhiMinimal) {

        infoMinimal = 'Minimal pembelian terpenuhi. Kamu sudah bisa melanjutkan.';

    } else {

        infoMinimal = 'Minimal pembelian Rp10.000. Kurang ' +
            rupiah(kekurangan) +
            ' lagi.';

    }

    // Perbarui informasi minimal pembelian

    const infoDesktop = document.getElementById('minimumInfoDesktop');

    const infoMobile = document.getElementById('minimumInfoMobile');

    infoDesktop.innerText = infoMinimal;

    infoMobile.innerText = infoMinimal;

    // Ubah warna informasi

    const kelasInfo = memenuhiMinimal

        ? 'text-xs rounded-lg p-3 mb-3 bg-green-50 border border-green-200 text-green-700'

        : 'text-xs rounded-lg p-3 mb-3 bg-orange-50 border border-orange-200 text-orange-800';

    infoDesktop.className = kelasInfo;

    infoMobile.className = kelasInfo;

    // ======================================
    // AKTIFKAN / NONAKTIFKAN TOMBOL LANJUT
    // ======================================

    const tombolDesktop = document.getElementById('btnLanjutDesktop');

    const tombolMobile = document.getElementById('btnLanjutMobile');

    [tombolDesktop, tombolMobile].forEach(tombol => {

        tombol.disabled = !memenuhiMinimal;

        tombol.classList.toggle('bg-gray-400', !memenuhiMinimal);

        tombol.classList.toggle('bg-[#7B1E1E]', memenuhiMinimal);

        tombol.classList.toggle('hover:bg-[#5E1616]', memenuhiMinimal);

    });

    // ======================================
    // HITUNG JUMLAH TOPPING
    // ======================================

    const jumlahItem = cart.reduce((jumlah, item) => {
        return jumlah + item.qty;
    }, 0);

    // Perbarui badge keranjang

    const badge = document.getElementById('badgeMobile');

    const sidebarBadge = document.getElementById('badgeSidebar');

    if (jumlahItem > 0) {

        badge.innerText = jumlahItem;

        badge.classList.remove('hidden');

        badge.classList.add('flex');

        sidebarBadge.innerText = jumlahItem;

        sidebarBadge.classList.remove('hidden');

    } else {

        badge.classList.add('hidden');

        badge.classList.remove('flex');

        sidebarBadge.classList.add('hidden');

    }

}


// ==========================================
// 11. PILIH LEVEL PEDAS
// ==========================================

function setLevel(level) {

    levelPedas = Number(level);

    document.querySelectorAll('.level-btn, .level-btn-m').forEach(btn => {

        btn.classList.remove(
            'bg-[#7B1E1E]',
            'text-white',
            'border-[#7B1E1E]'
        );

    });

    const desktop = document.getElementById('level-' + level);

    const mobile = document.getElementById('level-' + level + '-m');

    [desktop, mobile].forEach(btn => {

        if (btn) {

            btn.classList.add(
                'bg-[#7B1E1E]',
                'text-white',
                'border-[#7B1E1E]'
            );

        }

    });

}


// ==========================================
// 12. PILIH JENIS KUAH
// ==========================================

function setKuah(value) {

    jenisKuah = value;

    document.querySelectorAll('.kuah-btn, .kuah-btn-m').forEach(btn => {

        btn.classList.remove(
            'active',
            'bg-[#7B1E1E]',
            'text-white',
            'border-[#7B1E1E]'
        );

    });

    [

        document.getElementById('kuah-' + value),

        document.getElementById('kuah-' + value + '-m')

    ].forEach(btn => {

        if (btn) {

            btn.classList.add(
                'active',
                'bg-[#7B1E1E]',
                'text-white',
                'border-[#7B1E1E]'
            );

        }

    });

}


// ==========================================
// 13. KURANGI DARI KERANJANG
// ==========================================

function kurangDariKeranjang(id) {
    kurangItem(id);
}


// ==========================================
// 14. RESET KERANJANG
// ==========================================

function resetCart() {

    if (!confirm('Hapus semua pilihan topping?')) {
        return;
    }

    // Hapus juga data keranjang di session PHP

    document.getElementById('formReset').submit();

}


// ==========================================
// 15. LANJUT KE KERANJANG
// ==========================================

function lanjutKeranjang() {

    if (cart.length === 0) {

        alert('Pilih minimal satu topping terlebih dahulu.');

        return;

    }

    if (total < MINIMAL_PEMBELIAN) {

        alert(
            'Minimal pembelian Rp10.000. Kamu masih kurang ' +
            rupiah(MINIMAL_PEMBELIAN - total) +
            '.'
        );

        return;

    }

    // Penyajian selalu dibungkus

    jenisPenyajian = 'Dibungkus';

    // Kirim data keranjang ke keranjang.php

    document.getElementById('cartData').value = JSON.stringify(cart);

    document.getElementById('inputLevelPedas').value = levelPedas;

    document.getElementById('inputJenisKuah').value = jenisKuah;

    document.getElementById('formKeranjang').submit();

}


// ==========================================
// 16. SIDEBAR MOBILE
// ==========================================

function bukaSidebarMobile() {

    document.getElementById('sidebarAsli').classList.remove('-translate-x-full');

    document.getElementById('overlaySidebarMobile').classList.remove('hidden');

    // Kunci scroll halaman di belakang sidebar
    document.body.classList.add('kunci-scroll');

}


function tutupSidebarMobile() {

    document.getElementById('sidebarAsli').classList.add('-translate-x-full');

    document.getElementById('overlaySidebarMobile').classList.add('hidden');

    document.body.classList.remove('kunci-scroll');

}


// ==========================================
// 17. KERANJANG MOBILE
// ==========================================

function bukaSheetMobile() {

    document.getElementById('overlaySheetMobile').classList.remove('hidden');

    document.getElementById('sheetMobile').classList.add('open');

    document.body.classList.add('kunci-scroll');

}


function tutupSheetMobile() {

    document.getElementById('sheetMobile').classList.remove('open');

    document.getElementById('overlaySheetMobile').classList.add('hidden');

    document.body.classList.remove('kunci-scroll');

}


// Tombol "Keranjang" di sidebar:
// Membuka halaman keranjang (keranjang.php) yang menampilkan semua topping
// yang sudah dipilih, bisa ditambah/dikurangi/dihapus, lalu dibeli (checkout).
// Tidak ada syarat minimal di sini; syarat minimal pembelian dicek di halaman keranjang.

function bukaKeranjang() {

    // Keranjang masih kosong: langsung buka halaman keranjang (tampil "masih kosong")
    if (cart.length === 0) {

        window.location.href = 'keranjang.php';

        return;

    }

    // Simpan pilihan saat ini ke keranjang, lalu pindah ke keranjang.php
    document.getElementById('cartData').value = JSON.stringify(cart);

    document.getElementById('inputLevelPedas').value = levelPedas;

    document.getElementById('inputJenisKuah').value = jenisKuah;

    document.getElementById('formKeranjang').submit();

}


// ==========================================
// 18. PERILAKU TAMBAHAN
// ==========================================

// Tutup sidebar / keranjang dengan tombol Escape

document.addEventListener('keydown', function (e) {

    if (e.key === 'Escape') {
        tutupSidebarMobile();
        tutupSheetMobile();
    }

});

// Jika layar diperbesar, pastikan kunci scroll dilepas

window.addEventListener('resize', function () {

    if (window.innerWidth >= 768) {
        document.getElementById('overlaySidebarMobile').classList.add('hidden');
    }

    if (window.innerWidth >= 1024) {
        tutupSheetMobile();
    }

    if (window.innerWidth >= 768) {
        document.body.classList.remove('kunci-scroll');
    }

});


// ==========================================
// 19. PULIHKAN PILIHAN SAAT HALAMAN DIBUKA
// ==========================================

setLevel(levelPedas);

setKuah(jenisKuah);

renderCart();

</script>

</body>
</html>