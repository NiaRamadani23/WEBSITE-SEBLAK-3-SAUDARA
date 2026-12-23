<?php
session_start();
require_once 'config/database.php';
require_once 'token.php';

$token = tokenPelanggan();

function e($nilai)
{
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return "Rp" . number_format((float)$angka, 0, ',', '.');
}

function tanggalIndo($waktu)
{
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($waktu);
    if (!$t) {
        return '-';
    }
    return date('d', $t) . ' ' . $bulan[(int)date('n', $t) - 1] . ' ' . date('Y', $t) . ', ' . date('H.i', $t);
}

function sudahLunas($status)
{
    $status = strtolower(trim((string)$status));
    return in_array($status, ['lunas', 'sudah dibayar', 'berhasil', 'paid', 'settlement', 'capture'], true);
}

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

$nama_pelanggan = $_SESSION['nama_pelanggan'] ?? '';
$google_id = $_SESSION['google_id'] ?? '';
if ($google_id === '') { header("Location: dashboard_pelanggan.php"); exit; }

$riwayat = [];

// Riwayat hanya ditampilkan selama sekian hari terakhir.
// Data di database tetap ada, hanya tidak tampil di halaman pelanggan.
$lama_riwayat_hari = 7;

// Jumlah maksimal pesanan yang ditampilkan.
$maks_riwayat = 10;

// Pemisah '||' dipakai supaya nama isian yang mengandung koma tidak terpotong.
$stmt = $conn->prepare("
    SELECT
        p.id_pesanan,
        p.nomor_antrean,
        p.nama_pembeli,
        p.tanggal_pesanan,
        p.total_harga,
        p.status_pesanan,
        pb.status_pembayaran,
        GROUP_CONCAT(CONCAT(i.nama_isian, ' x', dp.jumlah) SEPARATOR '||') AS daftar_isian
    FROM pesanan p
    LEFT JOIN pembayaran pb ON pb.id_pesanan = p.id_pesanan
    LEFT JOIN detail_pesanan dp ON dp.id_pesanan = p.id_pesanan
    LEFT JOIN isian i ON i.id_isian = dp.id_isian
    WHERE p.google_id = ?
      AND LOWER(TRIM(p.status_pesanan)) IN ('telah diambil', 'diambil', 'sudah diambil')
      AND p.tanggal_pesanan >= NOW() - INTERVAL ? DAY
    GROUP BY p.id_pesanan, p.nomor_antrean, p.nama_pembeli, p.tanggal_pesanan,
             p.total_harga, p.status_pesanan, pb.status_pembayaran
    ORDER BY p.id_pesanan DESC
    LIMIT ?
");

if ($stmt) {
    $stmt->bind_param("sii", $google_id, $lama_riwayat_hari, $maks_riwayat);
    $stmt->execute();
    $hasil = $stmt->get_result();
    while ($row = $hasil->fetch_assoc()) {
        $riwayat[] = $row;
    }
    $stmt->close();
}

$jumlah_pesanan = count($riwayat);
$total_belanja = 0;
foreach ($riwayat as $r) {
    $total_belanja += (float)$r['total_harga'];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pesanan - Seblak 3 Saudara</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        body { font-family: 'Inria Serif', serif; background-color: #F5F0E8; color: #3B2A25; }
        .warna-marun { background-color: #7B1E1E; }
        .teks-marun { color: #7B1E1E; }
        .tombol-marun { background-color: #7B1E1E; transition: background-color 0.2s; }
        .tombol-marun:hover { background-color: #5E1616; }

        /* Kartu pesanan: strip marun di kiri, seperti struk */
        .kartu {
            background: #fff;
            border: 1px solid #EAD9CF;
            border-left: 5px solid #7B1E1E;
            border-radius: 16px;
            box-shadow: 0 1px 2px rgba(123, 30, 30, 0.06);
        }

        /* Garis sobekan struk antara isi pesanan dan total */
        .sobekan {
            border-top: 2px dashed #E4D3C8;
            position: relative;
        }

        .chip-isian {
            background: #FBF3EC;
            border: 1px solid #F0DFD2;
            color: #5A3A32;
        }

        .ringkasan {
            background: #7B1E1E;
            color: #fff;
            border-radius: 16px;
        }

        a:focus-visible {
            outline: 3px solid #F2B880;
            outline-offset: 2px;
        }
    </style>
    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>

<body class="min-h-screen">

    <nav class="warna-marun text-white px-5 md:px-10 py-4 flex justify-between items-center shadow-md">
        <a href="dashboard_pelanggan.php" class="font-bold text-xl md:text-2xl">
            <i class="fa-solid fa-bowl-food mr-2"></i>
            Seblak 3 Saudara
        </a>

        <div class="flex gap-4 items-center">
            <a href="status_pesanan.php" class="text-sm hover:text-orange-200">
                <i class="fa-solid fa-hourglass-half mr-1"></i> Status
            </a>
            <a href="dashboard_pelanggan.php" class="text-sm hover:text-orange-200">
                <i class="fa-solid fa-house mr-1"></i> Beranda
            </a>
        </div>
    </nav>

    <main class="max-w-xl mx-auto px-4 py-8">

        <header class="mb-6">
            <h1 class="text-3xl font-bold teks-marun">Riwayat Pesanan</h1>
            <p class="text-sm text-gray-600 mt-1">
                <?php if ($nama_pelanggan !== ''): ?>
                    Halo, <?= e($nama_pelanggan) ?>. Ini pesananmu yang sudah selesai dalam <?= (int)$lama_riwayat_hari ?> hari terakhir.
                <?php else: ?>
                    Pesananmu yang sudah selesai dalam <?= (int)$lama_riwayat_hari ?> hari terakhir.
                <?php endif; ?>
            </p>
        </header>

        <?php if (empty($riwayat)): ?>

            <div class="kartu p-8 text-center" style="border-left-width:1px;">
                <div class="w-16 h-16 mx-auto mb-4 rounded-full flex items-center justify-center" style="background:#FBF3EC;">
                    <i class="fa-solid fa-receipt text-2xl teks-marun"></i>
                </div>
                <h2 class="font-bold text-lg teks-marun mb-1">Belum ada pesanan selesai</h2>
                <p class="text-gray-600 text-sm mb-6">
                    Pesanan yang sudah kamu ambil akan muncul di sini.
                </p>
                <a href="menu.php" class="inline-block tombol-marun text-white px-7 py-3 rounded-xl font-semibold">
                    <i class="fa-solid fa-bowl-food mr-2"></i>
                    Pesan sekarang
                </a>
            </div>

        <?php else: ?>

            <section class="ringkasan grid grid-cols-2 mb-6 overflow-hidden" aria-label="Ringkasan riwayat">
                <div class="p-4 text-center">
                    <p class="text-2xl font-bold"><?= (int)$jumlah_pesanan ?></p>
                    <p class="text-xs text-orange-100">Pesanan selesai</p>
                </div>
                <div class="p-4 text-center" style="border-left:1px solid rgba(255,255,255,0.25);">
                    <p class="text-2xl font-bold"><?= rupiah($total_belanja) ?></p>
                    <p class="text-xs text-orange-100">Total belanja</p>
                </div>
            </section>

            <div class="space-y-4">

                <?php foreach ($riwayat as $r): ?>
                    <?php
                    $lunas = sudahLunas($r['status_pembayaran'] ?? '');
                    $punya_antrean = !empty($r['nomor_antrean']);
                    $items = array_filter(explode('||', (string)($r['daftar_isian'] ?? '')), 'strlen');
                    ?>

                    <article class="kartu p-5">

                        <div class="flex justify-between items-start gap-3">
                            <div>
                                <p class="font-bold teks-marun text-xl leading-tight">
                                    <?= $punya_antrean
                                        ? 'Antrean #' . (int)$r['nomor_antrean']
                                        : 'Belum ada antrean' ?>
                                </p>
                                <p class="text-xs text-gray-500 mt-1">
                                    <i class="fa-regular fa-calendar mr-1"></i>
                                    <?= e(tanggalIndo($r['tanggal_pesanan'])) ?>
                                </p>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    <i class="fa-regular fa-user mr-1"></i>
                                    <?= e($r['nama_pembeli']) ?>
                                </p>
                            </div>

                            <span class="px-3 py-1 rounded-full text-xs font-bold whitespace-nowrap bg-gray-100 text-gray-700">
                                <i class="fa-solid fa-circle-check mr-1 text-green-600"></i>
                                Selesai
                            </span>
                        </div>

                        <div class="flex flex-wrap gap-2 mt-4 mb-4">
                            <?php if (empty($items)): ?>
                                <span class="text-sm text-gray-400">Tidak ada detail</span>
                            <?php else: ?>
                                <?php foreach ($items as $item): ?>
                                    <span class="chip-isian text-xs px-3 py-1 rounded-full"><?= e($item) ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="sobekan pt-3 flex justify-between items-center">
                            <?php if ($lunas): ?>
                                <span class="text-xs font-semibold text-green-700 bg-green-50 px-2.5 py-1 rounded-full">
                                    <i class="fa-solid fa-check mr-1"></i> <?= e($r['status_pembayaran']) ?>
                                </span>
                            <?php else: ?>
                                <span class="text-xs font-semibold text-amber-700 bg-amber-50 px-2.5 py-1 rounded-full">
                                    <i class="fa-regular fa-clock mr-1"></i> <?= e($r['status_pembayaran'] ?? 'Belum Dibayar') ?>
                                </span>
                            <?php endif; ?>

                            <span class="font-bold teks-marun text-lg">
                                <?= rupiah($r['total_harga']) ?>
                            </span>
                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="text-center mt-8">
                <a href="menu.php" class="inline-block tombol-marun text-white px-7 py-3 rounded-xl font-semibold">
                    <i class="fa-solid fa-bowl-food mr-2"></i>
                    Pesan lagi
                </a>
            </div>

        <?php endif; ?>

    </main>

    <footer class="text-center text-gray-500 text-sm py-6 mt-6">
        © <?= date('Y') ?> Seblak 3 Saudara
    </footer>

</body>

</html>