<?php
/**
 * api/auth.php
 * Login dan Logout
 *
 * POST ?action=login  { username, password }
 * POST ?action=logout
 * GET  ?action=me     (cek session aktif)
 */

require_once __DIR__ . '/config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    // ─── LOGIN ───────────────────────────────────────────────
    case 'login':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(['success' => false, 'message' => 'Method tidak valid.'], 405);
        }

        $body     = json_decode(file_get_contents('php://input'), true);
        $username = trim($body['username'] ?? $_POST['username'] ?? '');
        $password = $body['password'] ?? $_POST['password'] ?? '';
        $role     = $body['role']     ?? $_POST['role']     ?? '';

        if (!$username || !$password) {
            jsonResponse(['success' => false, 'message' => 'Username dan password wajib diisi.'], 400);
        }

        // Cari user di database
        $stmt = $koneksi->prepare(
            "SELECT u.id, u.username, u.password, u.role, u.nama_lengkap, u.aktif
             FROM users u
             WHERE u.username = ? AND u.aktif = 1
             LIMIT 1"
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user   = $result->fetch_assoc();
        $stmt->close();

        if (!$user) {
            jsonResponse(['success' => false, 'message' => 'Username tidak ditemukan atau akun nonaktif.'], 401);
        }

        // Verifikasi password (plain text sesuai permintaan)
        if ($password !== $user['password']) {
            jsonResponse(['success' => false, 'message' => 'Password salah.'], 401);
        }

        // Validasi role jika dikirim dari frontend
        if ($role && $user['role'] !== $role) {
            jsonResponse(['success' => false, 'message' => 'Role tidak sesuai. Pilih role yang benar.'], 401);
        }

        // Simpan session
        $_SESSION['user_id']      = $user['id'];
        $_SESSION['username']     = $user['username'];
        $_SESSION['role']         = $user['role'];
        $_SESSION['nama_lengkap'] = $user['nama_lengkap'];

        // Ambil data tambahan sesuai role
        $extra = [];
        if ($user['role'] === 'siswa') {
            $s = $koneksi->prepare("SELECT si.nis, si.kelas_id, k.nama_kelas FROM siswa si LEFT JOIN kelas k ON si.kelas_id=k.id WHERE si.user_id=?");
            $s->bind_param('i', $user['id']);
            $s->execute();
            $extra = $s->get_result()->fetch_assoc() ?? [];
            $s->close();
            $_SESSION['nis']       = $extra['nis'] ?? '';
            $_SESSION['kelas_id']  = $extra['kelas_id'] ?? null;
            $redirect = '/absen/student/dashboard.html';
        } elseif ($user['role'] === 'guru') {
            $s = $koneksi->prepare("SELECT id, nip FROM guru WHERE user_id=?");
            $s->bind_param('i', $user['id']);
            $s->execute();
            $extra = $s->get_result()->fetch_assoc() ?? [];
            $s->close();
            $_SESSION['guru_id'] = $extra['id'] ?? null;
            $redirect = '/absen/teacher/dashboard.html';
        } else {
            $redirect = '/absen/admin/dashboard.html';
        }

        jsonResponse([
            'success'      => true,
            'message'      => 'Login berhasil.',
            'nama'         => $user['nama_lengkap'],
            'role'         => $user['role'],
            'redirect'     => $redirect,
            'extra'        => $extra,
        ]);
        break;

    // ─── LOGOUT ──────────────────────────────────────────────
    case 'logout':
        session_destroy();
        jsonResponse(['success' => true, 'message' => 'Logout berhasil.', 'redirect' => '/absen/index.html']);
        break;

    // ─── CEK SESSION ─────────────────────────────────────────
    case 'me':
        if (empty($_SESSION['user_id'])) {
            jsonResponse(['success' => false, 'loggedIn' => false], 401);
        }
        jsonResponse([
            'success'      => true,
            'loggedIn'     => true,
            'user_id'      => $_SESSION['user_id'],
            'nama'         => $_SESSION['nama_lengkap'],
            'role'         => $_SESSION['role'],
            'username'     => $_SESSION['username'],
        ]);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak dikenal.'], 400);
}
