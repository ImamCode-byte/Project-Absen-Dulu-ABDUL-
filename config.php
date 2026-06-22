<?php
/**
 * api/config.php
 * Konfigurasi koneksi database db_absen
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'db_absen');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Set default timezone ke WIB (Waktu Indonesia Barat)
date_default_timezone_set('Asia/Jakarta');

// Koneksi database
$koneksi = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$koneksi->set_charset(DB_CHARSET);

if ($koneksi->connect_error) {
    http_response_code(500);
    die(json_encode([
        'success' => false,
        'message' => 'Koneksi database gagal: ' . $koneksi->connect_error
    ]));
}

// Mulai session PHP
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Helper: kirim response JSON
function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Helper: cek apakah user sudah login, redirect jika belum
function requireLogin() {
    if (empty($_SESSION['user_id'])) {
        jsonResponse(['success' => false, 'message' => 'Sesi habis. Silakan login ulang.', 'redirect' => '/absen/index.html'], 401);
    }
}

// Helper: cek role tertentu
function requireRole(...$roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], $roles)) {
        jsonResponse(['success' => false, 'message' => 'Akses ditolak.'], 403);
    }
}

// Header CORS untuk development lokal
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }
