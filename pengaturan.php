<?php
/**
 * api/pengaturan.php
 * GET /api/pengaturan.php - Baca pengaturan
 * POST /api/pengaturan.php - Simpan pengaturan
 */
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    requireRole('admin', 'guru');
} else {
    requireRole('admin');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $data = [];
    $res = $koneksi->query("SELECT kunci, nilai FROM pengaturan");
    while ($row = $res->fetch_assoc()) {
        $data[$row['kunci']] = $row['nilai'];
    }
    jsonResponse(['success' => true, 'data' => $data]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    
    if (is_array($body)) {
        $stmt = $koneksi->prepare("UPDATE pengaturan SET nilai = ? WHERE kunci = ?");
        foreach ($body as $kunci => $nilai) {
            $stmt->bind_param('ss', $nilai, $kunci);
            $stmt->execute();
        }
        $stmt->close();
    }
    
    jsonResponse(['success' => true, 'message' => 'Pengaturan berhasil disimpan.']);
}
