<?php
session_start();
require_once 'config/database.php';
require_once 'token.php';

// Token unik browser (harus dipanggil sebelum output HTML)
$token = tokenPelanggan();

// ==========================================
// 1. PENGATURAN AWAL
// ==========================================

function e($nilai)
{
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return "Rp" . number_format((float)$angka, 0, ',', '.');
}

/**
 *  Database penjual   ->  Tampilan pelanggan
 *  ----------------------------------------------------
 *  Antrian            ->  Antrian
 *  Diproses           ->  Proses
 *  Selesai            ->  Siap
 *  Telah Diambil      ->  Selesai
 */
function statusPesanan($status)
{
    $status = strtolower(trim((string)$status));

    if (in_array($status, ['proses', 'diproses', 'sedang diproses'], true)) {
        return 'Proses';
    }

    if (in_array($status, ['selesai', 'siap', 'siap diambil', 'siap diantar'], true)) {
        return 'Siap';
    }

    if (in_array($status, ['telah diambil', 'diambil', 'sudah diambil'], true)) {
        return 'Selesai';
    }

    return 'Antrian';
}

/**
 * Jumlah pesanan hari ini dengan nomor lebih kecil
 * yang masih antre atau sedang dimasak.
 */
function hitungDiDepan($conn, $nomor_antrean, $id_cabang = null)
{
    $nomor_antrean = (int)$nomor_antrean;

    if ($nomor_antrean <= 0) {
        return 0;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM pesanan
        WHERE id_penjual <=> ?
          AND tanggal_pesanan >= CURDATE()
          AND tanggal_pesanan < CURDATE() + INTERVAL 1 DAY
          AND nomor_antrean IS NOT NULL
          AND nomor_antrean < ?
          AND LOWER(status_pesanan) IN (
              'antrian', 'dalam antrian', 'menunggu',
              'proses', 'diproses', 'sedang diproses'
          )
    ");

    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param("ii", $id_cabang, $nomor_antrean);
    $stmt->execute();

    $baris = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($baris['total'] ?? 0);
}

// Pastikan pelanggan sudah mengisi nama
if (empty($_SESSION['nama_pelanggan']) || empty($_SESSION['google_id'])) {
    header("Location: dashboard_pelanggan.php");
    exit;
}

$nama_pelanggan = $_SESSION['nama_pelanggan'];
$google_id = $_SESSION['google_id'];


// Daftar pesanan AKTIF (belum diambil) milik browser ini.
// Pesanan yang sudah selesai hanya tampil di halaman riwayat.
$pesanan_hari_ini = [];

$stmt = $conn->prepare("
    SELECT id_pesanan, nomor_antrean, status_pesanan
    FROM pesanan
    WHERE google_id = ?
      AND LOWER(TRIM(status_pesanan)) NOT IN ('telah diambil', 'diambil', 'sudah diambil')
    ORDER BY id_pesanan DESC
");

if ($stmt) {
    $stmt->bind_param("s", $google_id);
    $stmt->execute();

    $hasil_aktif = $stmt->get_result();

    while ($row = $hasil_aktif->fetch_assoc()) {
        $pesanan_hari_ini[] = $row;
    }

    $stmt->close();
}

// Pesanan yang dibuka: dari ?id=..., kalau tidak ada pakai pesanan aktif terbaru
$id_pesanan = (int)($_GET['id'] ?? ($pesanan_hari_ini[0]['id_pesanan'] ?? 0));

// ==========================================
// 2. INISIALISASI DATA
// ==========================================

$pesanan = null;
$detail_pesanan = [];
$data_pembayaran = null;

if ($id_pesanan > 0) {

    // ==========================================
    // 3. AMBIL DATA PESANAN (dicocokkan dengan token)
    // ==========================================

    $stmt = $conn->prepare("
        SELECT
            id_pesanan,
            id_penjual,
            nomor_antrean,
            nama_pembeli,
            level_pedas,
            jenis_kuah,
            jenis_penyajian,
            total_harga,
            status_pesanan
        FROM pesanan
        WHERE id_pesanan = ?
          AND google_id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        die("Gagal mengambil data pesanan.");
    }

    $stmt->bind_param("is", $id_pesanan, $google_id);
    $stmt->execute();

    $hasil = $stmt->get_result();
    $pesanan = $hasil->fetch_assoc();

    $stmt->close();

    // ==========================================
    // 4. AMBIL DETAIL PESANAN
    // ==========================================

    if ($pesanan) {

        $stmt = $conn->prepare("
            SELECT
                dp.id_isian,
                i.nama_isian,
                dp.jumlah,
                dp.harga_satuan,
                dp.subtotal
            FROM detail_pesanan dp
            LEFT JOIN isian i
                ON dp.id_isian = i.id_isian
            WHERE dp.id_pesanan = ?
        ");

        if (!$stmt) {
            die("Gagal mengambil detail pesanan.");
        }

        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();

        $hasil_detail = $stmt->get_result();

        while ($row = $hasil_detail->fetch_assoc()) {
            $detail_pesanan[] = $row;
        }

        $stmt->close();

        // ==========================================
        // 5. AMBIL DATA PEMBAYARAN
        // ==========================================

        $stmt = $conn->prepare("
            SELECT
                metode_pembayaran,
                status_pembayaran
            FROM pembayaran
            WHERE id_pesanan = ?
            LIMIT 1
        ");

        if (!$stmt) {
            die("Gagal mengambil data pembayaran.");
        }

        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();

        $hasil_pembayaran = $stmt->get_result();
        $data_pembayaran = $hasil_pembayaran->fetch_assoc();

        $stmt->close();
    }
}

// Pesanan yang sudah selesai tidak ditampilkan di sini (lihat riwayat).
// Saat AJAX tetap dilayani agar halaman yang sedang terbuka bisa berganti ke "selesai".
if ($pesanan && !isset($_GET['ajax']) && statusPesanan($pesanan['status_pesanan']) === 'Selesai') {
    $pesanan = null;
}

// ==========================================
// 6. DATA STATUS (DIPAKAI HALAMAN & AJAX)
// ==========================================

$data_status = null;

if ($pesanan) {
    $data_status = [
        'success'           => true,
        'nomor_antrean'     => !empty($pesanan['nomor_antrean'])
                                ? (int)$pesanan['nomor_antrean']
                                : null,
        'status_pesanan'    => statusPesanan($pesanan['status_pesanan']),
        'status_pembayaran' => $data_pembayaran['status_pembayaran'] ?? 'Belum Dibayar',
        'di_depan'          => hitungDiDepan($conn, $pesanan['nomor_antrean'] ?? 0, $pesanan['id_penjual'] ?? null)
    ];
}

// ==========================================
// 7. ENDPOINT PEMBARUAN OTOMATIS (AJAX)
// ==========================================

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {

    header('Content-Type: application/json; charset=utf-8');

    if (!$data_status) {
        echo json_encode([
            'success' => false,
            'message' => 'Pesanan tidak ditemukan.'
        ]);
        exit;
    }

    echo json_encode($data_status);
    exit;
}

$metode_pembayaran = $data_pembayaran['metode_pembayaran'] ?? 'QRIS';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Status Pesanan - Seblak 3 Saudara</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link
        href="https://fonts.googleapis.com/css2?family=Inria+Serif:wght@400;600;700&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
    >

    <style>

        body {
            font-family: 'Inria Serif', serif;
            background-color: #F5F0E8;
        }

        .warna-marun {
            background-color: #7B1E1E;
        }

        .teks-marun {
            color: #7B1E1E;
        }

        .tombol-marun {
            background-color: #7B1E1E;
            transition: 0.2s;
        }

        .tombol-marun:hover {
            background-color: #5E1616;
        }

        .tombol-garis {
            border: 1px solid #7B1E1E;
            color: #7B1E1E;
            transition: 0.2s;
        }

        .tombol-garis:hover {
            background-color: #7B1E1E;
            color: white;
        }

        .kartu {
            border: 1px solid #EAD9CF;
        }

        a:focus-visible {
            outline: 3px solid #D9A441;
            outline-offset: 2px;
        }

        /* ===== Langkah status ===== */

        .lingkaran-status {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: auto;
            font-weight: bold;
            position: relative;
            z-index: 2;
        }

        .status-aktif {
            background-color: #7B1E1E;
            color: white;
        }

        .status-selesai {
            background-color: #16A34A;
            color: white;
        }

        .status-menunggu {
            background-color: #E5E7EB;
            color: #9CA3AF;
        }

        .garis-status {
            height: 5px;
            background-color: #E5E7EB;
            flex: 1;
            margin-top: 22px;
        }

        .garis-aktif {
            background-color: #16A34A;
        }

        @keyframes denyut {
            0%, 100% { box-shadow: 0 0 0 0 rgba(123, 30, 30, 0.35); }
            50%      { box-shadow: 0 0 0 10px rgba(123, 30, 30, 0); }
        }

        .status-aktif {
            animation: denyut 2s ease-in-out infinite;
        }

        @media (prefers-reduced-motion: reduce) {
            .status-aktif {
                animation: none;
            }
        }

    </style>

    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>

<body class="min-h-screen">

    <!-- NAVBAR -->

    <nav class="warna-marun text-white px-5 md:px-10 py-4 flex justify-between items-center shadow-md">

        <a href="dashboard_pelanggan.php" class="font-bold text-xl md:text-2xl">
            <i class="fa-solid fa-bowl-food mr-2"></i>
            Seblak 3 Saudara
        </a>

        <div class="flex gap-4 items-center">

            <a href="riwayat_pesanan.php" class="text-sm hover:text-orange-200">
                <i class="fa-solid fa-clock-rotate-left mr-1"></i>
                Riwayat
            </a>

            <a href="dashboard_pelanggan.php" class="text-sm hover:text-orange-200">
                <i class="fa-solid fa-house mr-1"></i>
                Beranda
            </a>

        </div>

    </nav>


    <!-- KONTEN UTAMA -->

    <main class="max-w-xl mx-auto px-4 py-8 md:py-10">

        <?php if (!$pesanan): ?>

            <!-- PESANAN BELUM DITEMUKAN -->

            <div class="bg-white rounded-2xl shadow-lg p-8 text-center kartu">

                <div class="w-20 h-20 bg-orange-100 rounded-full flex items-center justify-center mx-auto mb-5">
                    <i class="fa-solid fa-receipt text-4xl teks-marun"></i>
                </div>

                <h1 class="text-2xl font-bold teks-marun mb-3">
                    Tidak Ada Pesanan Aktif
                </h1>

                <p class="text-gray-600 mb-6">
                    Tidak ada pesanan yang sedang berjalan dan tidak ada pesanan yang belum dibayar.
                    Pesanan yang sudah selesai bisa dilihat di riwayat.
                </p>

                <div class="flex flex-col sm:flex-row gap-3 justify-center">

                    <a
                        href="menu.php"
                        class="inline-block tombol-marun text-white px-7 py-3 rounded-xl font-semibold"
                    >
                        <i class="fa-solid fa-bowl-food mr-2"></i>
                        Lihat Menu
                    </a>

                    <a
                        href="riwayat_pesanan.php"
                        class="inline-block tombol-garis px-7 py-3 rounded-xl font-semibold"
                    >
                        <i class="fa-solid fa-clock-rotate-left mr-2"></i>
                        Riwayat Pesanan
                    </a>

                </div>

            </div>

        <?php else: ?>

            <h1 class="text-2xl font-bold teks-marun text-center mb-5">
                Status Pesanan
            </h1>


            <!-- PILIHAN PESANAN (jika lebih dari satu pesanan hari ini) -->

            <?php if (count($pesanan_hari_ini) > 1): ?>

                <div class="flex gap-2 overflow-x-auto pb-3 mb-4">

                    <?php foreach ($pesanan_hari_ini as $p): ?>

                        <?php
                            $aktif = ((int)$p['id_pesanan'] === $id_pesanan);
                            $label = statusPesanan($p['status_pesanan']);
                        ?>

                        <a
                            href="status_pesanan.php?id=<?= (int)$p['id_pesanan'] ?>"
                            class="whitespace-nowrap px-4 py-2 rounded-full text-sm font-semibold border
                                   <?= $aktif ? 'tombol-marun text-white border-transparent' : 'bg-white teks-marun' ?>"
                            style="<?= $aktif ? '' : 'border-color:#EAD9CF' ?>"
                        >
                            <?= !empty($p['nomor_antrean'])
                                ? '#' . (int)$p['nomor_antrean']
                                : 'Belum bayar' ?>
                            · <?= e($label) ?>
                        </a>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>


            <!-- KARTU UTAMA (diisi oleh JavaScript sesuai status) -->

            <section
                id="kartuUtama"
                aria-live="polite"
                class="rounded-2xl shadow-lg p-6 md:p-8 text-center kartu bg-white mb-6"
            ></section>


            <!-- PERKEMBANGAN PESANAN -->

            <section id="kartuLangkah" class="bg-white rounded-2xl shadow-sm p-6 kartu mb-6 hidden">

                <div class="flex items-start w-full">

                    <!-- LANGKAH 1 -->
                    <div class="flex flex-col items-center text-center w-1/3">
                        <div id="lingkaran1" class="lingkaran-status status-menunggu">
                            <i class="fa-solid fa-hourglass-half"></i>
                        </div>
                        <p id="judul1" class="font-bold text-sm mt-3">Dalam antrean</p>
                        <p class="text-xs text-gray-500 mt-1">Menunggu giliran</p>
                    </div>

                    <div id="garis1" class="garis-status"></div>

                    <!-- LANGKAH 2 -->
                    <div class="flex flex-col items-center text-center w-1/3">
                        <div id="lingkaran2" class="lingkaran-status status-menunggu">
                            <i class="fa-solid fa-fire-burner"></i>
                        </div>
                        <p id="judul2" class="font-bold text-sm mt-3">Dimasak</p>
                        <p class="text-xs text-gray-500 mt-1">Sedang disiapkan</p>
                    </div>

                    <div id="garis2" class="garis-status"></div>

                    <!-- LANGKAH 3 -->
                    <div class="flex flex-col items-center text-center w-1/3">
                        <div id="lingkaran3" class="lingkaran-status status-menunggu">
                            <i class="fa-solid fa-bell-concierge"></i>
                        </div>
                        <p id="judul3" class="font-bold text-sm mt-3">Siap diambil</p>
                        <p class="text-xs text-gray-500 mt-1">Ambil di penjual</p>
                    </div>

                </div>

            </section>


            <!-- RINCIAN PESANAN -->

            <section class="bg-white rounded-2xl shadow-sm p-6 kartu mb-6">

                <h2 class="text-xl font-bold teks-marun mb-5">
                    <i class="fa-solid fa-receipt mr-2"></i>
                    Rincian Pesanan
                </h2>

                <div class="space-y-4">

                    <?php if (empty($detail_pesanan)): ?>

                        <p class="text-gray-500 text-sm">
                            Belum ada detail pesanan.
                        </p>

                    <?php else: ?>

                        <?php foreach ($detail_pesanan as $item): ?>

                            <div class="flex justify-between gap-3 border-b border-gray-100 pb-3">

                                <div class="flex-1">

                                    <p class="font-semibold text-gray-800">
                                        <?= e($item['nama_isian'] ?? 'Topping tidak ditemukan') ?>
                                    </p>

                                    <p class="text-sm text-gray-500">
                                        <?= (int)$item['jumlah'] ?>
                                        ×
                                        <?= rupiah($item['harga_satuan']) ?>
                                    </p>

                                </div>

                                <p class="font-bold teks-marun whitespace-nowrap">
                                    <?= rupiah($item['subtotal']) ?>
                                </p>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>


                <!-- PILIHAN PESANAN -->

                <div class="border-t border-gray-200 mt-5 pt-5 space-y-3">

                    <div class="flex justify-between gap-3">
                        <span class="text-gray-600">Atas nama</span>
                        <strong><?= e($pesanan['nama_pembeli']) ?></strong>
                    </div>

                    <div class="flex justify-between gap-3">
                        <span class="text-gray-600">Level pedas</span>
                        <strong>Level <?= e($pesanan['level_pedas']) ?></strong>
                    </div>

                    <div class="flex justify-between gap-3">
                        <span class="text-gray-600">Jenis kuah</span>
                        <strong><?= e($pesanan['jenis_kuah']) ?></strong>
                    </div>

                    <div class="flex justify-between gap-3">
                        <span class="text-gray-600">Penyajian</span>
                        <strong><?= e($pesanan['jenis_penyajian']) ?></strong>
                    </div>

                </div>


                <!-- TOTAL HARGA -->

                <div class="border-t border-dashed border-gray-300 mt-5 pt-5">

                    <div class="flex justify-between items-center">

                        <span class="font-bold text-gray-700">
                            Total Pembayaran
                        </span>

                        <span class="text-xl font-bold teks-marun">
                            <?= rupiah($pesanan['total_harga']) ?>
                        </span>

                    </div>

                </div>

            </section>


            <!-- INFORMASI PEMBAYARAN -->

            <section class="bg-white rounded-2xl shadow-sm p-6 kartu mb-6">

                <h2 class="text-xl font-bold teks-marun mb-5">
                    <i class="fa-solid fa-wallet mr-2"></i>
                    Informasi Pembayaran
                </h2>

                <div class="flex justify-between gap-3 mb-4">
                    <span class="text-gray-600">Metode pembayaran</span>
                    <strong><?= e($metode_pembayaran) ?></strong>
                </div>

                <div class="flex justify-between gap-3">
                    <span class="text-gray-600">Status pembayaran</span>
                    <strong id="statusPembayaran" class="text-orange-600">
                        <?= e($data_status['status_pembayaran']) ?>
                    </strong>
                </div>

            </section>


            <!-- INFORMASI PEMBARUAN -->

            <div id="infoPembaruan" class="text-center mb-6">

                <p class="text-sm text-gray-500">
                    <i class="fa-solid fa-rotate mr-1"></i>
                    Status diperbarui otomatis setiap 5 detik.
                </p>

                <p id="waktuPembaruan" class="text-xs text-gray-400 mt-1"></p>

            </div>


            <!-- TOMBOL -->

            <div class="flex flex-col sm:flex-row gap-3">

                <a
                    href="riwayat_pesanan.php"
                    class="flex-1 text-center tombol-garis py-3 rounded-xl font-semibold"
                >
                    <i class="fa-solid fa-clock-rotate-left mr-2"></i>
                    Riwayat Pesanan
                </a>

                <a
                    href="menu.php"
                    class="flex-1 text-center tombol-marun text-white py-3 rounded-xl font-semibold"
                >
                    <i class="fa-solid fa-bowl-food mr-2"></i>
                    Pesan Lagi
                </a>

            </div>

        <?php endif; ?>

    </main>


    <!-- FOOTER -->

    <footer class="text-center text-gray-500 text-sm py-6 mt-6">
        © <?= date('Y') ?> Seblak 3 Saudara
    </footer>


    <?php if ($pesanan): ?>

    <script>

        // Memperbarui pesanan yang sedang dibuka (bukan selalu yang terakhir)
        const urlStatus = 'status_pesanan.php?ajax=1&id=<?= (int)$id_pesanan ?>';
        const judulHalaman = document.title;

        let statusSebelumnya = null;
        let timer = null;

        const el = (id) => document.getElementById(id);

        // ==========================================
        // KARTU UTAMA: isi berbeda untuk tiap status
        // ==========================================

        function tampilanKartu(d) {

            const nomor = d.nomor_antrean;

            // Belum bayar (belum punya nomor antrean)
            if (!nomor) {
                return {
                    kelas: 'bg-white',
                    html: `
                        <div class="w-16 h-16 bg-orange-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fa-solid fa-wallet text-3xl teks-marun"></i>
                        </div>
                        <h2 class="text-2xl font-bold teks-marun mb-2">Pembayaran belum selesai</h2>
                        <p class="text-gray-600 mb-5">
                            Selesaikan pembayaran QRIS untuk mendapatkan nomor antrean.
                        </p>
                        <a href="pembayaran.php?id=<?= (int)$id_pesanan ?>"
                           class="inline-block tombol-marun text-white px-7 py-3 rounded-xl font-semibold">
                            Bayar sekarang
                        </a>`
                };
            }

            // Selesai: pesanan sudah diambil
            if (d.status_pesanan === 'Selesai') {
                return {
                    kelas: 'bg-white',
                    html: `
                        <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fa-solid fa-circle-check text-5xl text-green-600"></i>
                        </div>
                        <h2 class="text-3xl md:text-4xl font-bold teks-marun mb-3">
                            Pesanan telah selesai
                        </h2>
                        <p class="text-gray-600">
                            Terima kasih sudah memesan di Seblak 3 Saudara.
                            Selamat menikmati!
                        </p>
                        <a href="riwayat_pesanan.php"
                           class="inline-block tombol-marun text-white px-7 py-3 rounded-xl font-semibold mt-5">
                            Lihat riwayat pesanan
                        </a>`
                };
            }

            // Siap diambil
            if (d.status_pesanan === 'Siap') {
                return {
                    kelas: 'bg-green-600 text-white border-green-700',
                    html: `
                        <i class="fa-solid fa-bell-concierge text-4xl mb-3"></i>
                        <h2 class="text-3xl font-bold mb-4">Pesananmu siap diambil!</h2>
                        <p class="text-sm text-green-100 mb-1">Nomor antreanmu</p>
                        <p class="inline-block bg-white text-green-700 text-6xl font-bold px-8 py-2 rounded-2xl mb-4">
                            ${nomor}
                        </p>
                        <p class="text-green-50">
                            Sebutkan nomor ini ke penjual saat mengambil pesanan.
                        </p>
                        <div class="mt-4 bg-white/15 border border-white/30 rounded-xl px-4 py-3 text-sm text-white">
                            <i class="fa-solid fa-receipt mr-1"></i>
                            Jangan lupa <strong>tunjukkan bukti pembayaranmu</strong>
                            (bukti QRIS yang sudah diunggah) kepada penjual saat mengambil pesanan.
                        </div>`
                };
            }

            // Sedang dimasak
            if (d.status_pesanan === 'Proses') {
                return {
                    kelas: 'bg-white',
                    html: `
                        <p class="text-gray-500 font-semibold mb-1">Nomor antreanmu</p>
                        <p class="text-7xl font-bold teks-marun mb-4">${nomor}</p>
                        <span class="inline-block bg-blue-100 text-blue-800 px-5 py-2 rounded-full text-sm font-bold">
                            Sedang dimasak
                        </span>
                        <p class="text-gray-600 mt-4">
                            Seblakmu sedang dimasak. Tunggu sebentar ya.
                        </p>`
                };
            }

            // Antrean
            const didepan = Number(d.di_depan) || 0;

            const info = didepan > 0
                ? `Ada <strong>${didepan} pesanan</strong> sebelum kamu.`
                : 'Pesananmu akan segera dimasak.';

            return {
                kelas: 'bg-white',
                html: `
                    <p class="text-gray-500 font-semibold mb-1">Nomor antreanmu</p>
                    <p class="text-7xl font-bold teks-marun mb-4">${nomor}</p>
                    <span class="inline-block bg-orange-100 text-orange-800 px-5 py-2 rounded-full text-sm font-bold">
                        Dalam antrean
                    </span>
                    <p class="text-gray-600 mt-4">
                        Pesananmu menunggu giliran dimasak. ${info}
                    </p>`
            };
        }

        // ==========================================
        // LANGKAH: Antrean, Dimasak, Siap diambil
        // ==========================================

        function perbaruiLangkah(d) {

            const kartu = el('kartuLangkah');

            if (!d.nomor_antrean || d.status_pesanan === 'Selesai') {
                kartu.classList.add('hidden');
                return;
            }

            kartu.classList.remove('hidden');

            let posisi = 1;
            if (d.status_pesanan === 'Proses') posisi = 2;
            if (d.status_pesanan === 'Siap') posisi = 3;

            const ikon = [
                '',
                'fa-hourglass-half',
                'fa-fire-burner',
                'fa-bell-concierge'
            ];

            for (let i = 1; i <= 3; i++) {

                const lingkaran = el('lingkaran' + i);
                const judul = el('judul' + i);

                lingkaran.className = 'lingkaran-status';
                judul.className = 'font-bold text-sm mt-3';

                if (i < posisi || posisi === 3) {

                    lingkaran.classList.add('status-selesai');
                    lingkaran.innerHTML = '<i class="fa-solid fa-check"></i>';
                    judul.classList.add('teks-marun');

                } else if (i === posisi) {

                    lingkaran.classList.add('status-aktif');
                    lingkaran.innerHTML = `<i class="fa-solid ${ikon[i]}"></i>`;
                    judul.classList.add('teks-marun');

                } else {

                    lingkaran.classList.add('status-menunggu');
                    lingkaran.innerHTML = `<i class="fa-solid ${ikon[i]}"></i>`;
                    judul.classList.add('text-gray-400');

                }
            }

            el('garis1').className = 'garis-status' + (posisi >= 2 ? ' garis-aktif' : '');
            el('garis2').className = 'garis-status' + (posisi >= 3 ? ' garis-aktif' : '');
        }

        // ==========================================
        // PERBARUI SEMUA TAMPILAN
        // ==========================================

        function perbaruiTampilan(d) {

            const tampilan = tampilanKartu(d);
            const kartuUtama = el('kartuUtama');

            kartuUtama.className =
                'rounded-2xl shadow-lg p-6 md:p-8 text-center kartu mb-6 ' + tampilan.kelas;

            kartuUtama.innerHTML = tampilan.html;

            perbaruiLangkah(d);

            const pembayaran = el('statusPembayaran');
            pembayaran.textContent = d.status_pembayaran;
            pembayaran.className =
                String(d.status_pembayaran).toLowerCase() === 'lunas'
                    ? 'text-green-600'
                    : 'text-orange-600';

            if (d.status_pesanan === 'Siap' && d.nomor_antrean) {

                document.title = 'Siap diambil! - Seblak 3 Saudara';

                if (statusSebelumnya !== null && statusSebelumnya !== 'Siap') {
                    if (navigator.vibrate) {
                        navigator.vibrate([300, 150, 300]);
                    }
                }

            } else {
                document.title = judulHalaman;
            }

            statusSebelumnya = d.status_pesanan;

            if (d.status_pesanan === 'Selesai' && d.nomor_antrean) {

                if (timer) {
                    clearInterval(timer);
                    timer = null;
                }

                el('infoPembaruan').classList.add('hidden');

            } else {

                el('waktuPembaruan').textContent =
                    'Terakhir diperbarui: ' + new Date().toLocaleTimeString('id-ID');
            }
        }

        // ==========================================
        // AMBIL STATUS TERBARU DARI SERVER
        // ==========================================

        async function periksaStatus() {

            try {

                const response = await fetch(urlStatus, {
                    method: 'GET',
                    cache: 'no-store'
                });

                if (!response.ok) {
                    throw new Error('Gagal mengambil status pesanan.');
                }

                const data = await response.json();

                if (data.success) {
                    perbaruiTampilan(data);
                }

            } catch (error) {

                el('waktuPembaruan').textContent =
                    'Tidak dapat memperbarui status. Mencoba kembali...';

            }
        }

        // Tampilkan data awal dari server tanpa menunggu AJAX
        perbaruiTampilan(<?= json_encode($data_status, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

        // Periksa setiap 5 detik (berhenti otomatis jika selesai)
        if (!(<?= $data_status['status_pesanan'] === 'Selesai' && $data_status['nomor_antrean'] ? 'true' : 'false' ?>)) {
            timer = setInterval(periksaStatus, 5000);
        }

    </script>

    <?php endif; ?>

</body>
</html>