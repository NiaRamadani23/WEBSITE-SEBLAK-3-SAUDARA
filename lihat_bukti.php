<?php
// Menampilkan gambar bukti pembayaran untuk penjual yang sedang login.
// File dicari otomatis di semua kemungkinan folder upload.
session_start();
require 'config/database.php';
require 'config/akses.php';
if (!isset($_SESSION['id_penjual'])) {
    http_response_code(403);
    exit('Akses ditolak. Silakan login terlebih dahulu.');
}

$nama = basename($_GET['f'] ?? '');
if (!preg_match('/^[A-Za-z0-9._-]+\.(jpe?g|png|gif|webp)$/i', $nama)) {
    http_response_code(400);
    exit('Nama file tidak valid.');
}

// Kasir hanya boleh melihat bukti bayar pesanannya sendiri (atau pesanan online). Admin boleh semua.
if (!adalah_admin($conn)) {
    $like = '%/' . $nama;
    $stmt = $conn->prepare("SELECT 1 FROM pembayaran pm JOIN pesanan p ON p.id_pesanan = pm.id_pesanan
                            WHERE (pm.bukti_pembayaran = ? OR pm.bukti_pembayaran LIKE ?)" . filter_cabang($conn, 'p', true) . " LIMIT 1");
    $stmt->bind_param("ss", $nama, $like);
    $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        http_response_code(403);
        exit('Anda tidak berhak melihat bukti pembayaran ini.');
    }
    $stmt->close();
}

// Folder yang dicek langsung
$akar = [__DIR__];
if (basename(dirname(__DIR__)) === basename(__DIR__)) {
    $akar[] = dirname(__DIR__); // proyek tersimpan bertingkat: Seblak3Saudara/Seblak3Saudara
}

$kandidat = [];
foreach ($akar as $a) {
    $kandidat[] = $a . '/Pelanggan/uploads/bukti_pembayaran';
    $kandidat[] = $a . '/pelanggan/uploads/bukti_pembayaran';
    $kandidat[] = $a . '/uploads/bukti_pembayaran';
}

$ketemu = null;
foreach ($kandidat as $dir) {
    if (is_file($dir . '/' . $nama)) { $ketemu = $dir . '/' . $nama; break; }
}

// Kalau belum ketemu, cari ke dalam folder-folder proyek
if (!$ketemu) {
    foreach ($akar as $a) {
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($a, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            $it->setMaxDepth(5);
            foreach ($it as $f) {
                if ($f->isFile() && $f->getFilename() === $nama) { $ketemu = $f->getPathname(); break 2; }
            }
        } catch (Throwable $e) { /* abaikan */ }
    }
}

// Website pelanggan ada di domain/hosting TERPISAH, jadi file bukti tersimpan di sana, bukan di sini.
// Kalau tidak ada di folder ini, ambil dari website pelanggan. Kosongkan bila project digabung dalam satu domain.
$URL_PELANGGAN = '';
$url_luar = '';
if (!$ketemu && $URL_PELANGGAN !== '') {
    $url_luar = rtrim($URL_PELANGGAN, '/') . '/uploads/bukti_pembayaran/' . rawurlencode($nama);
}

if (!$ketemu && $url_luar === '') {
    http_response_code(404);
    echo '<!DOCTYPE html><meta charset="utf-8"><body style="font-family:sans-serif;padding:24px;max-width:640px">';
    echo '<h2>Gambar bukti tidak ditemukan</h2>';
    echo '<p>File <b>' . htmlspecialchars($nama) . '</b> tidak ada di komputer/server ini.</p>';
    echo '<p>Folder yang sudah dicari:</p><ul>';
    foreach ($akar as $a) { echo '<li>' . htmlspecialchars($a) . ' (beserta isinya)</li>'; }
    echo '</ul><p>Kemungkinan file gagal tersimpan saat pelanggan mengunggah, atau tersimpan di salinan folder project yang lain.</p>';
    exit;
}

if ($ketemu) {
    $info = @getimagesize($ketemu);
    if (!$info) { http_response_code(415); exit('Bukan file gambar.'); }
    // Mode gambar mentah (dipakai oleh halaman penampil di bawah)
    if (isset($_GET['raw'])) {
        header('Content-Type: ' . $info['mime']);
        header('Content-Length: ' . filesize($ketemu));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        readfile($ketemu);
        exit;
    }
    $url_raw = 'lihat_bukti.php?f=' . rawurlencode($nama) . '&raw=1';
} else {
    // File ada di website pelanggan
    if (isset($_GET['raw'])) { header('Location: ' . $url_luar); exit; }
    $url_raw = $url_luar;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Pembayaran - Seblak 3 Saudara</title>
    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; font-family: 'Inria Serif', serif; }
        html, body { margin: 0; height: 100%; }
        body {
            display: flex; flex-direction: column; color: #fff;
            background: radial-gradient(900px 420px at 90% -10%, rgba(232,155,60,.18), transparent 60%),
                        radial-gradient(800px 460px at -10% 10%, rgba(123,30,30,.45), transparent 60%), #1b0c0c;
        }
        .bar {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding: 12px 16px; background: linear-gradient(135deg, #8C2525, #5A1313);
            box-shadow: 0 10px 24px -14px rgba(0,0,0,.7);
        }
        .judul { text-align: center; line-height: 1.2; min-width: 0; }
        .judul small { display: block; font-size: 11px; opacity: .8; }
        .judul b { font-size: 15px; }
        .tombol {
            display: inline-flex; align-items: center; gap: 8px; border: 0; cursor: pointer; text-decoration: none;
            color: #fff; background: rgba(255,255,255,.14); padding: 10px 16px; border-radius: 999px;
            font-weight: 700; font-size: 14px; box-shadow: inset 0 0 0 1px rgba(255,255,255,.18);
            transition: background-color .2s ease, translate .2s ease; white-space: nowrap;
        }
        .tombol:hover { background: rgba(255,255,255,.26); translate: 0 -1px; }
        .tombol.emas { background: linear-gradient(135deg, #F6BA5C, #E08A22); color: #4A1111; box-shadow: none; }
        .panggung { flex: 1; min-height: 0; overflow: auto; display: flex; align-items: center; justify-content: center; padding: 20px 14px; }
        .panggung img {
            max-width: 100%; max-height: calc(100vh - 150px); border-radius: 16px;
            box-shadow: 0 30px 60px -20px rgba(0,0,0,.7); cursor: zoom-in; background: #fff;
        }
        .panggung.zoom { align-items: flex-start; justify-content: flex-start; }
        .panggung.zoom img { max-width: none; max-height: none; cursor: zoom-out; }
        .info { text-align: center; font-size: 12px; opacity: .75; padding: 0 12px 14px; word-break: break-all; }
        @media (max-width: 520px) { .tombol span.teks { display: none; } .tombol { padding: 11px 14px; } }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" class="tombol" onclick="kembali()" aria-label="Kembali">
            <i class="fa-solid fa-arrow-left"></i> <span class="teks">Kembali</span>
        </button>
        <div class="judul"><small>Seblak 3 Saudara</small><b>Bukti Pembayaran</b></div>
        <a class="tombol emas" href="<?= htmlspecialchars($url_raw) ?>" download="<?= htmlspecialchars($nama) ?>" aria-label="Unduh">
            <i class="fa-solid fa-download"></i> <span class="teks">Unduh</span>
        </a>
    </div>

    <div class="panggung" id="panggung">
        <img src="<?= htmlspecialchars($url_raw) ?>" alt="Bukti pembayaran" id="gambar">
    </div>
    <p class="info"><?= htmlspecialchars($nama) ?> &middot; ketuk gambar untuk memperbesar</p>

    <script>
        function kembali() {
            // Dibuka di tab baru: tutup tab, kalau tidak bisa arahkan ke halaman Antrean
            if (window.opener) {
                window.close();
                setTimeout(function () { location.href = 'antrian.php'; }, 200);
            } else if (history.length > 1) {
                history.back();
            } else {
                location.href = 'antrian.php';
            }
        }
        document.getElementById('gambar').addEventListener('click', function () {
            document.getElementById('panggung').classList.toggle('zoom');
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') kembali(); });
    </script>
</body>
</html>