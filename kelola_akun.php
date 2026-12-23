<?php
require 'config/database.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require 'config/akses.php';
if (!isset($_SESSION['id_penjual'])) { header("Location: index.php"); exit; }
// Hanya akun utama (admin/pemilik) yang boleh mengelola akun. Dicek ke database, bukan hanya sesi.
$q_peran = $conn->prepare("SELECT peran FROM penjual WHERE id_penjual = ?");
$q_peran->bind_param("i", $_SESSION['id_penjual']);
$q_peran->execute();
$peran_saya = $q_peran->get_result()->fetch_assoc()['peran'] ?? '';
$q_peran->close();
$_SESSION['peran'] = $peran_saya;
if ($peran_saya !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

// Notifikasi hanya menghitung antrean cabang akun ini (sama dengan halaman Antrean).
$total_antrian = $conn->query("SELECT COUNT(*) AS total FROM pesanan WHERE LOWER(TRIM(status_pesanan)) IN ('antrian', 'menunggu') AND id_penjual = " . (int)akun_saya($conn)['id_penjual'])->fetch_assoc()['total'];

// Token CSRF sederhana
if (empty($_SESSION['csrf_akun'])) { $_SESSION['csrf_akun'] = bin2hex(random_bytes(16)); }
$csrf = $_SESSION['csrf_akun'];

$pesan = $_SESSION['flash_akun']['pesan'] ?? '';
$tipe  = $_SESSION['flash_akun']['tipe'] ?? 'sukses';
unset($_SESSION['flash_akun']);

function flash_akun($pesan, $tipe = 'sukses') {
    $_SESSION['flash_akun'] = ['pesan' => $pesan, 'tipe' => $tipe];
    header("Location: kelola_akun.php");
    exit;
}

const MIN_SANDI = 6;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        flash_akun('Sesi tidak valid, silakan coba lagi.', 'error');
    }

    // ===== TAMBAH AKUN =====
    if (isset($_POST['tambah_akun'])) {
        $username = trim($_POST['nama_pengguna'] ?? '');
        $sandi    = $_POST['kata_sandi'] ?? '';
        $konfirm  = $_POST['konfirmasi_sandi'] ?? '';
        $peran    = 'kasir'; // akun baru selalu kasir; hanya akun utama yang admin
        $cabang   = trim($_POST['nama_cabang'] ?? '');
        if (mb_strlen($cabang) > 100) { flash_akun('Nama cabang maksimal 100 karakter.', 'error'); }
        $cabang   = ($cabang === '') ? null : $cabang;

        if ($username === '' || $sandi === '') {
            flash_akun('Nama pengguna dan kata sandi wajib diisi.', 'error');
        }
        if (mb_strlen($username) > 100) {
            flash_akun('Nama pengguna maksimal 100 karakter.', 'error');
        }
        if (strlen($sandi) < MIN_SANDI) {
            flash_akun('Kata sandi minimal ' . MIN_SANDI . ' karakter.', 'error');
        }
        if ($sandi !== $konfirm) {
            flash_akun('Konfirmasi kata sandi tidak cocok.', 'error');
        }

        $cek = $conn->prepare("SELECT id_penjual FROM penjual WHERE nama_pengguna = ?");
        $cek->bind_param("s", $username);
        $cek->execute();
        if ($cek->get_result()->num_rows > 0) {
            flash_akun('Nama pengguna "' . $username . '" sudah dipakai.', 'error');
        }
        $cek->close();

        $hash = password_hash($sandi, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO penjual (nama_pengguna, kata_sandi, peran, nama_cabang) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $username, $hash, $peran, $cabang);
        $stmt->execute();
        flash_akun('Akun "' . $username . '" (' . $peran . ') berhasil ditambahkan.');
    }

    // ===== UBAH USERNAME / SANDI =====
    if (isset($_POST['ubah_akun'])) {
        $id       = (int)($_POST['id_penjual'] ?? 0);
        $username = trim($_POST['nama_pengguna'] ?? '');
        $sandi    = $_POST['kata_sandi'] ?? '';
        $konfirm  = $_POST['konfirmasi_sandi'] ?? '';

        if ($id <= 0 || $username === '') {
            flash_akun('Nama pengguna wajib diisi.', 'error');
        }
        if (mb_strlen($username) > 100) {
            flash_akun('Nama pengguna maksimal 100 karakter.', 'error');
        }

        $cek = $conn->prepare("SELECT peran FROM penjual WHERE id_penjual = ?");
        $cek->bind_param("i", $id);
        $cek->execute();
        $lama = $cek->get_result()->fetch_assoc();
        if (!$lama) {
            flash_akun('Akun tidak ditemukan.', 'error');
        }
        $cek->close();

        $peran = $lama['peran']; // peran tidak bisa diubah dari sini
        $cabang = trim($_POST['nama_cabang'] ?? '');
        if (mb_strlen($cabang) > 100) { flash_akun('Nama cabang maksimal 100 karakter.', 'error'); }
        $cabang = ($cabang === '') ? null : $cabang;

        $cek = $conn->prepare("SELECT id_penjual FROM penjual WHERE nama_pengguna = ? AND id_penjual <> ?");
        $cek->bind_param("si", $username, $id);
        $cek->execute();
        if ($cek->get_result()->num_rows > 0) {
            flash_akun('Nama pengguna "' . $username . '" sudah dipakai akun lain.', 'error');
        }
        $cek->close();

        if ($sandi !== '') {
            if (strlen($sandi) < MIN_SANDI) {
                flash_akun('Kata sandi baru minimal ' . MIN_SANDI . ' karakter.', 'error');
            }
            if ($sandi !== $konfirm) {
                flash_akun('Konfirmasi kata sandi tidak cocok.', 'error');
            }
            $hash = password_hash($sandi, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE penjual SET nama_pengguna = ?, kata_sandi = ?, peran = ?, nama_cabang = ? WHERE id_penjual = ?");
            $stmt->bind_param("ssssi", $username, $hash, $peran, $cabang, $id);
        } else {
            $stmt = $conn->prepare("UPDATE penjual SET nama_pengguna = ?, peran = ?, nama_cabang = ? WHERE id_penjual = ?");
            $stmt->bind_param("sssi", $username, $peran, $cabang, $id);
        }
        $stmt->execute();

        // Kalau yang diubah akun yang sedang dipakai, perbarui nama di sesi
        if ($id === (int)$_SESSION['id_penjual']) {
            $_SESSION['nama_pengguna'] = $username;
        }
        flash_akun('Akun "' . $username . '" berhasil diperbarui.' . ($sandi !== '' ? ' Kata sandi sudah diganti.' : ''));
    }

    // ===== HAPUS AKUN =====
    if (isset($_POST['hapus_akun'])) {
        $id = (int)($_POST['id_penjual'] ?? 0);

        if ($id <= 0) {
            flash_akun('Akun yang dipilih tidak valid.', 'error');
        }

        // Admin tidak boleh menghapus akun yang sedang digunakan.
        if ($id === (int)$_SESSION['id_penjual']) {
            flash_akun('Akun yang sedang digunakan tidak dapat dihapus.', 'error');
        }

        $cek = $conn->prepare("SELECT nama_pengguna, peran FROM penjual WHERE id_penjual = ?");
        $cek->bind_param("i", $id);
        $cek->execute();
        $target = $cek->get_result()->fetch_assoc();
        $cek->close();

        if (!$target) {
            flash_akun('Akun tidak ditemukan.', 'error');
        }

        // Pastikan sistem tetap memiliki minimal satu akun admin.
        if ($target['peran'] === 'admin') {
            $jumlah_admin = (int)$conn->query("SELECT COUNT(*) AS total FROM penjual WHERE peran = 'admin' AND dihapus = 0")->fetch_assoc()['total'];
            if ($jumlah_admin <= 1) {
                flash_akun('Akun admin terakhir tidak dapat dihapus.', 'error');
            }
        }

        // "Hapus" = nonaktifkan akun (soft delete). Riwayat transaksi tetap utuh.
        // Nama pengguna diberi penanda agar nama lama bisa dipakai lagi, dan kata sandi dikosongkan agar tidak bisa login.
        $hapus = $conn->prepare("UPDATE penjual SET dihapus = 1, kata_sandi = '!', nama_pengguna = CONCAT(LEFT(nama_pengguna, 70), ' [dihapus-', id_penjual, ']') WHERE id_penjual = ?");
        $hapus->bind_param("i", $id);
        $hapus->execute();
        $hapus->close();

        flash_akun('Akun "' . $target['nama_pengguna'] . '" berhasil dihapus. Riwayat penjualannya tetap tersimpan.');
    }
}

$akun = $conn->query("SELECT id_penjual, nama_pengguna, nama_cabang, peran FROM penjual WHERE dihapus = 0 ORDER BY id_penjual ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Kelola Akun - Seblak 3 Saudara</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:ital,wght@0,300;0,400;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { font-family: 'Inria Serif', serif; }
    </style>
    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>
<body class="bg-[#F5F0E8] min-h-screen">

<!-- NAVBAR MOBILE -->
<header class="md:hidden sticky top-0 z-40 bg-[#7B1E1E] text-white px-4 py-3 flex items-center justify-between shadow-md">
    <button onclick="bukaSidebarMobile()" class="w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center">
        <i class="fa-solid fa-bars"></i>
    </button>
    <div class="text-center">
        <p class="text-xs opacity-80 leading-none">Akun</p>
        <p class="font-bold text-sm leading-tight">Seblak 3 Saudara</p>
    </div>
    <div class="w-10 h-10"></div>
</header>

<div id="overlaySidebarMobile" onclick="tutupSidebarMobile()" class="hidden fixed inset-0 bg-black/50 z-40 md:hidden"></div>

<div class="flex min-h-screen">

    <!-- SIDEBAR -->
    <aside id="sidebarAsli" class="w-56 bg-[#7B1E1E] text-white flex flex-col p-4 fixed inset-y-0 left-0 z-50 -translate-x-full md:translate-x-0 transition-transform duration-300">
        <div class="flex flex-col items-center mb-4 md:mb-8 shrink-0">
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

        <nav class="space-y-2 text-sm flex-1 min-h-0 overflow-y-auto">
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2 rounded hover:bg-[#5E1616]"><i class="fa-solid fa-cash-register w-4"></i> Kasir</a>
            <a href="antrian.php" class="flex items-center justify-between px-3 py-2 rounded hover:bg-[#5E1616]">
                <span class="flex items-center gap-3"><i class="fa-solid fa-list w-4"></i> Antrean</span>
                <?php if ($total_antrian > 0): ?><span class="bg-[#C94F4F] text-white text-xs px-2 rounded-full"><?= $total_antrian ?></span><?php endif; ?>
            </a>
            <a href="laporan.php" class="flex items-center gap-3 px-3 py-2 rounded hover:bg-[#5E1616]"><i class="fa-solid fa-chart-line w-4"></i> Catatan Penjualan</a>
            <a href="kelola_isian.php" class="flex items-center gap-3 px-3 py-2 rounded hover:bg-[#5E1616]"><i class="fa-solid fa-bowl-food w-4"></i> Kelola Isian</a>
<?php if (($_SESSION['peran'] ?? '') === 'admin'): ?>
            <a href="kelola_akun.php" class="flex items-center gap-3 px-3 py-2 rounded bg-[#5E1616] font-bold"><i class="fa-solid fa-users-gear w-4"></i> Kelola Akun</a>
<?php endif; ?>
        </nav>

        <div class="mt-4 pt-4 border-t border-white/20 shrink-0">
            <div class="flex items-center gap-3 px-3 py-2 mb-2">
                <div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center"><i class="fa-solid fa-user text-sm"></i></div>
                <div class="text-sm">
                    <p class="font-bold leading-tight"><?= htmlspecialchars($_SESSION['nama_pengguna']) ?></p>
                    <p class="text-[10px] text-white/70 leading-tight"><?= (($_SESSION['peran'] ?? '') === 'admin') ? 'Admin' : 'Kasir' ?></p>
                </div>
            </div>
            <a href="logout.php" class="flex items-center gap-3 px-3 py-2 rounded bg-[#5E1616] text-sm font-semibold hover:bg-[#4A1111] transition"><i class="fa-solid fa-arrow-right-from-bracket w-4"></i> Logout</a>
        </div>
    </aside>

    <!-- KONTEN UTAMA -->
    <div class="flex-1 min-w-0 ml-0 md:ml-56 pb-10">
        <div class="px-4 md:px-6 pt-4 md:pt-6">
            <span class="text-[10px] md:text-xs font-bold text-[#7B1E1E] tracking-wide uppercase">Pengaturan</span>
            <h1 class="text-xl md:text-2xl font-bold text-[#1A1A1A] mt-1">Kelola Akun</h1>
            <p class="text-[11px] md:text-sm text-[#4A4A4A] mt-1">Tambah, ubah, atau hapus akun penjual.</p>

            <?php if ($pesan): ?>
                <div class="mt-4 flex items-start gap-2 text-sm p-3 rounded-xl border <?= $tipe === 'error' ? 'bg-red-100 border-red-300 text-red-700' : 'bg-green-50 border-green-300 text-green-700' ?>">
                    <i class="fa-solid <?= $tipe === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?> mt-0.5"></i>
                    <span><?= htmlspecialchars($pesan) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="px-4 md:px-6 mt-5 grid grid-cols-1 lg:grid-cols-5 gap-5">

            <!-- DAFTAR AKUN -->
            <div class="lg:col-span-3 bg-white rounded-2xl border border-[#EAD9CF] shadow-sm overflow-hidden min-w-0">
                <div class="px-5 py-4 border-b border-[#EAD9CF] flex items-center justify-between">
                    <h2 class="font-bold text-[#1A1A1A]">Daftar Akun</h2>
                    <span class="text-xs text-gray-500"><?= $akun->num_rows ?> akun</span>
                </div>
                <ul class="divide-y divide-gray-100">
                    <?php while ($a = $akun->fetch_assoc()):
                        $saya = ((int)$a['id_penjual'] === (int)$_SESSION['id_penjual']); ?>
                    <li class="px-5 py-3 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-full bg-[#7B1E1E]/10 text-[#7B1E1E] flex items-center justify-center shrink-0"><i class="fa-solid fa-user text-sm"></i></div>
                            <div class="min-w-0">
                                <p class="font-bold text-sm text-[#1A1A1A] truncate"><?= htmlspecialchars($a['nama_pengguna']) ?> <span class="ml-1 align-middle text-[10px] font-bold px-2 py-0.5 rounded-full <?= $a['peran'] === 'admin' ? 'bg-[#7B1E1E] text-white' : 'bg-gray-200 text-gray-600' ?>"><?= $a['peran'] === 'admin' ? 'Admin (Pemilik)' : 'Kasir' ?></span></p>
                                <?php if (!empty($a['nama_cabang'])): ?><p class="text-[11px] text-gray-500"><i class="fa-solid fa-store mr-1"></i>Cabang: <?= htmlspecialchars($a['nama_cabang']) ?></p><?php endif; ?>
                                <?php if ($saya): ?><p class="text-[10px] text-[#4A7C59] font-semibold">Akun yang sedang dipakai</p><?php endif; ?>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button"
                                    onclick='bukaEdit(<?= (int)$a['id_penjual'] ?>, <?= json_encode($a['nama_pengguna'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= json_encode($a['nama_cabang'] ?? '', JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                                    class="text-xs font-bold text-[#7B1E1E] border border-[#7B1E1E] rounded-lg px-3 py-1.5 hover:bg-[#7B1E1E] hover:text-white transition">
                                <i class="fa-solid fa-pen mr-1"></i> Ubah
                            </button>
                            <?php if (!$saya): ?>
                            <form method="POST" onsubmit="return confirm('Yakin ingin menghapus akun <?= htmlspecialchars(addslashes($a['nama_pengguna']), ENT_QUOTES) ?>? Akun yang dihapus tidak bisa login lagi, tetapi data penjualannya tetap tersimpan.');">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                                <input type="hidden" name="id_penjual" value="<?= (int)$a['id_penjual'] ?>">
                                <button type="submit" name="hapus_akun"
                                        class="text-xs font-bold text-red-600 border border-red-300 rounded-lg px-3 py-1.5 hover:bg-red-600 hover:text-white transition">
                                    <i class="fa-solid fa-trash mr-1"></i> Hapus
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </li>
                    <?php endwhile; ?>
                </ul>
            </div>

            <!-- FORM TAMBAH AKUN -->
            <div class="lg:col-span-2 bg-white rounded-2xl border border-[#EAD9CF] shadow-sm p-5 h-fit">
                <h2 class="font-bold text-[#1A1A1A] mb-1"><i class="fa-solid fa-user-plus text-[#7B1E1E] mr-1"></i> Tambah Akun</h2>
                <p class="text-[11px] text-[#6B6B6B] mb-4">Akun baru otomatis berperan Kasir. Hanya akun utama (admin) yang bisa mengelola akun.</p>
                <form method="POST" autocomplete="off" class="space-y-3">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <div>
                        <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Nama pengguna</label>
                        <input type="text" name="nama_pengguna" maxlength="100" required class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Kata sandi (min. <?= MIN_SANDI ?> karakter)</label>
                        <input type="password" name="kata_sandi" minlength="<?= MIN_SANDI ?>" required autocomplete="new-password" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Ulangi kata sandi</label>
                        <input type="password" name="konfirmasi_sandi" minlength="<?= MIN_SANDI ?>" required autocomplete="new-password" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Nama cabang (tampil ke pelanggan)</label>
                        <input type="text" name="nama_cabang" maxlength="100" placeholder="Contoh: Cabang Rungkut" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
                    </div>
                    <button type="submit" name="tambah_akun" class="w-full bg-[#7B1E1E] hover:bg-[#5E1616] text-white font-bold py-2.5 rounded-xl text-sm transition">Tambah Akun</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- MODAL UBAH AKUN -->
<div id="modalEdit" class="hidden fixed inset-0 z-[60] bg-black/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-bold text-[#1A1A1A]">Ubah Akun</h3>
            <button type="button" onclick="tutupEdit()" class="w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-500 flex items-center justify-center"><i class="fa-solid fa-xmark text-sm"></i></button>
        </div>
        <form method="POST" autocomplete="off" class="p-5 space-y-3">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="id_penjual" id="edit_id">
            <div>
                <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Nama pengguna</label>
                <input type="text" name="nama_pengguna" id="edit_nama" maxlength="100" required class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
            </div>
            <div>
                <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Nama cabang (tampil ke pelanggan)</label>
                <input type="text" name="nama_cabang" id="edit_cabang" maxlength="100" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
            </div>
            <div class="bg-[#FDF6F0] border border-[#EAD9CF] rounded-xl p-3 space-y-3">
                <p class="text-[11px] text-[#4A4A4A]">Kosongkan kolom sandi jika tidak ingin mengganti kata sandi.</p>
                <div>
                    <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Kata sandi baru</label>
                    <input type="password" name="kata_sandi" id="edit_sandi" minlength="<?= MIN_SANDI ?>" autocomplete="new-password" class="w-full border border-gray-200 bg-white rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-[#6B6B6B] mb-1">Ulangi kata sandi baru</label>
                    <input type="password" name="konfirmasi_sandi" id="edit_konfirm" minlength="<?= MIN_SANDI ?>" autocomplete="new-password" class="w-full border border-gray-200 bg-white rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-[#7B1E1E]">
                </div>
            </div>
            <div class="flex gap-2 pt-1">
                <button type="button" onclick="tutupEdit()" class="flex-1 border border-gray-300 text-gray-600 font-bold py-2.5 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" name="ubah_akun" class="flex-1 bg-[#7B1E1E] hover:bg-[#5E1616] text-white font-bold py-2.5 rounded-xl text-sm transition">Simpan</button>
            </div>
        </form>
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
    function bukaEdit(id, nama, cabang) {
        document.getElementById('edit_id').value = id;
        document.getElementById('edit_nama').value = nama;
        document.getElementById('edit_cabang').value = cabang || '';
        document.getElementById('edit_sandi').value = '';
        document.getElementById('edit_konfirm').value = '';
        document.getElementById('modalEdit').classList.remove('hidden');
    }
    function tutupEdit() {
        document.getElementById('modalEdit').classList.add('hidden');
    }
    document.getElementById('modalEdit').addEventListener('click', function (e) {
        if (e.target === this) tutupEdit();
    });
</script>

</body>
</html>
