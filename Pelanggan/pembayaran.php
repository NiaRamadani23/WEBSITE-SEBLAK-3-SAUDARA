<?php
session_start();
require 'config/database.php';
require_once 'token.php';

// ==========================================
// 1. CEK SESSION PELANGGAN
// ==========================================

if (empty($_SESSION['nama_pelanggan']) || empty($_SESSION['google_id'])) {
    header("Location: dashboard_pelanggan.php");
    exit;
}

$nama_pelanggan = $_SESSION['nama_pelanggan'];
$google_id = $_SESSION['google_id'];

// Pesanan yang dibayar: dari ?id=..., atau pesanan terakhir di sesi.
$id_pesanan = (int)($_GET['id'] ?? 0);
if ($id_pesanan <= 0) {
    $id_pesanan = (int)($_SESSION['pesanan_terakhir'] ?? 0);
}

// Hanya pesanan milik pelanggan ini (akun Google) yang BELUM dibayar.
function cariPesananBelumBayar($conn, $id, $no_hp)
{
    $stmt = $conn->prepare("
        SELECT id_pesanan FROM pesanan
        WHERE google_id = ?
          AND nomor_antrean IS NULL
          AND LOWER(TRIM(status_pesanan)) LIKE 'menunggu%'
          AND (? = 0 OR id_pesanan = ?)
        ORDER BY id_pesanan DESC
        LIMIT 1
    ");
    $stmt->bind_param("sii", $no_hp, $id, $id);
    $stmt->execute();
    $baris = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $baris ? (int)$baris['id_pesanan'] : 0;
}

$id_valid = cariPesananBelumBayar($conn, $id_pesanan, $google_id);
if ($id_valid === 0 && $id_pesanan > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    // pesanan yang diminta sudah dibayar / bukan milik pelanggan ini: cari pesanan lain yang belum dibayar
    $id_valid = cariPesananBelumBayar($conn, 0, $google_id);
}

if ($id_valid === 0) {
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran - Seblak 3 Saudara</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>* { font-family: 'Inria Serif', serif; }</style>
</head>
<body class="bg-[#F5F0E8] min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-lg p-8 text-center max-w-md w-full">
        <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-5">
            <i class="fa-solid fa-circle-check text-4xl text-green-600"></i>
        </div>
        <h1 class="text-2xl font-bold text-[#7B1E1E] mb-3">Tidak ada pesanan yang belum dibayar</h1>
        <p class="text-gray-600 mb-6">Semua pesananmu sudah dibayar. Mau pesan lagi?</p>
        <div class="flex flex-col sm:flex-row gap-3 justify-center">
            <a href="menu.php" class="inline-block bg-[#7B1E1E] hover:bg-[#5E1616] text-white px-6 py-3 rounded-xl font-semibold"><i class="fa-solid fa-bowl-food mr-2"></i>Lihat Menu</a>
            <a href="status_pesanan.php" class="inline-block border border-[#7B1E1E] text-[#7B1E1E] px-6 py-3 rounded-xl font-semibold">Status Pesanan</a>
        </div>
    </div>
</body>
</html>
<?php
    exit;
}
$id_pesanan = $id_valid;
$_SESSION['pesanan_terakhir'] = $id_pesanan;

$error = '';
$success = '';

// Membuat token keamanan form
if (empty($_SESSION['token_pembayaran'])) {
    $_SESSION['token_pembayaran'] = bin2hex(random_bytes(32));
}

// ==========================================
// 2. AMBIL DATA PESANAN
// ==========================================

$stmt = $conn->prepare("
    SELECT
        p.id_pesanan,
        p.nama_pembeli,
        p.total_harga,
        p.status_pesanan,
        p.nomor_antrean,
        p.tanggal_pesanan,
        pm.metode_pembayaran,
        pm.status_pembayaran,
        pm.bukti_pembayaran
    FROM pesanan p
    LEFT JOIN pembayaran pm
        ON p.id_pesanan = pm.id_pesanan
    WHERE p.id_pesanan = ?
      AND p.google_id = ?
    LIMIT 1
");

$stmt->bind_param("is", $id_pesanan, $google_id);
$stmt->execute();

$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pesanan) {
    die("Pesanan tidak ditemukan.");
}

// Jika nomor antrean sudah dibuat, langsung ke halaman status
if (!empty($pesanan['nomor_antrean'])) {
    header("Location: status_pesanan.php");
    exit;
}

$total_harga = (float)$pesanan['total_harga'];

// ==========================================
// 2B. PATH GAMBAR QRIS
// ==========================================

// File ini ada di folder pelanggan/, sedangkan folder assets ada
// di root proyek (Seblak3Saudara/assets). Jadi harus naik satu
// folder dengan "../".
//
// PENTING: nama file harus SAMA PERSIS dengan aslinya, termasuk
// huruf besar/kecil dan ekstensinya (.JPEG / .jpeg / .jpg / .png).
$file_qris = 'qrish.jpeg';
$url_qris  = 'assets/' . $file_qris;

// Cek apakah file benar-benar ada di server
$qris_ada = file_exists(__DIR__ . '/assets/' . $file_qris);

// ==========================================
// 3. PROSES UPLOAD BUKTI PEMBAYARAN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $file_baru = null;
    $lock_didapat = false;

    try {

        // Periksa token keamanan
        $token = $_POST['token_pembayaran'] ?? '';

        if (
            empty($token) ||
            !hash_equals($_SESSION['token_pembayaran'], $token)
        ) {
            throw new Exception("Permintaan tidak valid. Silakan refresh halaman.");
        }

        // Pastikan file diunggah
        if (
            !isset($_FILES['bukti_pembayaran']) ||
            $_FILES['bukti_pembayaran']['error'] !== UPLOAD_ERR_OK
        ) {
            throw new Exception("Silakan pilih gambar bukti pembayaran terlebih dahulu.");
        }

        $file = $_FILES['bukti_pembayaran'];

        // Batas ukuran file 3 MB
        if ($file['size'] > 3 * 1024 * 1024) {
            throw new Exception("Ukuran gambar maksimal 3 MB.");
        }

        // Periksa apakah file benar-benar gambar
        $gambar = getimagesize($file['tmp_name']);

        if ($gambar === false) {
            throw new Exception("File yang diunggah bukan gambar yang valid.");
        }

        // Periksa jenis gambar
        $mime = $gambar['mime'];

        $daftar_mime = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($daftar_mime[$mime])) {
            throw new Exception("Format gambar harus JPG, PNG, atau WEBP.");
        }

        // Buat folder upload jika belum ada
        $folder_upload = __DIR__ . '/uploads/bukti_pembayaran/';

        if (!is_dir($folder_upload)) {
            if (!mkdir($folder_upload, 0755, true)) {
                throw new Exception("Folder penyimpanan bukti pembayaran gagal dibuat.");
            }
        }

        // Nama file dibuat unik
        $ekstensi = $daftar_mime[$mime];

        $nama_file = 'bukti_' . $id_pesanan . '_' .
            bin2hex(random_bytes(8)) . '.' . $ekstensi;

        $tujuan_file = $folder_upload . $nama_file;

        // Pindahkan file ke folder upload
        if (!move_uploaded_file($file['tmp_name'], $tujuan_file)) {
            throw new Exception("Gagal menyimpan gambar bukti pembayaran.");
        }

        $file_baru = $tujuan_file;

        // ==========================================
        // 4. KUNCI PEMBUATAN NOMOR ANTREAN
        // ==========================================

        // Semua proses online dan offline harus memakai
        // nama lock yang sama agar nomor antrean tidak bentrok.
        $hasil_lock = $conn->query("
            SELECT GET_LOCK('antrean_seblak3saudara', 10) AS locked
        ");

        $data_lock = $hasil_lock->fetch_assoc();

        if ((int)$data_lock['locked'] !== 1) {
            throw new Exception("Sistem antrean sedang sibuk. Silakan coba lagi.");
        }

        $lock_didapat = true;

        // ==========================================
        // 5. MULAI TRANSAKSI
        // ==========================================

        $conn->begin_transaction();

        // Kunci data pesanan yang sedang diproses
        $stmt = $conn->prepare("
            SELECT nomor_antrean, id_penjual
            FROM pesanan
            WHERE id_pesanan = ?
              AND google_id = ?
            FOR UPDATE
        ");

        $stmt->bind_param("is", $id_pesanan, $google_id);
        $stmt->execute();

        $data_pesanan = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$data_pesanan) {
            throw new Exception("Data pesanan tidak ditemukan.");
        }

        // Cegah pembuatan nomor antrean ganda
        if (!empty($data_pesanan['nomor_antrean'])) {
            throw new Exception("Nomor antrean pesanan ini sudah dibuat.");
        }

        // ==========================================
        // 6. BUAT NOMOR ANTREAN
        // ==========================================

        // Nomor antrean dihitung dari pesanan HARI INI di cabang yang sama,
        // (online + offline), sehingga otomatis kembali ke 1
        // setiap ganti hari. Pesanan online yang belum dibayar
        // belum punya nomor, jadi tidak ikut dihitung.
        // Nomor antrean terpisah per cabang (sama dengan urutan kasir cabang itu)
        $stmt_nomor = $conn->prepare("
            SELECT COALESCE(MAX(nomor_antrean), 0) + 1 AS nomor_baru
            FROM pesanan
            WHERE id_penjual <=> ?
              AND tanggal_pesanan >= CURDATE()
              AND tanggal_pesanan < CURDATE() + INTERVAL 1 DAY
        ");
        $id_cabang_pesanan = $data_pesanan['id_penjual'];
        $stmt_nomor->bind_param("i", $id_cabang_pesanan);
        $stmt_nomor->execute();
        $data_nomor = $stmt_nomor->get_result()->fetch_assoc();
        $stmt_nomor->close();

        $nomor_antrean = (int)$data_nomor['nomor_baru'];

        // ==========================================
        // 7. UPDATE STATUS PESANAN
        // ==========================================

        // PENTING:
        // Status awal setelah pembayaran adalah ANTRIAN.
        // Bukan PROSES, karena penjual belum mulai memasak.

        // tanggal_pesanan diperbarui ke waktu pembayaran: pesanan masuk antrean saat dibayar,
        // sehingga nomor antrean, urutan di daftar kasir, dan hitungan harian selalu sinkron.
        $stmt = $conn->prepare("
            UPDATE pesanan
            SET
                nomor_antrean = ?,
                status_pesanan = 'Antrian',
                tanggal_pesanan = NOW()
            WHERE id_pesanan = ?
        ");

        $stmt->bind_param("ii", $nomor_antrean, $id_pesanan);

        if (!$stmt->execute()) {
            throw new Exception("Gagal memperbarui status pesanan.");
        }

        $stmt->close();

        // ==========================================
        // 8. UPDATE DATA PEMBAYARAN
        // ==========================================

        $stmt = $conn->prepare("
            UPDATE pembayaran
            SET
                bukti_pembayaran = ?,
                tanggal_upload_bukti = NOW(),
                status_pembayaran = 'Lunas',
                catatan_verifikasi = 'Otomatis - Mode Simulasi',
                tanggal_verifikasi = NOW()
            WHERE id_pesanan = ?
        ");

        $stmt->bind_param("si", $nama_file, $id_pesanan);

        if (!$stmt->execute()) {
            throw new Exception("Gagal menyimpan data pembayaran.");
        }

        if ($stmt->affected_rows === 0) {
            // Pastikan data pembayaran memang tersedia
            $cek = $conn->prepare("
                SELECT id_pesanan
                FROM pembayaran
                WHERE id_pesanan = ?
            ");

            $cek->bind_param("i", $id_pesanan);
            $cek->execute();

            $pembayaran_ada = $cek->get_result()->num_rows > 0;
            $cek->close();

            if (!$pembayaran_ada) {
                throw new Exception("Data pembayaran tidak ditemukan.");
            }
        }

        $stmt->close();

        // ==========================================
        // 8B. KURANGI STOK ISIAN
        // ==========================================

        // Stok dikurangi saat pembayaran berhasil (sama seperti
        // penjualan offline di kasir). Pengurangan hanya jalan kalau
        // stok masih cukup; kalau tidak, seluruh transaksi dibatalkan.
        $stmt_items = $conn->prepare("
            SELECT dp.id_isian, dp.jumlah, i.nama_isian
            FROM detail_pesanan dp
            JOIN isian i ON i.id_isian = dp.id_isian
            WHERE dp.id_pesanan = ?
        ");
        $stmt_items->bind_param("i", $id_pesanan);
        $stmt_items->execute();
        $daftar_item_stok = $stmt_items->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_items->close();

        $stmt_stok = $conn->prepare("
            UPDATE isian
            SET stok = stok - ?
            WHERE id_isian = ?
              AND stok >= ?
        ");

        foreach ($daftar_item_stok as $item_stok) {
            $jml = (int)$item_stok['jumlah'];
            $id_is = (int)$item_stok['id_isian'];

            $stmt_stok->bind_param("iii", $jml, $id_is, $jml);
            $stmt_stok->execute();

            if ($stmt_stok->affected_rows === 0) {
                throw new Exception(
                    "Stok " . $item_stok['nama_isian'] .
                    " tidak mencukupi lagi, pembayaran dibatalkan."
                );
            }
        }

        $stmt_stok->close();

        // ==========================================
        // 9. SIMPAN TRANSAKSI
        // ==========================================

        $conn->commit();

        // Lepaskan lock antrean
        $conn->query("
            SELECT RELEASE_LOCK('antrean_seblak3saudara')
        ");

        $lock_didapat = false;

        // Simpan nomor antrean ke session
        $_SESSION['nomor_antrean_terakhir'] = $nomor_antrean;

        // Perbarui token agar tidak digunakan ulang
        $_SESSION['token_pembayaran'] = bin2hex(random_bytes(32));

        // Arahkan ke halaman status pesanan
        header("Location: status_pesanan.php");
        exit;

    } catch (Throwable $e) {

        // Batalkan transaksi jika masih berjalan
        try {
            $conn->rollback();
        } catch (Throwable $rollback_error) {
            // Tidak perlu tindakan tambahan
        }

        // Lepaskan lock jika sebelumnya berhasil didapat
        if ($lock_didapat) {
            $conn->query("
                SELECT RELEASE_LOCK('antrean_seblak3saudara')
            ");
        }

        // Hapus gambar jika proses penyimpanan gagal
        if ($file_baru && file_exists($file_baru)) {
            unlink($file_baru);
        }

        $error = $e->getMessage();
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pembayaran - Seblak 3 Saudara</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:wght@300;400;700&display=swap" rel="stylesheet">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        * {
            font-family: 'Inria Serif', serif;
        }

        /* Fokus keyboard yang jelas */
        a:focus-visible,
        button:focus-visible,
        label:focus-within {
            outline: 3px solid #D9A441;
            outline-offset: 2px;
        }

        /* Hindari selector sr-only bentrok dengan Tailwind */
        .input-file-asli {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            overflow: hidden;
        }
    </style>

    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>

<body class="bg-[#F5F0E8] min-h-screen bayar-page">

    <div class="max-w-lg mx-auto px-4 py-8 md:py-12 bayar-wrap">

        <!-- JUDUL -->
        <header class="text-center mb-8 bayar-head">

            <p class="text-sm font-bold text-[#7B1E1E]">
                Seblak 3 Saudara
            </p>

            <h1 class="text-3xl font-bold text-[#7B1E1E] mt-1">
                Pembayaran
            </h1>

            <p class="text-sm text-gray-600 mt-2">
                Bayar pesananmu untuk mendapatkan nomor antrean.
            </p>

        </header>

        <!-- KARTU PEMBAYARAN -->
        <main class="bg-white rounded-2xl shadow-md border border-[#EAD9CF] overflow-hidden bayar-card">

            <!-- TOTAL PEMBAYARAN -->
            <section class="bg-[#7B1E1E] text-white text-center px-5 py-8 bayar-total">

                <p class="text-sm text-[#F5D9D0]">
                    Total yang harus dibayar
                </p>

                <p class="text-4xl font-bold mt-1">
                    Rp <?= number_format($total_harga, 0, ',', '.') ?>
                </p>

            </section>

            <div class="p-5 md:p-6 space-y-6">

                <!-- QRIS (latar krem agar gambar QRIS yang putih tidak menyatu dengan kartu putih) -->
                <section class="text-center bg-[#F3E4D7] rounded-2xl px-4 py-6">

                    <h2 class="text-base font-bold text-gray-800">
                        Scan QRIS untuk membayar
                    </h2>

                    <?php if ($qris_ada): ?>

                        <!-- Gambar QRIS tanpa bingkai (class bayar-qris dihapus) -->
                        <div class="mt-5 mx-auto w-full max-w-[340px]">

                            <img src="<?= htmlspecialchars($url_qris) ?>"
                                alt="QRIS Seblak Tiga Saudara"
                                width="940"
                                height="1084"
                                class="w-full h-auto">

                        </div>

                        <a href="<?= htmlspecialchars($url_qris) ?>"
                            download="qris_seblak3saudara.<?= htmlspecialchars(pathinfo($file_qris, PATHINFO_EXTENSION)) ?>"
                            class="bayar-simpan inline-flex items-center gap-2 mt-6 text-sm font-bold text-[#7B1E1E] border border-[#7B1E1E] rounded-lg px-4 py-2 hover:bg-[#7B1E1E] hover:text-white transition">

                            <i class="fa-solid fa-download"></i>
                            Simpan gambar QRIS

                        </a>

                    <?php else: ?>

                        <div role="alert"
                            class="mt-4 bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-lg p-3 text-sm">
                            <i class="fa-solid fa-triangle-exclamation mr-1"></i>
                            Gambar QRIS tidak ditemukan. Pastikan file
                            <strong><?= htmlspecialchars($file_qris) ?></strong>
                            ada di folder <strong>assets</strong> (root proyek).
                        </div>

                    <?php endif; ?>

                </section>

                <!-- PESAN ERROR -->
                <?php if (!empty($error)): ?>

                    <div role="alert"
                        class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-3 text-sm">
                        <i class="fa-solid fa-circle-exclamation mr-1"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>

                <?php endif; ?>

                <!-- FORM UPLOAD -->
                <form method="POST"
                    enctype="multipart/form-data"
                    id="form-pembayaran"
                    class="space-y-4">

                    <input type="hidden"
                        name="token_pembayaran"
                        value="<?= htmlspecialchars($_SESSION['token_pembayaran']) ?>">

                    <div>

                        <p class="text-sm font-bold text-gray-800 mb-2">
                            Unggah bukti pembayaran
                        </p>

                        <label for="bukti_pembayaran"
                            class="bayar-upload block cursor-pointer rounded-xl border-2 border-dashed border-[#C9A89B] bg-[#FBF7F2] hover:bg-[#F5EBE3] transition p-5 text-center">

                            <input type="file"
                                id="bukti_pembayaran"
                                name="bukti_pembayaran"
                                accept="image/jpeg,image/png,image/webp"
                                required
                                class="input-file-asli">

                            <!-- Tampilan sebelum memilih gambar -->
                            <div id="kosong">
                                <i class="fa-solid fa-image text-3xl text-[#7B1E1E]"></i>
                                <p class="text-sm font-bold text-gray-800 mt-2">
                                    Pilih gambar dari galeri
                                </p>
                                <p class="text-xs text-gray-500 mt-1">
                                    JPG, PNG, atau WEBP. Maksimal 3 MB.
                                </p>
                            </div>

                            <!-- Tampilan setelah memilih gambar -->
                            <div id="terpilih" class="hidden">
                                <img id="pratinjau"
                                    alt="Pratinjau bukti pembayaran"
                                    class="mx-auto max-h-56 w-auto rounded-lg border border-[#EAD9CF]">
                                <p id="nama-file"
                                    class="text-xs text-gray-600 mt-3 break-all"></p>
                                <p class="text-xs font-bold text-[#7B1E1E] mt-1">
                                    Ketuk untuk mengganti gambar
                                </p>
                            </div>

                        </label>

                        <p id="error-file"
                            class="hidden text-xs text-red-600 mt-2"></p>

                    </div>

                    <button type="submit"
                        id="tombol-kirim"
                        class="w-full bg-[#7B1E1E] text-white font-bold py-3 rounded-lg hover:bg-[#5E1616] transition disabled:opacity-60 disabled:cursor-not-allowed">

                        <i class="fa-solid fa-upload mr-2"></i>
                        <span id="teks-kirim">Unggah bukti dan ambil antrean</span>

                    </button>

                </form>

            </div>

        </main>

        <!-- KETERANGAN -->
        <footer class="text-center mt-6">

            <p class="text-xs text-gray-500">
                Nomor antrean akan tampil di halaman status pesanan
                setelah unggahan berhasil.
            </p>

            <p class="text-xs text-[#7B1E1E] italic mt-3">
                Seblak enak, rasa sederhana, selalu jadi cerita.
            </p>

        </footer>

    </div>

    <script>
        (function () {
            var input = document.getElementById('bukti_pembayaran');
            var kosong = document.getElementById('kosong');
            var terpilih = document.getElementById('terpilih');
            var pratinjau = document.getElementById('pratinjau');
            var namaFile = document.getElementById('nama-file');
            var errorFile = document.getElementById('error-file');
            var form = document.getElementById('form-pembayaran');
            var tombol = document.getElementById('tombol-kirim');
            var teksKirim = document.getElementById('teks-kirim');

            var BATAS = 3 * 1024 * 1024;
            var URL_LAMA = null;

            function tampilkanError(pesan) {
                errorFile.textContent = pesan;
                errorFile.classList.remove('hidden');
            }

            input.addEventListener('change', function () {
                errorFile.classList.add('hidden');

                var file = input.files[0];

                if (!file) {
                    terpilih.classList.add('hidden');
                    kosong.classList.remove('hidden');
                    return;
                }

                if (file.size > BATAS) {
                    input.value = '';
                    terpilih.classList.add('hidden');
                    kosong.classList.remove('hidden');
                    tampilkanError('Ukuran gambar maksimal 3 MB.');
                    return;
                }

                if (URL_LAMA) {
                    URL.revokeObjectURL(URL_LAMA);
                }

                URL_LAMA = URL.createObjectURL(file);
                pratinjau.src = URL_LAMA;
                namaFile.textContent = file.name;

                kosong.classList.add('hidden');
                terpilih.classList.remove('hidden');
            });

            // Cegah klik ganda saat mengunggah
            form.addEventListener('submit', function () {
                tombol.disabled = true;
                teksKirim.textContent = 'Mengunggah...';
            });
        })();
    </script>

</body>

</html>