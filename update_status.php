<?php
require 'config/database.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require 'config/akses.php';
if (!isset($_SESSION['id_penjual'])) { 
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); 
    exit; 
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_pesanan = (int)($_POST['id_pesanan'] ?? 0);

    // Kasir hanya boleh mengubah pesanan miliknya (atau pesanan online); admin boleh semua
    if (!boleh_akses_pesanan($conn, $id_pesanan, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak berhak mengubah pesanan ini']);
        exit;
    }
    $status_pesanan = $_POST['status_pesanan'];

    $stmt = $conn->prepare("UPDATE pesanan SET status_pesanan = ? WHERE id_pesanan = ?");
    $stmt->bind_param("si", $status_pesanan, $id_pesanan);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $conn->error]);
    }
    $stmt->close();
}
?>