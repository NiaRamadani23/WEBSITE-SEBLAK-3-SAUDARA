<?php
/**
 * Token unik per browser (disimpan di cookie 1 tahun).
 * Dipakai untuk mengenali pelanggan, bukan lewat nama,
 * sehingga dua orang bernama sama tidak tercampur.
 *
 * Panggil SEBELUM ada output HTML apa pun.
 */
function tokenPelanggan()
{
    if (empty($_COOKIE['tpl']) || !preg_match('/^[a-f0-9]{32}$/', $_COOKIE['tpl'])) {

        $token = bin2hex(random_bytes(16));

        setcookie('tpl', $token, [
            'expires'  => time() + 60 * 60 * 24 * 365,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        $_COOKIE['tpl'] = $token;
    }

    return $_COOKIE['tpl'];
}

/**
 * SEMENTARA: memberi token ke pesanan yang tokennya masih kosong
 * (pesanan lama, atau pesanan baru dari checkout yang belum menyimpan token).
 * Hapus fungsi ini setelah INSERT di checkout sudah menyimpan token_pelanggan.
 */
function klaimPesanan($conn, $token, $nama)
{
    // 1. Pesanan terakhir di session
    $id = (int)($_SESSION['pesanan_terakhir'] ?? 0);

    if ($id > 0) {
        $stmt = $conn->prepare("
            UPDATE pesanan
            SET token_pelanggan = ?
            WHERE id_pesanan = ?
              AND nama_pembeli = ?
              AND (token_pelanggan IS NULL OR token_pelanggan = '')
        ");
        if ($stmt) {
            $stmt->bind_param("sis", $token, $id, $nama);
            $stmt->execute();
            $stmt->close();
        }
    }

    // 2. Pesanan hari ini atas nama yang sama dan belum bertoken
    if ($nama !== '') {
        $stmt = $conn->prepare("
            UPDATE pesanan
            SET token_pelanggan = ?
            WHERE nama_pembeli = ?
              AND (token_pelanggan IS NULL OR token_pelanggan = '')
              AND tanggal_pesanan >= CURDATE()
              AND tanggal_pesanan < CURDATE() + INTERVAL 1 DAY
        ");
        if ($stmt) {
            $stmt->bind_param("ss", $token, $nama);
            $stmt->execute();
            $stmt->close();
        }
    }
}