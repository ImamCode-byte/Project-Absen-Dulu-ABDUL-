<?php
/**
 * api/guru.php
 * CRUD Data Guru (Admin)
 * GET    ?search=
 * POST   (tambah atau edit guru)
 * DELETE ?id=X
 */
require_once __DIR__ . '/config.php';
requireRole('admin');

$method = $_SERVER['REQUEST_METHOD'];

// ─── GET: List semua guru ──────────────────────────────────
if ($method === 'GET') {
    $search = $_GET['search'] ?? '';

    $query = "SELECT g.id, g.nip, g.mata_pelajaran, g.user_id, u.nama_lengkap, u.email, u.no_hp, u.foto, u.aktif 
              FROM guru g 
              JOIN users u ON g.user_id = u.id 
              WHERE 1=1";
    
    $params = [];
    $types = '';

    if ($search) {
        $query .= " AND (g.nip LIKE ? OR u.nama_lengkap LIKE ? OR g.mata_pelajaran LIKE ?)";
        $searchParam = "%$search%";
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
        $types .= 'sss';
    }

    $query .= " ORDER BY u.nama_lengkap";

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

// ─── POST: Tambah atau Edit guru ─────────────────────────
if ($method === 'POST') {
    $is_json = (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false);
    $body = $is_json ? (json_decode(file_get_contents('php://input'), true) ?? []) : $_POST;

    $id             = $body['id'] ?? ($_GET['id'] ?? null); // Jika ada ID berarti Edit
    $nip            = trim($body['nip'] ?? '');
    $nama_lengkap   = trim($body['nama_lengkap'] ?? '');
    $password       = !empty($body['password']) ? $body['password'] : $nip; // Default password = NIP
    $mata_pelajaran = trim($body['mata_pelajaran'] ?? '');
    $email          = !empty($body['email']) ? $body['email'] : null;
    $no_hp          = !empty($body['no_hp']) ? $body['no_hp'] : null;
    $aktif          = isset($body['aktif']) ? (int)$body['aktif'] : 1;

    if (!$nama_lengkap || (!$id && !$nip)) {
        jsonResponse(['success' => false, 'message' => 'NIP dan Nama Lengkap wajib diisi.'], 400);
    }

    // DEBUG LOGGING
    file_put_contents(__DIR__ . '/debug_upload.txt', "METHOD: $method\nFILES: " . print_r($_FILES, true) . "\nPOST: " . print_r($_POST, true) . "\nBODY: " . print_r($body, true));

    // Upload Foto Handling
    $foto_path = null;
    if (isset($_FILES['foto'])) {
        if ($_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['foto']['tmp_name'];
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png'];
            if (in_array($ext, $allowed)) {
                $name = 'guru_' . time() . '_' . rand(1000,9999) . '.' . $ext;
                $upload_dir = __DIR__ . '/../uploads/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                if (move_uploaded_file($tmp, $upload_dir . $name)) {
                    $foto_path = 'uploads/' . $name;
                } else {
                    jsonResponse(['success' => false, 'message' => 'Gagal memindahkan file foto yang diupload.'], 500);
                }
            } else {
                jsonResponse(['success' => false, 'message' => 'Format foto tidak didukung (harus JPG/JPEG/PNG).'], 400);
            }
        } else {
            jsonResponse(['success' => false, 'message' => 'Error upload foto: ' . $_FILES['foto']['error']], 400);
        }
    }

    $koneksi->begin_transaction();
    try {
        if ($id) {
            // -- EDIT MODE --
            $g = $koneksi->prepare("SELECT user_id FROM guru WHERE id = ?");
            $g->bind_param('i', $id);
            $g->execute();
            $row = $g->get_result()->fetch_assoc();
            $g->close();
            if (!$row) throw new Exception('Guru tidak ditemukan.');
            $user_id = $row['user_id'];

            // Update tabel users
            $query_update = "UPDATE users SET nama_lengkap=?, email=?, no_hp=?, aktif=?";
            $params_update = [$nama_lengkap, $email, $no_hp, $aktif];
            $types_update = "sssi";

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
            $params_update[] = $user_id;
            $types_update .= "i";

            $u = $koneksi->prepare($query_update);
            $u->bind_param($types_update, ...$params_update);
            $u->execute();
            $u->close();

            // Update tabel guru
            // NIP tidak boleh diganti saat edit demi konsistensi username (sesuai best practice absen ini)
            $s = $koneksi->prepare("UPDATE guru SET mata_pelajaran=? WHERE id=?");
            $s->bind_param('si', $mata_pelajaran, $id);
            $s->execute();
            $s->close();

            $koneksi->commit();
            jsonResponse(['success' => true, 'message' => 'Data guru berhasil diperbarui.']);
        } else {
            // -- INSERT MODE --
            // Cek duplikat NIP
            $cek = $koneksi->prepare("SELECT id FROM guru WHERE nip = ?");
            $cek->bind_param('s', $nip);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) throw new Exception("NIP '$nip' sudah terdaftar.");
            $cek->close();

            // Cek duplikat username di tabel users
            $cek2 = $koneksi->prepare("SELECT id FROM users WHERE username = ?");
            $cek2->bind_param('s', $nip);
            $cek2->execute();
            if ($cek2->get_result()->num_rows > 0) throw new Exception("Username/NIP '$nip' sudah digunakan.");
            $cek2->close();

            // 1. Insert ke tabel users
            if ($foto_path) {
                $u = $koneksi->prepare("INSERT INTO users (username, password, role, nama_lengkap, email, no_hp, foto) VALUES (?, ?, 'guru', ?, ?, ?, ?)");
                $u->bind_param('ssssss', $nip, $password, $nama_lengkap, $email, $no_hp, $foto_path);
            } else {
                $u = $koneksi->prepare("INSERT INTO users (username, password, role, nama_lengkap, email, no_hp) VALUES (?, ?, 'guru', ?, ?, ?)");
                $u->bind_param('sssss', $nip, $password, $nama_lengkap, $email, $no_hp);
            }
            $u->execute();
            $user_id = $u->insert_id;
            $u->close();

            // 2. Insert ke tabel guru
            $s = $koneksi->prepare("INSERT INTO guru (user_id, nip, mata_pelajaran) VALUES (?, ?, ?)");
            $s->bind_param('iss', $user_id, $nip, $mata_pelajaran);
            $s->execute();
            $guru_id = $s->insert_id;
            $s->close();

            $koneksi->commit();
            jsonResponse(['success' => true, 'message' => 'Guru berhasil ditambahkan.', 'id' => $guru_id], 201);
        }
    } catch (Exception $e) {
        $koneksi->rollback();
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

// ─── DELETE: Hapus guru ────────────────────────────────────
if ($method === 'DELETE') {
    $id = $_GET['id'] ?? null;
    if (!$id) jsonResponse(['success' => false, 'message' => 'ID guru diperlukan.'], 400);

    // Ambil user_id dari guru
    $g = $koneksi->prepare("SELECT user_id FROM guru WHERE id = ?");
    $g->bind_param('i', $id);
    $g->execute();
    $row = $g->get_result()->fetch_assoc();
    $g->close();

    if (!$row) jsonResponse(['success' => false, 'message' => 'Guru tidak ditemukan.'], 404);

    // Hapus dari users (cascade constraint biasanya akan menghapus guru otomatis)
    // Jika tidak cascade, kita harus hapus dari tabel guru secara eksplisit dulu.
    // Mari hapus eksplisit demi keamanan:
    $koneksi->begin_transaction();
    try {
        $del_guru = $koneksi->prepare("DELETE FROM guru WHERE id = ?");
        $del_guru->bind_param('i', $id);
        $del_guru->execute();
        $del_guru->close();

        $del_user = $koneksi->prepare("DELETE FROM users WHERE id = ?");
        $del_user->bind_param('i', $row['user_id']);
        $del_user->execute();
        $del_user->close();

        $koneksi->commit();
        jsonResponse(['success' => true, 'message' => 'Guru berhasil dihapus.']);
    } catch (Exception $e) {
        $koneksi->rollback();
        jsonResponse(['success' => false, 'message' => 'Gagal menghapus guru: ' . $e->getMessage()], 500);
    }
}
