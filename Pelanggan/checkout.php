<?php
session_start();
require_once "config/database.php";
require_once "token.php";
require_once "config/akses.php";

// Token unik per browser: pesanan terhubung ke token, bukan ke nama
$token_pelanggan = tokenPelanggan();

/*
|--------------------------------------------------------------------------
| 1. PEMERIKSAAN SESSION PELANGGAN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['nama_pelanggan']) || empty($_SESSION['google_id'])) {
    header("Location: dashboard_pelanggan.php");
    exit;
}

$nama_pelanggan = $_SESSION['nama_pelanggan'];
$google_id = $_SESSION['google_id'];

$keranjang = $_SESSION['keranjang'] ?? [];

$level_pedas = (int) ($_SESSION['level_pedas'] ?? 1);
$jenis_kuah = $_SESSION['jenis_kuah'] ?? 'Nyemek';
$jenis_penyajian = 'Dibungkus';

$error = '';

// Cabang tujuan pesanan: pesanan online masuk ke kasir cabang yang dipilih
$daftar_cabang = daftar_cabang($conn);
$id_cabang = (int)($_POST['id_cabang'] ?? ($_SESSION['id_cabang_pilihan'] ?? 0));
if (!isset($daftar_cabang[$id_cabang])) {
    $id_cabang = (count($daftar_cabang) === 1) ? (int)array_key_first($daftar_cabang) : 0;
}

$daftar_pesanan = [];
$total_harga = 0;


/*
|--------------------------------------------------------------------------
| FUNGSI BANTU: FORMAT RUPIAH & GAMBAR TOPPING
|--------------------------------------------------------------------------
*/

function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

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


/*
|--------------------------------------------------------------------------
| 2. TOKEN UNTUK MENCEGAH CHECKOUT GANDA
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['checkout_token'])) {
    $_SESSION['checkout_token'] = bin2hex(random_bytes(32));
}


/*
|--------------------------------------------------------------------------
| 3. MEMBACA KERANJANG DAN MENGAMBIL DATA TOPPING
|--------------------------------------------------------------------------
*/

if (!empty($keranjang)) {

    foreach ($keranjang as $key => $item) {

        // Mendukung beberapa bentuk data keranjang.
        if (is_array($item)) {

            $id_isian = (int) (
                $item['id_isian']
                ?? $item['id']
                ?? $key
            );

            $jumlah = (int) (
                $item['jumlah']
                ?? $item['qty']
                ?? 1
            );

        } else {

            $id_isian = (int) $key;
            $jumlah = (int) $item;

        }

        if ($id_isian <= 0 || $jumlah <= 0) {
            continue;
        }

        // Ambil data topping dari database.
        $stmt = $conn->prepare("
            SELECT *
            FROM isian
            WHERE id_isian = ?
            LIMIT 1
        ");

        if (!$stmt) {
            $error = "Gagal mengambil data menu.";
            break;
        }

        $stmt->bind_param("i", $id_isian);
        $stmt->execute();

        $result = $stmt->get_result();
        $isian = $result->fetch_assoc();

        $stmt->close();

        if (!$isian) {
            continue;
        }

        $nama_isian = $isian['nama_isian'] ?? 'Topping';
        $harga = (float) ($isian['harga'] ?? 0);
        $stok = (int) ($isian['stok'] ?? 0);

        if ($harga < 0) {
            continue;
        }

        $subtotal = $harga * $jumlah;

        $daftar_pesanan[] = [
            'id_isian' => $id_isian,
            'nama_isian' => $nama_isian,
            'gambar' => getGambarTopping($nama_isian, $isian['gambar'] ?? null),
            'harga' => $harga,
            'jumlah' => $jumlah,
            'stok' => $stok,
            'subtotal' => $subtotal
        ];

        $total_harga += $subtotal;
    }
}


/*
|--------------------------------------------------------------------------
| 4. VALIDASI KERANJANG
|--------------------------------------------------------------------------
*/

if (empty($daftar_pesanan) && empty($error)) {

    $error = "Keranjang kamu masih kosong. Silakan pilih menu terlebih dahulu.";

}


/*
|--------------------------------------------------------------------------
| 5. PROSES KONFIRMASI CHECKOUT
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['konfirmasi_pesanan'])
) {

    // Periksa token checkout.
    $token_form = $_POST['checkout_token'] ?? '';

    if (
        empty($token_form)
        || empty($_SESSION['checkout_token'])
        || !hash_equals($_SESSION['checkout_token'], $token_form)
    ) {

        $error = "Checkout sudah diproses atau halaman sudah kedaluwarsa. Silakan muat ulang halaman.";

    } elseif (empty($daftar_pesanan)) {

        $error = "Keranjang masih kosong.";

    } elseif ($total_harga < 10000) {

        $error = "Minimal pembelian adalah Rp10.000.";

    } elseif ($id_cabang <= 0) {

        $error = "Pilih cabang tempat kamu mengambil pesanan.";

    } else {

        $_SESSION['id_cabang_pilihan'] = $id_cabang;


        try {

            $conn->begin_transaction();

            /*
             * Periksa kembali data topping dan stok.
             * Stok hanya diperiksa, belum dikurangi.
             */

            $total_harga = 0;

            foreach ($daftar_pesanan as &$item) {

                $id_isian = (int) $item['id_isian'];

                $stmt = $conn->prepare("
                    SELECT *
                    FROM isian
                    WHERE id_isian = ?
                    FOR UPDATE
                ");

                if (!$stmt) {
                    throw new Exception(
                        "Gagal memeriksa stok menu."
                    );
                }

                $stmt->bind_param("i", $id_isian);
                $stmt->execute();

                $result = $stmt->get_result();
                $data_isian = $result->fetch_assoc();

                $stmt->close();

                if (!$data_isian) {

                    throw new Exception(
                        "Salah satu topping sudah tidak tersedia."
                    );

                }

                $stok_sekarang = (int) (
                    $data_isian['stok'] ?? 0
                );

                $harga_sekarang = (float) (
                    $data_isian['harga'] ?? 0
                );

                if ($stok_sekarang < $item['jumlah']) {

                    throw new Exception(
                        "Stok " . $item['nama_isian'] .
                        " tidak mencukupi. Silakan kembali ke menu."
                    );

                }

                // Gunakan harga terbaru dari database.
                $item['nama_isian'] =
                    $data_isian['nama_isian'] ?? $item['nama_isian'];

                $item['harga'] = $harga_sekarang;

                $item['subtotal'] =
                    $harga_sekarang * $item['jumlah'];

                $total_harga += $item['subtotal'];

            }

            unset($item);


            // Periksa kembali minimal pembelian.
            if ($total_harga < 10000) {

                throw new Exception(
                    "Minimal pembelian adalah Rp10.000."
                );

            }


            /*
             * 6. SIMPAN PESANAN
             *
             * Nomor antrean sengaja NULL.
             * Nomor antrean baru diberikan setelah penjual
             * menyetujui pembayaran.
             */

            $sumber_pesanan = "Online";
            $status_pesanan = "Menunggu Pembayaran";

            $stmt = $conn->prepare("
                INSERT INTO pesanan
                (
                    id_penjual,
                    sumber_pesanan,
                    nomor_antrean,
                    nama_pembeli,
                    level_pedas,
                    jenis_kuah,
                    jenis_penyajian,
                    total_harga,
                    status_pesanan,
                    token_pelanggan,
                    google_id
                )
                VALUES
                (
                    ?,
                    ?,
                    NULL,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?
                )
            ");

            if (!$stmt) {
                throw new Exception(
                    "Gagal menyiapkan data pesanan."
                );
            }

            $stmt->bind_param(
                "ississdsss",
                $id_cabang,
                $sumber_pesanan,
                $nama_pelanggan,
                $level_pedas,
                $jenis_kuah,
                $jenis_penyajian,
                $total_harga,
                $status_pesanan,
                $token_pelanggan,
                $google_id
            );

            if (!$stmt->execute()) {

                throw new Exception(
                    "Pesanan gagal disimpan: " . $stmt->error
                );

            }

            $id_pesanan = $conn->insert_id;

            $stmt->close();


            /*
             * 7. SIMPAN DETAIL PESANAN
             */

            $stmt_detail = $conn->prepare("
                INSERT INTO detail_pesanan
                (
                    id_pesanan,
                    id_isian,
                    jumlah,
                    harga_satuan,
                    subtotal
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            if (!$stmt_detail) {

                throw new Exception(
                    "Gagal menyiapkan detail pesanan."
                );

            }

            foreach ($daftar_pesanan as $item) {

                $id_isian = (int) $item['id_isian'];

                $jumlah = (int) $item['jumlah'];

                $harga_satuan = (float) $item['harga'];

                $subtotal = (float) $item['subtotal'];

                $stmt_detail->bind_param(
                    "iiidd",
                    $id_pesanan,
                    $id_isian,
                    $jumlah,
                    $harga_satuan,
                    $subtotal
                );

                if (!$stmt_detail->execute()) {

                    throw new Exception(
                        "Detail pesanan gagal disimpan: " .
                        $stmt_detail->error
                    );

                }

            }

            $stmt_detail->close();


            /*
             * 8. SIMPAN DATA PEMBAYARAN QRIS
             *
             * Bukti pembayaran belum diunggah.
             * Pelanggan akan mengunggahnya di pembayaran.php.
             */

            $metode_pembayaran = "QRIS";

            $uang_diterima = 0;

            $kembalian = 0;

            $status_pembayaran = "Belum Dibayar";

            $stmt_bayar = $conn->prepare("
                INSERT INTO pembayaran
                (
                    id_pesanan,
                    metode_pembayaran,
                    uang_diterima,
                    kembalian,
                    status_pembayaran
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            if (!$stmt_bayar) {

                throw new Exception(
                    "Gagal menyiapkan data pembayaran."
                );

            }

            $stmt_bayar->bind_param(
                "isdds",
                $id_pesanan,
                $metode_pembayaran,
                $uang_diterima,
                $kembalian,
                $status_pembayaran
            );

            if (!$stmt_bayar->execute()) {

                throw new Exception(
                    "Data pembayaran gagal disimpan: " .
                    $stmt_bayar->error
                );

            }

            $stmt_bayar->close();


            /*
             * 9. SELESAIKAN TRANSAKSI DATABASE
             */

            $conn->commit();


            /*
             * 10. SIMPAN SESSION DAN ARAHKAN KE PEMBAYARAN
             */

            $_SESSION['pesanan_terakhir'] = $id_pesanan;

            $_SESSION['keranjang'] = [];

            unset($_SESSION['checkout_token']);

            header(
                "Location: pembayaran.php?id=" . $id_pesanan
            );

            exit;


        } catch (Exception $e) {

            $conn->rollback();

            $error = $e->getMessage();

        }

    }

}

/*
|--------------------------------------------------------------------------
| 11. STATUS TOMBOL CHECKOUT
|--------------------------------------------------------------------------
*/

$tombol_nonaktif = (
    empty($daftar_pesanan)
    || $total_harga < 10000
    || !empty($error)
);

$jumlah_topping = 0;

foreach ($daftar_pesanan as $p) {
    $jumlah_topping += (int) $p['jumlah'];
}

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

    <title>Checkout - Seblak 3 Saudara</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:wght@300;400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        * { font-family: 'Inria Serif', serif; }
        body { background: #F5F0E8; overflow-x: clip; }

        .card { background: #fff; border: 1px solid #EAD9CF; border-radius: 1rem; }

        .btn-checkout {
            background: linear-gradient(135deg, #7B1E1E 0%, #A42A2A 100%);
            transition: .2s ease;
            box-shadow: 0 8px 20px rgba(123, 30, 30, .28);
        }
        .btn-checkout:hover:not(:disabled) {
            transform: translateY(-1px);
            box-shadow: 0 12px 26px rgba(123, 30, 30, .36);
        }
        .btn-checkout:disabled {
            background: #CDBDB7;
            cursor: not-allowed;
            box-shadow: none;
        }

        .bar-bawah { padding-bottom: max(.75rem, env(safe-area-inset-bottom)); }

        @keyframes naik { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .muncul { animation: naik .4s ease both; }

        @keyframes pop { 0% { transform: scale(.5); opacity: 0; } 70% { transform: scale(1.15); } 100% { transform: scale(1); opacity: 1; } }
        .centang { animation: pop .45s ease .2s both; }

        @media (max-width: 1023px) { .isi-halaman { padding-bottom: 110px; } }
    </style>
    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>

<body class="min-h-screen text-[#1A1A1A]">

    <!-- HEADER -->
    <header class="sticky top-0 z-40 bg-[#7B1E1E] text-white px-4 py-3 shadow-md">
        <div class="max-w-5xl mx-auto flex items-center justify-between gap-3">

            <a href="keranjang.php"
               class="w-10 h-10 rounded-lg bg-white/10 hover:bg-white/20 transition flex items-center justify-center shrink-0"
               aria-label="Kembali ke keranjang">
                <i class="fa-solid fa-arrow-left"></i>
            </a>

            <div class="text-center">
                <p class="text-xs opacity-80 leading-none">Pelanggan</p>
                <p class="font-bold text-sm leading-tight">Seblak 3 Saudara</p>
            </div>

            <div class="w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-receipt"></i>
            </div>

        </div>
    </header>

    <div class="isi-halaman">
        <main class="max-w-3xl mx-auto px-4 sm:px-6 py-6 sm:py-8">

            <!-- PROGRESS LANGKAH -->
            <nav class="flex items-center justify-center gap-2 sm:gap-4 mb-6 text-xs sm:text-sm" aria-label="Langkah pemesanan">
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-full bg-[#4A7C59] text-white flex items-center justify-center text-xs">
                        <i class="fa-solid fa-check text-[11px]"></i>
                    </span>
                    <span class="font-semibold text-[#4A7C59]">Keranjang</span>
                </div>
                <span class="w-8 sm:w-16 h-[2px] bg-[#4A7C59]"></span>
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-full bg-[#7B1E1E] text-white flex items-center justify-center text-xs font-bold">2</span>
                    <span class="font-bold text-[#7B1E1E]">Checkout</span>
                </div>
                <span class="w-8 sm:w-16 h-[2px] bg-[#EAD9CF]"></span>
                <div class="flex items-center gap-2 opacity-60">
                    <span class="w-7 h-7 rounded-full bg-white border-2 border-[#D9B8A8] text-[#7B1E1E] flex items-center justify-center text-xs font-bold">3</span>
                    <span class="font-semibold text-gray-600">Selesai</span>
                </div>
            </nav>

            <!-- JUDUL -->
            <section class="mb-6">
                <h1 class="text-2xl sm:text-3xl font-bold">Checkout Pesanan</h1>
                <p class="text-sm text-gray-500 mt-1">Periksa pesananmu sebelum melanjutkan pembayaran.</p>
            </section>

            <!-- PESAN ERROR -->
            <?php if (!empty($error)): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 mb-5 text-sm flex items-start gap-3">
                    <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                    <div>
                        <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (empty($daftar_pesanan)): ?>
                            <a href="menu.php" class="block font-bold underline mt-1">Kembali ke menu</a>
                        <?php else: ?>
                            <a href="keranjang.php" class="block font-bold underline mt-1">Kembali ke keranjang</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" id="formCheckout">
                <input type="hidden" name="checkout_token" value="<?= htmlspecialchars($_SESSION['checkout_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                <div class="grid grid-cols-1 gap-6 items-start">

                    <!-- ============ KOLOM KIRI ============ -->
                    <div class="min-w-0 space-y-5">

                        <!-- INFORMASI PELANGGAN -->
                        <section class="card p-5 sm:p-6 muncul">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="w-10 h-10 rounded-full bg-[#7B1E1E]/10 text-[#7B1E1E] flex items-center justify-center">
                                    <i class="fa-solid fa-user"></i>
                                </div>
                                <h2 class="font-bold text-lg">Informasi Pelanggan</h2>
                            </div>

                            <div class="space-y-3 text-sm">

                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-gray-500"><i class="fa-solid fa-id-badge w-5 text-[#7B1E1E]"></i> Nama</span>
                                    <span class="font-bold text-right break-words"><?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?></span>
                                </div>

                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-gray-500"><i class="fa-solid fa-pepper-hot w-5 text-[#D94A3D]"></i> Level pedas</span>
                                    <span class="flex items-center gap-0.5">
                                        <?php if ($level_pedas === 0): ?>
                                            <span class="text-xs font-bold text-gray-500">Tidak pedas</span>
                                        <?php else: for ($f = 1; $f <= 5; $f++): ?>
                                            <i class="fa-solid fa-fire text-xs <?= $f <= $level_pedas ? 'text-[#D94A3D]' : 'text-gray-200' ?>"></i>
                                        <?php endfor; ?>
                                            <span class="ml-1 font-bold"><?= $level_pedas ?></span>
                                        <?php endif; ?>
                                    </span>
                                </div>

                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-gray-500"><i class="fa-solid fa-bowl-rice w-5 text-[#7B1E1E]"></i> Jenis kuah</span>
                                    <span class="font-bold bg-[#FDF6F0] border border-[#EAD9CF] px-3 py-0.5 rounded-full text-xs"><?= htmlspecialchars($jenis_kuah, ENT_QUOTES, 'UTF-8') ?></span>
                                </div>

                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-gray-500"><i class="fa-solid fa-bag-shopping w-5 text-[#7B1E1E]"></i> Penyajian</span>
                                    <span class="font-bold bg-[#FDF6F0] border border-[#EAD9CF] px-3 py-0.5 rounded-full text-xs">Dibungkus</span>
                                </div>

                                <div class="pt-3 mt-1 border-t border-dashed border-[#EAD9CF]">
                                    <label for="id_cabang" class="text-gray-500 block mb-1.5"><i class="fa-solid fa-store w-5 text-[#7B1E1E]"></i> Ambil di cabang</label>
                                    <select name="id_cabang" id="id_cabang" required class="w-full border border-[#EAD9CF] bg-[#FDF6F0] rounded-xl px-3 py-2.5 text-sm font-bold focus:outline-none focus:border-[#7B1E1E]">
                                        <option value="" <?= $id_cabang === 0 ? 'selected' : '' ?> disabled>-- Pilih cabang --</option>
                                        <?php foreach ($daftar_cabang as $id_c => $nama_c): ?>
                                            <option value="<?= (int)$id_c ?>" <?= $id_cabang === (int)$id_c ? 'selected' : '' ?>><?= htmlspecialchars($nama_c, ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                            </div>
                        </section>

                        <!-- RINCIAN PESANAN -->
                        <section class="card p-5 sm:p-6 muncul" style="animation-delay:.06s">
                            <div class="flex items-center justify-between gap-3 mb-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-[#7B1E1E]/10 text-[#7B1E1E] flex items-center justify-center">
                                        <i class="fa-solid fa-bowl-food"></i>
                                    </div>
                                    <div>
                                        <h2 class="font-bold text-lg leading-tight">Rincian Pesanan</h2>
                                        <p class="text-xs text-gray-500"><?= $jumlah_topping ?> topping</p>
                                    </div>
                                </div>
                                <a href="keranjang.php" class="text-xs text-[#7B1E1E] font-bold hover:underline shrink-0">
                                    <i class="fa-solid fa-pen mr-1"></i> Ubah
                                </a>
                            </div>

                            <?php if (!empty($daftar_pesanan)): ?>

                                <div class="divide-y divide-dashed divide-[#EAD9CF]">
                                    <?php foreach ($daftar_pesanan as $item): ?>
                                        <div class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">

                                            <div class="w-14 h-14 rounded-lg overflow-hidden bg-[#F5F0E8] border border-[#EAD9CF] shrink-0">
                                                <img src="<?= htmlspecialchars($item['gambar'], ENT_QUOTES, 'UTF-8') ?>"
                                                     alt="<?= htmlspecialchars($item['nama_isian'], ENT_QUOTES, 'UTF-8') ?>"
                                                     class="w-full h-full object-cover"
                                                     loading="lazy"
                                                     onerror="this.onerror=null;this.src='assets/gambar%20seblak%20full%20toping.jpg';">
                                            </div>

                                            <div class="flex-1 min-w-0">
                                                <p class="font-bold text-sm sm:text-base leading-tight break-words"><?= htmlspecialchars($item['nama_isian'], ENT_QUOTES, 'UTF-8') ?></p>
                                                <p class="text-xs text-gray-500 mt-0.5"><?= (int) $item['jumlah'] ?> × <?= rupiah($item['harga']) ?></p>
                                            </div>

                                            <p class="font-bold text-[#7B1E1E] text-sm sm:text-base whitespace-nowrap"><?= rupiah($item['subtotal']) ?></p>

                                        </div>
                                    <?php endforeach; ?>
                                </div>

                            <?php else: ?>

                                <p class="text-sm text-gray-500 text-center py-4">Belum ada item dalam keranjang.</p>

                            <?php endif; ?>

                            <div class="border-t border-dashed border-[#D9B8A8] mt-5 pt-4 flex items-center justify-between">
                                <span class="font-bold">Total Pembayaran</span>
                                <span class="text-xl font-bold text-[#7B1E1E]"><?= rupiah($total_harga) ?></span>
                            </div>
                        </section>

                        <!-- METODE PEMBAYARAN -->
                        <section class="card p-5 sm:p-6 muncul" style="animation-delay:.12s">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="w-10 h-10 rounded-full bg-[#7B1E1E]/10 text-[#7B1E1E] flex items-center justify-center">
                                    <i class="fa-solid fa-wallet"></i>
                                </div>
                                <h2 class="font-bold text-lg">Metode Pembayaran</h2>
                            </div>

                            <!-- Opsi QRIS (terpilih) -->
                            <div class="relative flex items-center gap-4 rounded-xl border-2 border-[#7B1E1E] bg-[#FDF6F0] p-4"
                                 role="radio" aria-checked="true">

                                <div class="w-14 h-14 rounded-xl bg-white border border-[#EAD9CF] flex items-center justify-center shrink-0">
                                    <i class="fa-solid fa-qrcode text-3xl text-[#7B1E1E]"></i>
                                </div>

                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <p class="font-bold">QRIS</p>
                                        <span class="text-[10px] font-bold text-[#4A7C59] bg-[#4A7C59]/10 px-2 py-0.5 rounded-full">Dipilih</span>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-0.5">Bayar lewat kode QRIS di halaman berikutnya.</p>
                                </div>

                                <div class="centang w-8 h-8 rounded-full bg-[#7B1E1E] text-white flex items-center justify-center shrink-0 shadow-md">
                                    <i class="fa-solid fa-check text-sm"></i>
                                </div>

                            </div>
                        </section>

                    <!-- ============ RINGKASAN & TOMBOL BAYAR (DESKTOP) ============ -->
                    <aside class="hidden lg:block">
                        <div class="card p-6 shadow-sm ringkasan-bayar">

                            <p class="text-xs font-bold text-gray-400 uppercase tracking-wide mb-3">Total Pembayaran</p>

                            <p class="text-3xl font-bold text-[#7B1E1E]"><?= rupiah($total_harga) ?></p>
                            <p class="text-xs text-gray-500 mt-1"><?= $jumlah_topping ?> topping · QRIS</p>

                            <button type="submit"
                                    name="konfirmasi_pesanan"
                                    value="1"
                                    <?= $tombol_nonaktif ? 'disabled' : '' ?>
                                    class="btn-checkout w-full mt-5 flex items-center justify-center gap-2 text-white font-bold py-3.5 rounded-xl">
                                <?php if ($tombol_nonaktif): ?>
                                    <i class="fa-solid fa-lock"></i> Belum Bisa Lanjut
                                <?php else: ?>
                                    Lanjut ke Pembayaran QRIS <i class="fa-solid fa-arrow-right"></i>
                                <?php endif; ?>
                            </button>

                            <a href="keranjang.php" class="block text-center text-xs font-bold text-[#7B1E1E] hover:underline mt-3">
                                <i class="fa-solid fa-arrow-left mr-1"></i> Kembali ke keranjang
                            </a>

                        </div>
                    </aside>

                        <!-- INFORMASI PENTING -->
                        <section class="rounded-xl bg-amber-50 border border-amber-200 p-4 flex items-start gap-3 muncul" style="animation-delay:.18s">
                            <i class="fa-solid fa-circle-info text-amber-500 mt-0.5"></i>
                            <p class="text-sm text-amber-900">
                                <span class="font-bold">Penting:</span>
                                simpan bukti pembayaran dan tunjukkan ke kasir saat pengambilan.
                            </p>
                        </section>

                    </div>

                </div>

                <!-- BAR BAWAH MELAYANG (HP & tablet) -->
                <div class="lg:hidden fixed bottom-0 left-0 right-0 z-30 bg-white border-t border-[#EAD9CF] shadow-[0_-8px_24px_rgba(80,30,20,.1)] px-4 pt-3 bar-bawah">
                    <div class="max-w-5xl mx-auto flex items-center justify-between gap-4">

                        <div class="min-w-0">
                            <p class="text-[11px] text-gray-400">Total Pembayaran</p>
                            <p class="text-lg font-bold text-[#7B1E1E] leading-tight"><?= rupiah($total_harga) ?></p>
                        </div>

                        <button type="submit"
                                name="konfirmasi_pesanan"
                                value="1"
                                <?= $tombol_nonaktif ? 'disabled' : '' ?>
                                class="btn-checkout flex items-center justify-center gap-2 text-white font-bold text-sm px-5 py-3 rounded-xl shrink-0">
                            <?php if ($tombol_nonaktif): ?>
                                <i class="fa-solid fa-lock"></i> Belum Bisa
                            <?php else: ?>
                                Bayar QRIS <i class="fa-solid fa-arrow-right"></i>
                            <?php endif; ?>
                        </button>

                    </div>
                </div>

            </form>

            <footer class="text-center text-xs text-gray-400 mt-10 pb-5">
                © <?= date('Y') ?> Seblak 3 Saudara
            </footer>

        </main>
    </div>

</body>

</html>