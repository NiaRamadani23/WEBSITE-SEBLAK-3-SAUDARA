<?php
// ============================================================
// Hak akses & pemisahan data per cabang (per akun kasir)
// Dipanggil SETELAH session_start() dan config/database.php.
//
// Aturan:
//  - admin (pemilik)  : melihat data SEMUA cabang (bisa difilter per kasir)
//  - kasir (cabang)   : hanya melihat transaksi miliknya sendiri
//  - pesanan online: pelanggan memilih cabang saat checkout, jadi
//    pesanan itu hanya masuk ke kasir cabang tersebut.
//  - pesanan lama tanpa cabang (id_penjual NULL) hanya terlihat admin.
// Peran selalu dicek ke database, bukan hanya dari sesi.
// ============================================================

function akun_saya(mysqli $conn): array {
    static $akun = null;
    if ($akun !== null) return $akun;

    $id = (int)($_SESSION['id_penjual'] ?? 0);
    $stmt = $conn->prepare("SELECT id_penjual, nama_pengguna, peran FROM penjual WHERE id_penjual = ? AND dihapus = 0");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $akun = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$akun) { // akun sudah dihapus: keluarkan dari sesi
        session_destroy();
        header("Location: index.php");
        exit;
    }
    $_SESSION['peran'] = $akun['peran'];
    $_SESSION['nama_pengguna'] = $akun['nama_pengguna'];
    return $akun;
}

function adalah_admin(mysqli $conn): bool {
    return akun_saya($conn)['peran'] === 'admin';
}

/**
 * Potongan SQL " AND ..." untuk membatasi tabel pesanan sesuai akun.
 * $alias          : alias tabel pesanan ('' bila tanpa alias)
 * $sertakan_online: ikutkan pesanan online (id_penjual NULL) untuk kasir
 * $pilih          : khusus admin; 'online' | id kasir | '' (semua)
 */
function filter_cabang(mysqli $conn, string $alias = 'p', bool $sertakan_online = false, string $pilih = ''): string {
    $kol  = ($alias === '') ? 'id_penjual' : $alias . '.id_penjual';
    $akun = akun_saya($conn);

    if ($akun['peran'] === 'admin') {
        if ($pilih === 'online') return " AND $kol IS NULL";
        if (ctype_digit($pilih) && (int)$pilih > 0) return " AND $kol = " . (int)$pilih;
        return '';
    }
    $id = (int)$akun['id_penjual'];
    return " AND $kol = $id"; // $sertakan_online tidak dipakai lagi (pesanan online sudah punya cabang)
}

/** Apakah akun ini boleh mengakses pesanan tertentu? */
function boleh_akses_pesanan(mysqli $conn, int $id_pesanan, bool $sertakan_online = true): bool {
    $stmt = $conn->prepare("SELECT 1 FROM pesanan p WHERE p.id_pesanan = ?" . filter_cabang($conn, 'p', $sertakan_online));
    $stmt->bind_param("i", $id_pesanan);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

/** Nomor antrean berikutnya untuk satu kasir; reset tiap hari, terpisah per cabang. */
function nomor_antrean_berikutnya(mysqli $conn, int $id_penjual): int {
    $stmt = $conn->prepare("SELECT COALESCE(MAX(nomor_antrean), 0) + 1 AS n FROM pesanan
                            WHERE id_penjual = ? AND DATE(tanggal_pesanan) = CURDATE() FOR UPDATE");
    $stmt->bind_param("i", $id_penjual);
    $stmt->execute();
    $n = (int)$stmt->get_result()->fetch_assoc()['n'];
    $stmt->close();
    return $n;
}


/** Daftar cabang yang bisa dipilih pelanggan: [id_penjual => nama tampil]. */
function daftar_cabang(mysqli $conn): array {
    $sql = "SELECT id_penjual, COALESCE(NULLIF(nama_cabang,''), nama_pengguna) AS nama FROM penjual WHERE dihapus = 0 AND (peran = 'kasir' OR (nama_cabang IS NOT NULL AND nama_cabang <> '')) ORDER BY id_penjual";
    $hasil = $conn->query($sql);
    if ($hasil->num_rows === 0) { // belum ada kasir: pakai akun admin sebagai satu-satunya cabang
        $hasil = $conn->query("SELECT id_penjual, COALESCE(NULLIF(nama_cabang,''), nama_pengguna) AS nama FROM penjual WHERE dihapus = 0 ORDER BY id_penjual");
    }
    $daftar = [];
    while ($r = $hasil->fetch_assoc()) { $daftar[(int)$r['id_penjual']] = $r['nama']; }
    return $daftar;
}
