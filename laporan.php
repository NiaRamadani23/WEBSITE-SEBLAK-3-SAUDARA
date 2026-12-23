<?php
date_default_timezone_set('Asia/Jakarta'); // supaya "hari ini" ganti tepat jam 00:00 WIB
require 'config/database.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require 'config/akses.php';
if (!isset($_SESSION['id_penjual'])) { header("Location: index.php"); exit; }

// Notifikasi hanya menghitung antrean cabang akun ini (sama dengan halaman Antrean).
$total_antrian = $conn->query("SELECT COUNT(*) AS total FROM pesanan WHERE LOWER(TRIM(status_pesanan)) IN ('antrian', 'menunggu') AND id_penjual = " . (int)akun_saya($conn)['id_penjual'])->fetch_assoc()['total'];

// ===== Pemisahan data per cabang =====
// Kasir hanya melihat transaksinya sendiri. Admin melihat semua cabang dan boleh memfilter per kasir.
$saya_admin  = adalah_admin($conn);
$pilih_kasir = '';
if ($saya_admin) {
    $k = $_GET['kasir'] ?? '';
    if (is_string($k) && ($k === 'online' || (ctype_digit($k) && (int)$k > 0))) { $pilih_kasir = $k; }
}
$f_pes  = filter_cabang($conn, '',  false, $pilih_kasir);
$f_p    = filter_cabang($conn, 'p', false, $pilih_kasir);
$qs_kasir = ($pilih_kasir !== '') ? '&kasir=' . urlencode($pilih_kasir) : '';
$daftar_kasir = $saya_admin ? $conn->query("SELECT id_penjual, nama_pengguna, nama_cabang, peran FROM penjual WHERE dihapus = 0 ORDER BY id_penjual ASC") : null;

// ===== Validasi input =====
$periode_valid = ['hari', 'minggu', 'bulan', 'tahun', 'tanggal'];
$periode = $_GET['periode'] ?? 'hari'; // default: harian
if (!is_string($periode) || !in_array($periode, $periode_valid, true)) { $periode = 'hari'; }

$hari_ini = date('Y-m-d');
$bulan_penuh = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

if ($periode === 'hari') {
    $tgl_mulai = $hari_ini;
    $tgl_selesai = $hari_ini;
    $label_periode = "Hari Ini (" . date('d/m/Y') . ")";
} elseif ($periode === 'minggu') {
    $tgl_mulai = date('Y-m-d', strtotime('monday this week'));
    $tgl_selesai = date('Y-m-d', strtotime('sunday this week'));
    $label_periode = "Minggu Ini";
} elseif ($periode === 'bulan') {
    $tgl_mulai = date('Y-m-01');
    $tgl_selesai = date('Y-m-t');
    $label_periode = "Bulan Ini (" . $bulan_penuh[(int)date('n') - 1] . " " . date('Y') . ")";
} elseif ($periode === 'tahun') {
    $tgl_mulai = date('Y-01-01');
    $tgl_selesai = date('Y-12-31');
    $label_periode = "Tahun Ini (" . date('Y') . ")";
} else { // tanggal: rentang bebas pilihan penjual
    $dari   = is_string($_GET['dari']   ?? '') ? ($_GET['dari']   ?? '') : '';
    $sampai = is_string($_GET['sampai'] ?? '') ? ($_GET['sampai'] ?? '') : '';
    $d1 = DateTime::createFromFormat('Y-m-d', $dari);
    $d2 = DateTime::createFromFormat('Y-m-d', $sampai);
    if (!$d1 || $d1->format('Y-m-d') !== $dari)   { $dari = $hari_ini; }
    if (!$d2 || $d2->format('Y-m-d') !== $sampai) { $sampai = $dari; }
    if ($dari > $sampai) { $tmp = $dari; $dari = $sampai; $sampai = $tmp; } // tertukar -> dibalik otomatis

    $tgl_mulai   = $dari;
    $tgl_selesai = $sampai;
    $label_periode = ($tgl_mulai === $tgl_selesai)
        ? "Tanggal " . date('d/m/Y', strtotime($tgl_mulai))
        : date('d/m/Y', strtotime($tgl_mulai)) . " - " . date('d/m/Y', strtotime($tgl_selesai));
}

$jml_hari = (new DateTime($tgl_mulai))->diff(new DateTime($tgl_selesai))->days + 1;

// Batas atas (eksklusif) supaya query memakai indeks: tanggal >= mulai AND tanggal < selesai + 1 hari
$batas_akhir = date('Y-m-d', strtotime($tgl_selesai . ' +1 day'));
$kond   = "tanggal_pesanan >= '$tgl_mulai' AND tanggal_pesanan < '$batas_akhir'";
$kond_p = "p.tanggal_pesanan >= '$tgl_mulai' AND p.tanggal_pesanan < '$batas_akhir'";

$sql_summary = "SELECT SUM(total_harga) as total, COUNT(*) as jml FROM pesanan WHERE $kond{$f_pes}";
$total = $conn->query($sql_summary)->fetch_assoc();

// ===== Data grafik =====
$data_grafik = [];
$tipe_grafik = 'line';
$hari_indo = ['Mon'=>'Sen','Tue'=>'Sel','Wed'=>'Rab','Thu'=>'Kam','Fri'=>'Jum','Sat'=>'Sab','Sun'=>'Min'];
$nama_bulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Ags','Sep','Okt','Nov','Des'];

if ($periode === 'hari') {
    $tipe_grafik = 'bar';
    $sql_grafik = "SELECT HOUR(tanggal_pesanan) as jam, SUM(total_harga) as total FROM pesanan WHERE $kond{$f_pes} GROUP BY HOUR(tanggal_pesanan) ORDER BY jam ASC";
    $grafik = $conn->query($sql_grafik);
    $jam_operasional = [];
    $jam_buka = 16; $jam_tutup = 23; // jam buka 16:00 (4 sore) - ubah di sini jika jam operasional berubah
    for ($i = $jam_buka; $i <= $jam_tutup; $i++) { $jam_operasional[sprintf('%02d:00', $i)] = 0; }
    while($g = $grafik->fetch_assoc()) {
        $label_jam = sprintf('%02d:00', $g['jam']);
        if (isset($jam_operasional[$label_jam])) { $jam_operasional[$label_jam] = (int)$g['total']; }
    }
    foreach ($jam_operasional as $jam => $val) { $data_grafik[] = ['label' => $jam, 'total' => $val]; }

} elseif ($periode === 'minggu') {
    $sql_grafik = "SELECT DATE(tanggal_pesanan) as tgl, SUM(total_harga) as total FROM pesanan WHERE $kond{$f_pes} GROUP BY DATE(tanggal_pesanan) ORDER BY tgl ASC";
    $grafik = $conn->query($sql_grafik);
    $harian = [];
    while($g = $grafik->fetch_assoc()) { $harian[$g['tgl']] = $g['total']; }
    $current = strtotime($tgl_mulai);
    $end = strtotime($tgl_selesai);
    while($current <= $end) {
        $tgl_cek = date('Y-m-d', $current);
        $label = $hari_indo[date('D', $current)];
        $data_grafik[] = ['label' => $label, 'total' => (int)($harian[$tgl_cek] ?? 0)];
        $current = strtotime('+1 day', $current);
    }

} elseif ($periode === 'bulan') {
    $sql_grafik = "SELECT WEEK(tanggal_pesanan, 1) - WEEK(DATE_FORMAT(tanggal_pesanan, '%Y-%m-01'), 1) + 1 as minggu, SUM(total_harga) as total FROM pesanan WHERE $kond{$f_pes} GROUP BY minggu ORDER BY minggu ASC";
    $grafik = $conn->query($sql_grafik);
    $mingguan = [];
    while($g = $grafik->fetch_assoc()) { $mingguan[$g['minggu']] = $g['total']; }
    for ($i = 1; $i <= 5; $i++) { $data_grafik[] = ['label' => 'Minggu ' . $i, 'total' => (int)($mingguan[$i] ?? 0)]; }

} elseif ($periode === 'tahun') {
    $sql_grafik = "SELECT MONTH(tanggal_pesanan) as bln, SUM(total_harga) as total FROM pesanan WHERE $kond{$f_pes} GROUP BY MONTH(tanggal_pesanan) ORDER BY bln ASC";
    $grafik = $conn->query($sql_grafik);
    $bulanan = [];
    while($g = $grafik->fetch_assoc()) { $bulanan[$g['bln']] = $g['total']; }
    for ($i = 1; $i <= 12; $i++) { $data_grafik[] = ['label' => $nama_bulan[$i-1], 'total' => (int)($bulanan[$i] ?? 0)]; }

} else {
    // Rentang tanggal bebas
    $tipe_grafik = 'bar';
    if ($jml_hari <= 31) {
        // rentang pendek: satu batang per hari
        $sql_grafik = "SELECT DATE(tanggal_pesanan) as tgl, SUM(total_harga) as total FROM pesanan WHERE $kond{$f_pes} GROUP BY DATE(tanggal_pesanan) ORDER BY tgl ASC";
        $grafik = $conn->query($sql_grafik);
        $harian = [];
        while($g = $grafik->fetch_assoc()) { $harian[$g['tgl']] = $g['total']; }
        $current = strtotime($tgl_mulai);
        $end = strtotime($tgl_selesai);
        while($current <= $end) {
            $tgl_cek = date('Y-m-d', $current);
            $label = $hari_indo[date('D', $current)] . ' ' . date('d/m', $current);
            $data_grafik[] = ['label' => $label, 'total' => (int)($harian[$tgl_cek] ?? 0)];
            $current = strtotime('+1 day', $current);
        }
    } else {
        // rentang panjang: satu batang per bulan
        $sql_grafik = "SELECT DATE_FORMAT(tanggal_pesanan, '%Y-%m') as ym, SUM(total_harga) as total FROM pesanan WHERE $kond{$f_pes} GROUP BY ym ORDER BY ym ASC";
        $grafik = $conn->query($sql_grafik);
        $bulanan = [];
        while($g = $grafik->fetch_assoc()) { $bulanan[$g['ym']] = $g['total']; }
        $current = strtotime(date('Y-m-01', strtotime($tgl_mulai)));
        $end = strtotime($tgl_selesai);
        while($current <= $end) {
            $ym = date('Y-m', $current);
            $label = $nama_bulan[(int)date('n', $current) - 1] . ' ' . date('Y', $current);
            $data_grafik[] = ['label' => $label, 'total' => (int)($bulanan[$ym] ?? 0)];
            $current = strtotime('+1 month', $current);
        }
    }
}

// ===== Daftar transaksi =====
$maks_transaksi = 100; // jumlah transaksi yang ditampilkan di tabel (Export Excel selalu memuat semuanya)
$sql_transaksi = "SELECT p.*, pm.metode_pembayaran, COALESCE(NULLIF(pj.nama_cabang,''), pj.nama_pengguna) AS nama_kasir FROM pesanan p LEFT JOIN pembayaran pm ON p.id_pesanan = pm.id_pesanan LEFT JOIN penjual pj ON p.id_penjual = pj.id_penjual WHERE $kond_p{$f_p} ORDER BY p.tanggal_pesanan DESC LIMIT $maks_transaksi";
$transaksi = $conn->query($sql_transaksi);

$data_transaksi = [];
$id_daftar = [];
while($row = $transaksi->fetch_assoc()) {
    $data_transaksi[] = $row;
    $id_daftar[] = (int)$row['id_pesanan'];
}

// Detail isian semua transaksi diambil sekaligus (bukan satu query per transaksi)
$detail_per_pesanan = [];
if (!empty($id_daftar)) {
    $in = implode(',', $id_daftar);
    $detail_q = $conn->query("SELECT d.id_pesanan, d.jumlah, d.subtotal, i.nama_isian, i.harga FROM detail_pesanan d JOIN isian i ON d.id_isian = i.id_isian WHERE d.id_pesanan IN ($in)");
    while($d = $detail_q->fetch_assoc()) {
        $detail_per_pesanan[(int)$d['id_pesanan']][] = $d;
    }
}
foreach ($data_transaksi as &$row) {
    $row['detail_items'] = $detail_per_pesanan[(int)$row['id_pesanan']] ?? [];
}
unset($row);

$jml_total_transaksi = (int)($total['jml'] ?? 0);
$total_rupiah = (int)($total['total'] ?? 0);
$rata_transaksi = $jml_total_transaksi > 0 ? (int)round($total_rupiah / $jml_total_transaksi) : 0; // rata-rata nilai per pesanan

// Helper warna status (kelas CSS ada di bagian <style>)
function kelasStatus($status) {
    switch ($status) {
        case 'Antrian':       return 'st-antrian';
        case 'Diproses':      return 'st-proses';
        case 'Selesai':       return 'st-selesai';
        case 'Telah Diambil': return 'st-diambil';
        default:              return 'st-lain';
    }
}

$daftar_tab = ['hari' => 'Hari Ini', 'minggu' => 'Minggu Ini', 'bulan' => 'Bulan Ini', 'tahun' => 'Tahun Ini'];
$nama_akun  = htmlspecialchars($_SESSION['nama_pengguna'] ?? 'Admin');
$peran_akun = (($_SESSION['peran'] ?? '') === 'admin') ? 'Admin' : 'Kasir';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Catatan Penjualan - Seblak 3 Saudara</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Inria+Serif:ital,wght@0,300;0,400;0,700;1,400&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --maroon: #7B1E1E;
            --maroon-dark: #5E1616;
            --maroon-deep: #4A1111;
            --chili: #D94A3D;
            --paper: #F6F2EE;
            --card: #FFFFFF;
            --line: #E9DFD6;
            --soft: #FBF7F3;
            --ink: #1F1A18;
            --muted: #6F6560;
            --green: #3F7A52;
        }
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
        button, input, select { font-family: inherit; }
        .font-display { font-family: 'Fraunces', Georgia, serif; }

        html, body { max-width: 100%; }
        body { overflow-x: clip; background: var(--paper); color: var(--ink); -webkit-font-smoothing: antialiased; }

        :focus-visible { outline: 2px solid var(--chili); outline-offset: 2px; }

        /* ===== Navigasi (sama dengan halaman lain) ===== */
        .sidebar-mobile { height: 100vh; height: 100dvh; overflow-y: auto; }
        .sidebar-mobile, .hdr-mobile { font-family: 'Inria Serif', serif; }

        /* ===== Kartu & kontrol ===== */
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 1.25rem; box-shadow: 0 1px 2px rgba(74, 17, 17, .04); }
        .seg { display: flex; gap: .25rem; padding: .3rem; background: var(--soft); border: 1px solid var(--line); border-radius: .9rem; overflow-x: auto; -ms-overflow-style: none; scrollbar-width: none; }
        .seg::-webkit-scrollbar { display: none; }
        .seg a { flex: 1 0 auto; text-align: center; padding: .55rem 1rem; border-radius: .65rem; font-size: .8125rem; font-weight: 600; color: var(--muted); white-space: nowrap; transition: background .15s, color .15s; }
        .seg a:hover { color: var(--maroon); background: #fff; }
        .seg a.aktif { background: var(--maroon); color: #fff; box-shadow: 0 2px 6px rgba(123, 30, 30, .3); }

        .field { border: 1px solid var(--line); background: var(--soft); border-radius: .65rem; padding: .5rem .65rem; font-size: .8125rem; color: var(--ink); min-width: 0; }
        .field:focus { outline: none; border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(123, 30, 30, .12); }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; border-radius: .75rem; font-weight: 700; font-size: .8125rem; padding: .6rem 1.1rem; transition: background .15s, transform .1s; cursor: pointer; }
        .btn:active { transform: scale(.98); }
        .btn-maroon { background: var(--maroon); color: #fff; }
        .btn-maroon:hover { background: var(--maroon-dark); }
        .btn-green { background: var(--green); color: #fff; }
        .btn-green:hover { background: #326243; }

        /* ===== Ringkasan (hero) ===== */
        .hero { position: relative; overflow: hidden; border-radius: 1.5rem; color: #fff; background: radial-gradient(120% 140% at 0% 0%, #8E2626 0%, var(--maroon) 45%, var(--maroon-deep) 100%); }
        .hero-steam { position: absolute; right: -10px; top: -10px; width: 220px; height: 220px; opacity: .09; pointer-events: none; }
        .hero-split { border-top: 1px solid rgba(255,255,255,.18); }
        @media (min-width: 768px) { .hero-split { border-top: 0; border-left: 1px solid rgba(255,255,255,.18); } }

        /* ===== Grafik ===== */
        .grafik-container { position: relative; width: 100%; min-width: 0; height: 280px; }
        .grafik-container canvas { max-width: 100% !important; }
        @media (min-width: 768px) { .grafik-container { height: 320px; } }

        /* ===== Status ===== */
        .pill { display: inline-flex; align-items: center; gap: .4rem; padding: .25rem .65rem; border-radius: 999px; font-size: .6875rem; font-weight: 700; white-space: nowrap; }
        .pill::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .st-antrian { background: #FDE8E6; color: #B42318; }
        .st-proses  { background: #FFF0DB; color: #B45309; }
        .st-selesai { background: #E3F4E8; color: #2F7A4A; }
        .st-diambil { background: #E4EEFB; color: #2F5FA8; }
        .st-lain    { background: #EEE9E5; color: #5B524D; }

        /* ===== Tabel ===== */
        .tabel th { padding: .8rem 1.25rem; text-align: left; font-size: .75rem; font-weight: 700; color: var(--muted); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .tabel td { padding: .85rem 1.25rem; border-bottom: 1px solid #F1E9E2; vertical-align: middle; }
        .tabel tbody tr:last-child td { border-bottom: 0; }
        .tabel tbody tr:hover td { background: #FDF9F5; }
        .no-antrean { display: inline-block; min-width: 2.75rem; text-align: center; padding: .2rem .55rem; border-radius: .5rem; background: rgba(123, 30, 30, .08); color: var(--maroon); font-weight: 800; font-size: .75rem; }
        .btn-nota { display: inline-flex; align-items: center; gap: .4rem; padding: .4rem .8rem; border-radius: .6rem; border: 1px solid var(--line); background: #fff; color: var(--maroon); font-size: .75rem; font-weight: 700; transition: background .15s, border-color .15s; }
        .btn-nota:hover { background: var(--maroon); border-color: var(--maroon); color: #fff; }

        /* ===== Modal nota (tampilan struk) ===== */
        #modalNota { transition: opacity .18s; }
        #modalNota.tampil { opacity: 1; }
        #modalNota .struk { transform: translateY(10px) scale(.97); transition: transform .2s ease; }
        #modalNota.tampil .struk { transform: none; }
        .garis-putus { border-top: 2px dashed var(--line); }

        @media (prefers-reduced-motion: reduce) {
            * { transition: none !important; animation: none !important; }
        }
    </style>
    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>
<body class="min-h-screen">

<!-- HEADER MOBILE -->
<header class="hdr-mobile md:hidden sticky top-0 z-50 bg-[#7B1E1E] text-white px-4 py-3 flex items-center justify-between shadow-md w-full">
    <button onclick="bukaSidebarMobile()" class="w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center"><i class="fa-solid fa-bars"></i></button>
    <div class="text-center"><p class="text-xs opacity-80 leading-none">Laporan</p><p class="font-bold text-sm leading-tight">Seblak 3 Saudara</p></div>
    <div class="w-10 h-10"></div>
</header>
<div id="overlaySidebarMobile" onclick="tutupSidebarMobile()" class="hidden fixed inset-0 bg-black/50 z-40 md:hidden"></div>

<div class="flex min-h-screen w-full">
    <!-- SIDEBAR -->
    <aside id="sidebarAsli" class="sidebar-mobile w-56 bg-[#7B1E1E] text-white flex flex-col p-4 fixed top-0 left-0 z-50 -translate-x-full md:translate-x-0 transition-transform duration-300">
        <div class="flex flex-col items-center mb-8">
            <svg width="50" height="50" viewBox="0 0 100 100" fill="none">
                <path d="M15 45 H85 C85 65 70 80 50 80 C30 80 15 65 15 45 Z" stroke="white" stroke-width="3" fill="none"/>
                <path d="M50 20 C50 15 48 12 50 8" stroke="white" stroke-width="3" stroke-linecap="round"/>
                <path d="M38 22 C38 17 36 14 38 10" stroke="white" stroke-width="3" stroke-linecap="round"/>
                <path d="M62 22 C62 17 60 14 62 10" stroke="white" stroke-width="3" stroke-linecap="round"/>
                <ellipse cx="50" cy="45" rx="35" ry="5" stroke="white" stroke-width="3" fill="none"/>
            </svg>
            <h2 class="text-lg font-bold mt-2">Seblak</h2><p class="text-sm">3 Saudara</p>
        </div>
        <nav class="space-y-2 text-sm flex-1 min-h-0">
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2 rounded hover:bg-[#5E1616]"><i class="fa-solid fa-cash-register w-4"></i> Kasir</a>
            <a href="antrian.php" class="flex items-center justify-between px-3 py-2 rounded hover:bg-[#5E1616]"><span class="flex items-center gap-3"><i class="fa-solid fa-list w-4"></i> Antrean</span><?php if ($total_antrian > 0): ?><span class="bg-[#C94F4F] text-white text-xs px-2 rounded-full"><?= $total_antrian ?></span><?php endif; ?></a>
            <a href="laporan.php" class="flex items-center gap-3 px-3 py-2 rounded bg-[#5E1616] font-bold"><i class="fa-solid fa-chart-line w-4"></i> Catatan Penjualan</a>
            <a href="kelola_isian.php" class="flex items-center gap-3 px-3 py-2 rounded hover:bg-[#5E1616]"><i class="fa-solid fa-bowl-food w-4"></i> Kelola Isian</a>
<?php if (($_SESSION['peran'] ?? '') === 'admin'): ?>
            <a href="kelola_akun.php" class="flex items-center gap-3 px-3 py-2 rounded hover:bg-[#5E1616]"><i class="fa-solid fa-users-gear w-4"></i> Kelola Akun</a>
<?php endif; ?>
        </nav>
        <div class="mt-4 pt-4 border-t border-white/20 shrink-0 pb-4">
            <div class="flex items-center gap-3 px-3 py-2 mb-2"><div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center"><i class="fa-solid fa-user text-sm"></i></div><div class="text-sm"><p class="font-bold leading-tight"><?= $nama_akun ?></p><p class="text-[10px] text-white/70 leading-tight"><?= $peran_akun ?></p></div></div>
            <a href="logout.php" class="flex items-center gap-3 px-3 py-2 rounded bg-[#5E1616] text-sm font-semibold hover:bg-[#4A1111] transition"><i class="fa-solid fa-arrow-right-from-bracket w-4"></i> Logout</a>
        </div>
    </aside>

    <!-- KONTEN UTAMA -->
    <main class="flex-1 min-w-0 ml-0 md:ml-56 pb-8">
        <div class="px-4 md:px-8 pt-5 md:pt-8 space-y-4 md:space-y-5 max-w-[1200px]">

            <!-- JUDUL + EXPORT -->
            <div class="flex items-start md:items-center justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="font-display text-2xl md:text-3xl font-bold leading-tight">Catatan Penjualan</h1>
                    <p class="text-xs md:text-sm mt-1" style="color:var(--muted)"><?= $saya_admin ? 'Pendapatan dan riwayat transaksi semua cabang.' : 'Pendapatan dan riwayat transaksi akun ' . $nama_akun . '.' ?></p>
                </div>
                <a href="export_excel.php?tgl_mulai=<?= $tgl_mulai ?>&tgl_selesai=<?= $tgl_selesai ?><?= $qs_kasir ?>" class="btn btn-green shrink-0"><i class="fa-solid fa-file-excel"></i><span class="hidden sm:inline">Export Excel</span><span class="sm:hidden">Excel</span></a>
            </div>

            <!-- PANEL FILTER: periode, rentang tanggal, cabang -->
            <section class="card p-3 md:p-4 space-y-3">
                <div class="flex flex-col lg:flex-row lg:items-center gap-3">
                    <div class="seg min-w-0 lg:flex-1">
                        <?php foreach ($daftar_tab as $kunci => $nama): ?>
                        <a href="?periode=<?= $kunci ?><?= $qs_kasir ?>" class="<?= $periode === $kunci ? 'aktif' : '' ?>"><?= $nama ?></a>
                        <?php endforeach; ?>
                    </div>

                    <form method="GET" class="flex flex-wrap items-center gap-2 p-1.5 rounded-xl border <?= $periode === 'tanggal' ? 'border-[#7B1E1E] bg-[#FBF1EE]' : 'border-[#E9DFD6]' ?>">
                        <input type="hidden" name="periode" value="tanggal">
                        <?php if ($pilih_kasir !== ''): ?><input type="hidden" name="kasir" value="<?= htmlspecialchars($pilih_kasir) ?>"><?php endif; ?>
                        <i class="fa-regular fa-calendar-days text-sm pl-1.5" style="color:var(--maroon)"></i>
                        <input type="date" name="dari" required value="<?= $tgl_mulai ?>" aria-label="Dari tanggal" class="field">
                        <span class="text-xs" style="color:var(--muted)">sampai</span>
                        <input type="date" name="sampai" required value="<?= $tgl_selesai ?>" aria-label="Sampai tanggal" class="field">
                        <button type="submit" class="btn btn-maroon">Tampilkan</button>
                    </form>
                </div>

                <?php if ($saya_admin): ?>
                <form method="GET" class="flex items-center gap-3 pt-3 border-t" style="border-color:var(--line)">
                    <input type="hidden" name="periode" value="<?= htmlspecialchars($periode) ?>">
                    <?php if ($periode === 'tanggal'): ?>
                    <input type="hidden" name="dari" value="<?= $tgl_mulai ?>">
                    <input type="hidden" name="sampai" value="<?= $tgl_selesai ?>">
                    <?php endif; ?>
                    <label for="filterKasir" class="text-xs md:text-sm font-semibold shrink-0" style="color:var(--muted)"><i class="fa-solid fa-store mr-1.5"></i>Cabang</label>
                    <select id="filterKasir" name="kasir" onchange="this.form.submit()" class="field flex-1 md:flex-none md:w-80 py-2">
                        <option value="">Semua cabang</option>
                        <?php while ($k = $daftar_kasir->fetch_assoc()): ?>
                        <option value="<?= (int)$k['id_penjual'] ?>" <?= $pilih_kasir === (string)$k['id_penjual'] ? 'selected' : '' ?>><?= htmlspecialchars(($k['nama_cabang'] ?? '') !== '' ? $k['nama_cabang'] . ' (' . $k['nama_pengguna'] . ')' : $k['nama_pengguna']) ?><?= $k['peran'] === 'admin' ? ' - Admin' : '' ?></option>
                        <?php endwhile; ?>
                    </select>
                </form>
                <?php endif; ?>
            </section>

            <!-- RINGKASAN -->
            <section class="hero">
                <svg class="hero-steam" viewBox="0 0 100 100" fill="none" aria-hidden="true">
                    <path d="M15 45 H85 C85 65 70 80 50 80 C30 80 15 65 15 45 Z" stroke="white" stroke-width="3"/>
                    <path d="M50 20 C50 15 48 12 50 8" stroke="white" stroke-width="3" stroke-linecap="round"/>
                    <path d="M38 22 C38 17 36 14 38 10" stroke="white" stroke-width="3" stroke-linecap="round"/>
                    <path d="M62 22 C62 17 60 14 62 10" stroke="white" stroke-width="3" stroke-linecap="round"/>
                    <ellipse cx="50" cy="45" rx="35" ry="5" stroke="white" stroke-width="3"/>
                </svg>
                <div class="relative grid grid-cols-1 md:grid-cols-[1.6fr_1fr]">
                    <div class="p-5 md:p-8 min-w-0">
                        <p class="text-xs md:text-sm text-white/75 font-medium">Total penjualan &middot; <?= $label_periode ?></p>
                        <p class="font-display font-bold mt-2 leading-none break-words" style="font-size:clamp(2rem, 6vw, 3.5rem)"><span class="text-white/70 text-[0.5em] mr-1.5 align-baseline">Rp</span><?= number_format($total_rupiah, 0, ',', '.') ?></p>
                    </div>
                    <div class="hero-split grid grid-cols-2 md:grid-cols-1">
                        <div class="p-5 md:px-8 md:py-5 md:border-b md:border-white/15">
                            <p class="text-xs text-white/75 font-medium">Jumlah transaksi</p>
                            <p class="font-display text-2xl md:text-3xl font-bold mt-1"><?= number_format($jml_total_transaksi, 0, ',', '.') ?> <span class="text-sm font-sans font-medium text-white/70">pesanan</span></p>
                        </div>
                        <div class="p-5 md:px-8 md:py-5 border-l border-white/15 md:border-l-0">
                            <p class="text-xs text-white/75 font-medium">Rata-rata per pesanan</p>
                            <p class="font-display text-2xl md:text-3xl font-bold mt-1"><span class="text-sm font-sans font-medium text-white/70">Rp</span> <?= number_format($rata_transaksi, 0, ',', '.') ?></p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- GRAFIK -->
            <section class="card p-4 md:p-6 min-w-0">
                <h2 class="font-bold text-base md:text-lg">Grafik penjualan</h2>
                <p class="text-xs md:text-sm mb-4" style="color:var(--muted)"><?= $label_periode ?></p>
                <div class="grafik-container"><canvas id="grafikChart"></canvas></div>
            </section>

            <!-- TRANSAKSI -->
            <section class="card overflow-hidden min-w-0">
                <div class="p-4 md:p-6 border-b" style="border-color:var(--line)">
                    <h2 class="font-bold text-base md:text-lg">Riwayat transaksi</h2>
                    <p class="text-xs md:text-sm" style="color:var(--muted)"><?= $label_periode ?></p>
                    <?php if ($jml_total_transaksi > $maks_transaksi): ?>
                    <p class="text-xs mt-2 inline-flex items-center gap-2 px-3 py-1.5 rounded-lg" style="background:#FFF4DE;color:#8A5A0B"><i class="fa-solid fa-circle-info"></i> Menampilkan <?= $maks_transaksi ?> transaksi terbaru dari <?= $jml_total_transaksi ?>. Gunakan Export Excel untuk data lengkap.</p>
                    <?php endif; ?>
                </div>

                <!-- MOBILE: KARTU -->
                <div class="block md:hidden">
                    <?php if (empty($data_transaksi)): ?>
                        <div class="p-10 text-center">
                            <i class="fa-solid fa-receipt text-3xl mb-3" style="color:var(--line)"></i>
                            <p class="text-sm font-semibold">Belum ada transaksi</p>
                            <p class="text-xs mt-1" style="color:var(--muted)">Coba pilih periode atau tanggal lain.</p>
                        </div>
                    <?php else: foreach($data_transaksi as $r): ?>
                    <div class="p-4 border-b last:border-b-0" style="border-color:#F1E9E2">
                        <div class="flex justify-between items-center gap-2">
                            <span class="no-antrean">#<?= str_pad($r['nomor_antrean'] ?? $r['id_pesanan'], 2, '0', STR_PAD_LEFT) ?></span>
                            <span class="text-[11px]" style="color:var(--muted)"><?= date('d/m H:i', strtotime($r['tanggal_pesanan'])) ?></span>
                        </div>
                        <div class="flex justify-between items-start gap-3 mt-3">
                            <div class="min-w-0">
                                <p class="text-sm font-bold break-words"><?= htmlspecialchars($r['nama_pembeli']) ?></p>
                                <?php if ($saya_admin): ?><p class="text-[11px] mt-0.5" style="color:var(--muted)"><i class="fa-solid fa-store mr-1"></i><?= htmlspecialchars($r['nama_kasir'] ?? 'Tanpa cabang') ?></p><?php endif; ?>
                            </div>
                            <p class="font-bold text-sm shrink-0" style="color:var(--maroon)">Rp <?= number_format($r['total_harga'], 0, ',', '.') ?></p>
                        </div>
                        <div class="flex justify-between items-center mt-3">
                            <span class="pill <?= kelasStatus($r['status_pesanan']) ?>"><?= htmlspecialchars($r['status_pesanan']) ?></span>
                            <button onclick="bukaNota(<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>)" class="btn-nota"><i class="fa-solid fa-receipt"></i> Lihat nota</button>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>
                </div>

                <!-- DESKTOP: TABEL -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="tabel w-full text-sm">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Pembeli</th>
                                <?php if ($saya_admin): ?><th>Cabang</th><?php endif; ?>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Waktu</th>
                                <th class="!text-center">Nota</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($data_transaksi)): ?>
                            <tr><td colspan="<?= $saya_admin ? 7 : 6 ?>" class="!py-14 text-center">
                                <i class="fa-solid fa-receipt text-3xl mb-3 block" style="color:var(--line)"></i>
                                <p class="text-sm font-semibold">Belum ada transaksi</p>
                                <p class="text-xs mt-1" style="color:var(--muted)">Coba pilih periode atau tanggal lain.</p>
                            </td></tr>
                            <?php else: foreach($data_transaksi as $r): ?>
                            <tr>
                                <td><span class="no-antrean">#<?= str_pad($r['nomor_antrean'] ?? $r['id_pesanan'], 2, '0', STR_PAD_LEFT) ?></span></td>
                                <td class="font-semibold"><?= htmlspecialchars($r['nama_pembeli']) ?></td>
                                <?php if ($saya_admin): ?><td class="text-xs" style="color:var(--muted)"><?= htmlspecialchars($r['nama_kasir'] ?? 'Tanpa cabang') ?></td><?php endif; ?>
                                <td class="font-bold whitespace-nowrap" style="color:var(--maroon)">Rp <?= number_format($r['total_harga'], 0, ',', '.') ?></td>
                                <td><span class="pill <?= kelasStatus($r['status_pesanan']) ?>"><?= htmlspecialchars($r['status_pesanan']) ?></span></td>
                                <td class="text-xs whitespace-nowrap" style="color:var(--muted)"><?= date('d/m/Y H:i', strtotime($r['tanggal_pesanan'])) ?></td>
                                <td class="text-center"><button onclick="bukaNota(<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>)" class="btn-nota"><i class="fa-solid fa-receipt"></i> Lihat</button></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>

<!-- MODAL NOTA -->
<div id="modalNota" class="hidden opacity-0 fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[80] p-4" onclick="if(event.target===this)tutupNota()" role="dialog" aria-modal="true" aria-labelledby="judulNota">
    <div class="struk bg-white rounded-3xl w-full max-w-sm shadow-2xl max-h-[90vh] overflow-y-auto">
        <div class="px-6 pt-6 pb-4 text-center">
            <div class="w-14 h-14 rounded-2xl flex items-center justify-center mx-auto mb-3" style="background:rgba(123,30,30,.08)"><i class="fa-solid fa-receipt text-2xl" style="color:var(--maroon)"></i></div>
            <h3 id="judulNota" class="font-display font-bold text-xl">Nota Pesanan</h3>
            <p class="text-xs mt-1" style="color:var(--muted)">Seblak 3 Saudara &middot; Terima kasih telah memesan</p>
        </div>

        <div class="px-6 text-sm">
            <div class="garis-putus"></div>
            <dl class="py-3 space-y-2">
                <div class="flex justify-between gap-3"><dt style="color:var(--muted)">Nomor antrean</dt><dd class="font-bold" style="color:var(--maroon)" id="notaId">#00</dd></div>
                <div class="flex justify-between gap-3"><dt style="color:var(--muted)">Pembeli</dt><dd class="font-semibold text-right break-words" id="notaNama">-</dd></div>
                <div class="flex justify-between gap-3"><dt style="color:var(--muted)">Tanggal</dt><dd class="font-semibold text-right" id="notaTgl">-</dd></div>
                <div class="flex justify-between gap-3"><dt class="shrink-0" style="color:var(--muted)">Level / Kuah / Sajian</dt><dd class="font-semibold text-right" id="notaDetail">-</dd></div>
            </dl>
            <div class="garis-putus"></div>
            <div class="py-3">
                <p class="text-xs font-bold mb-2" style="color:var(--muted)">Rincian pesanan</p>
                <div id="notaItems" class="space-y-2.5"></div>
            </div>
            <div class="garis-putus"></div>
            <div class="py-4 flex justify-between items-center">
                <span class="font-bold">Total bayar</span>
                <span class="font-display font-bold text-2xl" style="color:var(--chili)" id="notaTotal">Rp 0</span>
            </div>
            <div class="flex justify-between items-center pb-5 text-xs">
                <span style="color:var(--muted)">Metode: <span id="notaMetode" class="font-bold" style="color:var(--ink)">-</span></span>
                <span id="notaStatus" class="pill st-lain">-</span>
            </div>
        </div>

        <div class="px-6 pb-6">
            <button onclick="tutupNota()" class="btn btn-maroon w-full !py-3 !text-sm">Tutup</button>
        </div>
    </div>
</div>

<script>
    function bukaSidebarMobile() {
        document.getElementById('sidebarAsli').classList.remove('-translate-x-full');
        document.getElementById('overlaySidebarMobile').classList.remove('hidden');
    }
    function tutupSidebarMobile() {
        document.getElementById('sidebarAsli').classList.add('-translate-x-full');
        document.getElementById('overlaySidebarMobile').classList.add('hidden');
    }

    // Mencegah teks dari database disisipkan sebagai HTML di nota
    function esc(t) {
        return String(t).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];
        });
    }

    const kelasStatusJs = {
        'Antrian': 'st-antrian', 'Diproses': 'st-proses',
        'Selesai': 'st-selesai', 'Telah Diambil': 'st-diambil'
    };

    function bukaNota(data) {
        document.getElementById('notaId').innerText = '#' + String(data.nomor_antrean || data.id_pesanan).padStart(2, '0');
        document.getElementById('notaNama').innerText = data.nama_pembeli;
        document.getElementById('notaTgl').innerText = new Date(data.tanggal_pesanan.replace(' ', 'T')).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        document.getElementById('notaDetail').innerText = `Lvl ${data.level_pedas} · ${data.jenis_kuah} · ${data.jenis_penyajian}`;
        document.getElementById('notaTotal').innerText = 'Rp ' + parseInt(data.total_harga).toLocaleString('id-ID');
        document.getElementById('notaMetode').innerText = data.metode_pembayaran || 'Tunai';

        const st = document.getElementById('notaStatus');
        st.innerText = data.status_pesanan;
        st.className = 'pill ' + (kelasStatusJs[data.status_pesanan] || 'st-lain');

        let htmlItems = '';
        if (data.detail_items && data.detail_items.length > 0) {
            data.detail_items.forEach(item => {
                htmlItems += `<div class="flex justify-between items-start gap-3"><div class="min-w-0"><p class="font-semibold break-words">${esc(item.nama_isian)}</p><p class="text-[11px]" style="color:var(--muted)">${item.jumlah} x Rp ${parseInt(item.harga).toLocaleString('id-ID')}</p></div><span class="font-bold shrink-0" style="color:var(--maroon)">Rp ${parseInt(item.subtotal).toLocaleString('id-ID')}</span></div>`;
            });
        } else {
            htmlItems = '<p class="text-xs italic" style="color:var(--muted)">Rincian tidak ditemukan.</p>';
        }
        document.getElementById('notaItems').innerHTML = htmlItems;

        const m = document.getElementById('modalNota');
        m.classList.remove('hidden');
        requestAnimationFrame(() => m.classList.add('tampil'));
        m.classList.remove('opacity-0');
    }
    function tutupNota() {
        const m = document.getElementById('modalNota');
        m.classList.remove('tampil');
        m.classList.add('opacity-0', 'hidden');
    }
    document.addEventListener('keydown', e => { if (e.key === 'Escape') tutupNota(); });

    // ===== GRAFIK =====
    const ctx = document.getElementById('grafikChart');
    const tipeGrafik = '<?= $tipe_grafik ?>';
    const rp = v => 'Rp ' + Number(v).toLocaleString('id-ID');

    Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
    Chart.defaults.color = '#6F6560';

    new Chart(ctx, {
        type: tipeGrafik,
        data: {
            labels: <?= json_encode(array_column($data_grafik, 'label')) ?>,
            datasets: [{
                label: 'Penjualan',
                data: <?= json_encode(array_column($data_grafik, 'total')) ?>,
                borderColor: '#7B1E1E',
                backgroundColor: function (c) {
                    if (tipeGrafik === 'bar') return '#7B1E1E';
                    const a = c.chart.chartArea;
                    if (!a) return 'rgba(123,30,30,0.1)';
                    const g = c.chart.ctx.createLinearGradient(0, a.top, 0, a.bottom);
                    g.addColorStop(0, 'rgba(123,30,30,0.28)');
                    g.addColorStop(1, 'rgba(123,30,30,0)');
                    return g;
                },
                borderWidth: tipeGrafik === 'bar' ? 0 : 3,
                pointBackgroundColor: '#fff',
                pointBorderColor: '#7B1E1E',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                tension: 0.35,
                fill: tipeGrafik === 'line',
                borderRadius: tipeGrafik === 'bar' ? 8 : 0,
                borderSkipped: false,
                hoverBackgroundColor: '#D94A3D',
                maxBarThickness: 44
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#2B1414',
                    padding: 10,
                    cornerRadius: 10,
                    displayColors: false,
                    titleFont: { weight: '600' },
                    bodyFont: { weight: '700', size: 13 },
                    callbacks: { label: c => rp(c.parsed.y) }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: '#F0E8E1' },
                    ticks: {
                        maxTicksLimit: 6,
                        callback: function(value) {
                            if (value === 0) return '0';
                            let valInRb = value / 1000;
                            return Number.isInteger(valInRb) ? valInRb + 'rb' : value.toLocaleString('id-ID');
                        }
                    }
                },
                x: { grid: { display: false }, border: { color: '#E9DFD6' } }
            }
        }
    });
</script>
</body>
</html>