<?php
// Menerima token dari tombol "Masuk dengan Google", memverifikasinya ke Google,
// lalu menyimpan identitas pelanggan (ID akun Google) di sesi.
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'config/google.php';

function jawab($ok, $pesan = '')
{
    echo json_encode(['ok' => $ok, 'pesan' => $pesan]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jawab(false, 'Metode tidak valid.');
}
if (!defined('GOOGLE_CLIENT_ID') || strpos(GOOGLE_CLIENT_ID, 'ISI_') === 0) {
    jawab(false, 'Google Client ID belum diisi di config/google.php.');
}

$data = json_decode(file_get_contents('php://input'), true);
$credential = is_array($data) ? ($data['credential'] ?? '') : '';
if (!is_string($credential) || !preg_match('/^[A-Za-z0-9._-]+$/', $credential)) {
    jawab(false, 'Token login tidak valid.');
}

// Verifikasi token ke Google (tanpa library tambahan)
$url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential);
$hasil = false;
$galat = '';

if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $hasil = curl_exec($ch);
    $galat = curl_error($ch);
    curl_close($ch);
} else {
    $konteks = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
    $hasil = @file_get_contents($url, false, $konteks);
    if ($hasil === false) { $galat = 'file_get_contents gagal'; }
}

if ($hasil === false) {
    jawab(false, 'Tidak bisa menghubungi Google: ' . $galat);
}

$info = json_decode($hasil, true);
if (!is_array($info) || empty($info['sub'])) {
    jawab(false, 'Login Google ditolak.');
}
if (($info['aud'] ?? '') !== GOOGLE_CLIENT_ID) {
    jawab(false, 'Token ini bukan untuk aplikasi ini.');
}
if (!in_array($info['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) {
    jawab(false, 'Penerbit token tidak dikenal.');
}
if ((int)($info['exp'] ?? 0) < time()) {
    jawab(false, 'Token sudah kedaluwarsa, coba lagi.');
}

$google_id = (string)$info['sub'];
$email     = (string)($info['email'] ?? '');
$nama      = trim((string)($info['name'] ?? ''));
if ($nama === '') { $nama = ($email !== '') ? strstr($email, '@', true) : 'Pelanggan'; }

// Kalau yang masuk akun Google yang berbeda, bersihkan data sesi pelanggan sebelumnya
if (($_SESSION['google_id'] ?? '') !== $google_id) {
    unset($_SESSION['nama_pelanggan'], $_SESSION['pesanan_terakhir']);
    $_SESSION['keranjang'] = [];
}

session_regenerate_id(true);
$_SESSION['google_id']    = $google_id;
$_SESSION['google_email'] = $email;
$_SESSION['google_nama']  = $nama;

jawab(true);
