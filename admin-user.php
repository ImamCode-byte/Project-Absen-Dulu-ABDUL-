<?php
/**
 * api/admin-user.php
 * CRUD Data Admin (Admin Panel)
 * GET    ?search=
 * POST   (tambah atau edit admin)
 * DELETE ?id=X
 */
require_once __DIR__ . '/config.php';
requireRole('admin');

$method = $_SERVER['REQUEST_METHOD'];

// ─── GET: List semua admin ─────────────────────────────────
if ($method === 'GET') {
    $search = $_GET['search'] ?? '';

    $query = "SELECT id, username, nama_lengkap, email, no_hp, foto, aktif, created_at
              FROM users
              WHERE role = 'admin'";

    $params = [];
    $types  = '';

    if ($search) {
        $query .= " AND (username LIKE ? OR nama_lengkap LIKE ? OR email LIKE ?)";
        $s = "%$search%";
        $params[] = $s; $params[] = $s; $params[] = $s;
        $types .= 'sss';
    }

    $query .= " ORDER BY nama_lengkap";

    $stmt = $koneksi->prepare($query);
    if ($types) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $data = [];
    while ($row = $res->fetch_assoc()) {
        $data[] = $row;
    }
    $stmt->close();

    jsonResponse(['success' => true, 'data' => $data]);
}

// ─── POST: Tambah atau Edit admin ─────────────────────────
if ($method === 'POST') {
    $is_json = (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false);
    $body = $is_json ? (json_decode(file_get_contents('php://input'), true) ?? []) : $_POST;

    $id           = $body['id'] ?? ($_GET['id'] ?? null);
    $username     = trim($body['username'] ?? '');
    $nama_lengkap = trim($body['nama_lengkap'] ?? '');
    $email        = !empty($body['email']) ? $body['email'] : null;
    $no_hp        = !empty($body['no_hp']) ? $body['no_hp'] : null;
    $aktif        = isset($body['aktif']) ? (int)$body['aktif'] : 1;

    if (!$nama_lengkap || (!$id && !$username)) {
        jsonResponse(['success' => false, 'message' => 'Username dan Nama Lengkap wajib diisi.'], 400);
    }

    // Upload Foto
    $foto_path = null;
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png'])) {
            $name = 'admin_' . time() . '_' . rand(1000,9999) . '.' . $ext;
            $upload_dir = __DIR__ . '/../uploads/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            if (move_uploaded_file($_FILES['foto']['tmp_name'], $upload_dir . $name)) {
                $foto_path = 'uploads/' . $name;
            }
        }
    }

    try {
        if ($id) {
            // ── EDIT ──
            // Cek apakah ID ini memang admin dan bukan diri sendiri yang dihapus
            $check = $koneksi->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin'");
            $check->bind_param('i', $id);
            $check->execute();
            if ($check->get_result()->num_rows === 0) throw new Exception('Admin tidak ditemukan.');
            $check->close();

            $query_update = "UPDATE users SET nama_lengkap=?, email=?, no_hp=?, aktif=?";
            $params_update = [$nama_lengkap, $email, $no_hp, $aktif];
            $types_update  = "sssi";

            if ($foto_path) {
                $query_update .= ", foto=?";
                $params_update[] = $foto_path;
                $types_update .= "s";
            }
            if (!empty($body['password'])) {
                $query_update .= ", password=?";
                $params_update[] = $body['password'];
                $types_update .= "s";
            }
            $query_update .= " WHERE id=?";
            $params_update[] = $id;
            $types_update .= "i";

            $u = $koneksi->prepare($query_update);
            $u->bind_param($types_update, ...$params_update);
            $u->execute();
            $u->close();

            jsonResponse(['success' => true, 'message' => 'Data admin berhasil diperbarui.']);
        } else {
            // ── INSERT ──
            // Cek duplikat username
            $cek = $koneksi->prepare("SELECT id FROM users WHERE username = ?");
            $cek->bind_param('s', $username);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) throw new Exception("Username '$username' sudah digunakan.");
            $cek->close();

            $password_default = !empty($body['password']) ? $body['password'] : $username;

            if ($foto_path) {
                $u = $koneksi->prepare("INSERT INTO users (username, password, role, nama_lengkap, email, no_hp, foto) VALUES (?, ?, 'admin', ?, ?, ?, ?)");
                $u->bind_param('ssssss', $username, $password_default, $nama_lengkap, $email, $no_hp, $foto_path);
            } else {
                $u = $koneksi->prepare("INSERT INTO users (username, password, role, nama_lengkap, email, no_hp) VALUES (?, ?, 'admin', ?, ?, ?)");
                $u->bind_param('sssss', $username, $password_default, $nama_lengkap, $email, $no_hp);
            }
            $u->execute();
            $new_id = $u->insert_id;
            $u->close();

            jsonResponse(['success' => true, 'message' => 'Admin baru berhasil ditambahkan.', 'id' => $new_id], 201);
        }
    } catch (Exception $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

// ─── DELETE: Hapus admin ───────────────────────────────────
if ($method === 'DELETE') {
    $id = $_GET['id'] ?? null;
    if (!$id) jsonResponse(['success' => false, 'message' => 'ID admin diperlukan.'], 400);

    // Jangan hapus diri sendiri (jika ada session, bisa dicek; untuk aman, cegah hapus admin terakhir)
    $count_stmt = $koneksi->query("SELECT COUNT(*) as total FROM users WHERE role = 'admin' AND aktif = 1");
    $count = $count_stmt->fetch_assoc()['total'];
    if ($count <= 1) {
        jsonResponse(['success' => false, 'message' => 'Tidak bisa menghapus admin terakhir yang aktif!'], 403);
    }

    $d = $koneksi->prepare("DELETE FROM users WHERE id = ? AND role = 'admin'");
    $d->bind_param('i', $id);
    if ($d->execute() && $d->affected_rows > 0) {
        jsonResponse(['success' => true, 'message' => 'Admin berhasil dihapus.']);
    } else {
        jsonResponse(['success' => false, 'message' => 'Gagal menghapus atau admin tidak ditemukan.'], 404);
    }
}
