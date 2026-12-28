<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$p = db();
$error = '';
$currentUserId = (int) (current_user()['id'] ?? 0);

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$programs = $p->query('SELECT id, name FROM study_programs WHERE is_active=1 ORDER BY name')->fetchAll();

// Proses Reset Password (untuk admin_utama & admin_kaprodi)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_password') {
    verify_csrf();
    $targetUserId = (int) ($_POST['user_id'] ?? 0);
    $newPass = (string) ($_POST['new_password'] ?? '');

    if ($targetUserId <= 0) {
        $_SESSION['flash_error'] = 'ID pengguna tidak valid.';
    } elseif (strlen($newPass) < 12) {
        $_SESSION['flash_error'] = 'Password baru minimal 12 karakter.';
    } else {
        $stmt = $p->prepare('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?');
        $stmt->execute([password_hash($newPass, PASSWORD_DEFAULT), $targetUserId]);
        log_activity($p, 'reset_password', 'user', $targetUserId, ['reset_by' => $currentUserId]);
        $_SESSION['flash_success'] = 'Password pengguna berhasil direset. Pengguna akan diminta mengganti password saat login berikutnya.';
    }

    redirect('/users.php');
}

// Proses Hapus atau Nonaktifkan/Aktifkan Pengguna
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['delete_user', 'toggle_user_status'], true)) {
    verify_csrf();
    $targetUserId = (int) ($_POST['user_id'] ?? 0);

    if ($targetUserId === $currentUserId) {
        $_SESSION['flash_error'] = 'Anda tidak dapat menghapus atau menonaktifkan akun yang sedang digunakan.';
        redirect('/users.php');
    }

    if ($_POST['action'] === 'toggle_user_status') {
        $newStatus = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
        $stmt = $p->prepare('UPDATE users SET is_active = ? WHERE id = ?');
        $stmt->execute([$newStatus, $targetUserId]);
        log_activity($p, $newStatus ? 'activate_user' : 'deactivate_user', 'user', $targetUserId, []);
        $_SESSION['flash_success'] = $newStatus ? 'Akun pengguna diaktifkan kembali.' : 'Akun pengguna berhasil dinonaktifkan.';
    } else {
        // Cek seluruh relasi data agar aman dari error FOREIGN KEY
        $stmtRef = $p->prepare("
            SELECT 
                (SELECT COUNT(*) FROM partners WHERE created_by = ?) +
                (SELECT COUNT(*) FROM cooperation_documents WHERE created_by = ?) +
                (SELECT COUNT(*) FROM document_revisions WHERE submitted_by = ? OR reviewed_by = ?) +
                (SELECT COUNT(*) FROM follow_up_activities WHERE created_by = ? OR reviewed_by = ?) +
                (SELECT COUNT(*) FROM follow_up_documents WHERE uploaded_by = ?)
            AS total_ref
        ");
        $stmtRef->execute([
            $targetUserId, $targetUserId,
            $targetUserId, $targetUserId,
            $targetUserId, $targetUserId,
            $targetUserId,
        ]);
        $totalRef = (int) $stmtRef->fetchColumn();

        if ($totalRef > 0) {
            $stmtDeact = $p->prepare('UPDATE users SET is_active = 0 WHERE id = ?');
            $stmtDeact->execute([$targetUserId]);
            log_activity($p, 'deactivate_user', 'user', $targetUserId, ['reason' => 'has_related_records']);
            $_SESSION['flash_error'] = "Pengguna memiliki {$totalRef} riwayat data/dokumen/monitoring sehingga tidak bisa dihapus permanen. Akun otomatis dinonaktifkan.";
        } else {
            $stmtDel = $p->prepare('DELETE FROM users WHERE id = ?');
            $stmtDel->execute([$targetUserId]);
            log_activity($p, 'delete_user', 'user', $targetUserId, []);
            $_SESSION['flash_success'] = 'Akun pengguna berhasil dihapus.';
        }
    }

    redirect('/users.php');
}

// Proses Buat Pengguna Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');
    $role = (string) ($_POST['role'] ?? '');
    $prodi = ($_POST['prodi_id'] ?? '') !== '' ? (int) $_POST['prodi_id'] : null;

    if ($name === '') {
        $error = 'Nama wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{4,80}$/', $username)) {
        $error = 'Username harus 4–80 karakter dan hanya boleh huruf, angka, titik (.), garis bawah (_), atau tanda hubung (-).';
    } elseif (strlen($pass) < 12) {
        $error = 'Password minimal 12 karakter.';
    } elseif (!in_array($role, ['admin_utama', 'admin_kaprodi'], true)) {
        $error = 'Role tidak valid.';
    } elseif ($role === 'admin_kaprodi' && !$prodi) {
        $error = 'Program studi wajib dipilih untuk akun Admin Kaprodi.';
    } elseif ($role === 'admin_utama' && $prodi) {
        $error = 'Admin Utama tidak boleh terikat pada satu program studi.';
    } else {
        try {
            $s = $p->prepare('INSERT INTO users(name,username,password_hash,role,prodi_id,is_active,must_change_password) VALUES(?,?,?,?,?,1,1)');
            $s->execute([$name, $username, password_hash($pass, PASSWORD_DEFAULT), $role, $prodi]);

            $newUserId = (int) $p->lastInsertId();
            log_activity($p, 'create_user', 'user', $newUserId, ['role' => $role, 'prodi_id' => $prodi]);
            $_SESSION['flash_success'] = 'Akun pengguna baru berhasil dibuat.';

            redirect('/users.php');
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'Duplicate') || $e->getCode() == 23000) {
                $error = 'Username "' . $username . '" sudah digunakan atau data prodi tidak valid (' . $e->getMessage() . ').';
            } else {
                $error = 'Gagal membuat pengguna: ' . $e->getMessage();
            }
        }
    }
}

$users = $p->query('SELECT u.id,u.name,u.username,u.role,u.is_active,sp.name prodi_name FROM users u LEFT JOIN study_programs sp ON sp.id=u.prodi_id ORDER BY u.id')->fetchAll();
page_header('Kelola Pengguna');
?>
<section class="card">
    <h1>Kelola Pengguna</h1>
    <p class="muted">Buat akun Kaprodi atau Admin Utama. Bagikan password awal melalui kanal aman dan minta penggantian setelah login.</p>

    <?php if ($flashSuccess): ?>
        <div style="padding:12px 16px; margin-bottom:16px; background:#dcfce7; color:#166534; border:1px solid #86efac; border-radius:6px;">
            <?= e($flashSuccess) ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert"><?= e($flashError) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$programs): ?>
        <div class="alert">Perhatian: Data program studi aktif di tabel <code>study_programs</code> masih kosong. Tambahkan data prodi terlebih dahulu di database agar bisa membuat akun Admin Kaprodi.</div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="grid">
            <div>
                <label>Nama</label>
                <input name="name" required value="<?= e($_POST['name'] ?? '') ?>">
            </div>
            <div>
                <label>Username</label>
                <input name="username" required minlength="4" value="<?= e($_POST['username'] ?? '') ?>">
            </div>
            <div>
                <label>Password awal (min. 12 karakter)</label>
                <input type="password" name="password" required minlength="12">
            </div>
            <div>
                <label>Role</label>
                <select name="role" id="role" onchange="toggleProdiField()">
                    <option value="admin_kaprodi" <?= (($_POST['role'] ?? '') === 'admin_kaprodi') ? 'selected' : '' ?>>Admin Kaprodi</option>
                    <option value="admin_utama" <?= (($_POST['role'] ?? '') === 'admin_utama') ? 'selected' : '' ?>>Admin Utama</option>
                </select>
            </div>
        </div>
        <div id="prodiwrap">
            <label>Program studi</label>
            <select name="prodi_id" id="prodi_id" required>
                <option value="">Pilih prodi</option>
                <?php foreach ($programs as $sp): ?>
                    <option value="<?= (int) $sp['id'] ?>" <?= ((int) ($_POST['prodi_id'] ?? 0) === (int) $sp['id']) ? 'selected' : '' ?>>
                        <?= e($sp['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="actions">
            <button class="btn">Buat pengguna</button>
        </div>
    </form>
</section>

<section class="card">
    <h2>Pengguna terdaftar</h2>
    <table>
        <tr>
            <th>Nama</th>
            <th>Username</th>
            <th>Peran</th>
            <th>Prodi</th>
            <th>Status</th>
            <th>Aksi</th>
        </tr>
        <?php foreach ($users as $x): ?>
        <tr>
            <td><?= e($x['name']) ?></td>
            <td><?= e($x['username']) ?></td>
            <td><?= e($x['role']) ?></td>
            <td><?= e($x['prodi_name'] ?? '—') ?></td>
            <td><?= ((int) $x['is_active'] === 1) ? 'Aktif' : 'Nonaktif' ?></td>
            <td style="white-space:nowrap;">
                <!-- Tombol Reset Password (berlaku untuk admin_utama & admin_kaprodi) -->
                <button type="button" class="btn secondary" style="padding:4px 10px; font-size:13px;" onclick="openResetPassword(<?= (int) $x['id'] ?>, '<?= e(addslashes($x['username'])) ?>')">Reset Password</button>

                <?php if ((int) $x['id'] !== $currentUserId): ?>
                    <form method="post" action="<?= BASE_URL ?>/users.php" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="toggle_user_status">
                        <input type="hidden" name="user_id" value="<?= (int) $x['id'] ?>">
                        <input type="hidden" name="is_active" value="<?= ((int) $x['is_active'] === 1) ? '0' : '1' ?>">
                        <button type="submit" class="btn secondary" style="padding:4px 10px; font-size:13px;">
                            <?= ((int) $x['is_active'] === 1) ? 'Nonaktifkan' : 'Aktifkan' ?>
                        </button>
                    </form>

                    <form method="post" action="<?= BASE_URL ?>/users.php" style="display:inline;" onsubmit="return confirm('Hapus pengguna ini? Jika sudah memiliki riwayat data, akun akan otomatis dinonaktifkan.');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" value="<?= (int) $x['id'] ?>">
                        <button type="submit" class="btn secondary" style="padding:4px 10px; font-size:13px; color:#991b1b; border-color:#fca5a5;">Hapus</button>
                    </form>
                <?php else: ?>
                    <span class="muted" style="font-size:12px;">Akun Anda</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
</section>

<!-- Form Tersembunyi untuk Reset Password -->
<form id="resetPasswordForm" method="post" action="<?= BASE_URL ?>/users.php" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="reset_password">
    <input type="hidden" name="user_id" id="reset_user_id">
    <input type="hidden" name="new_password" id="reset_new_password">
</form>

<script>
function toggleProdiField() {
    const role = document.getElementById('role').value;
    const wrap = document.getElementById('prodiwrap');
    const select = document.getElementById('prodi_id');
    if (role === 'admin_kaprodi') {
        wrap.style.display = 'block';
        select.required = true;
    } else {
        wrap.style.display = 'none';
        select.required = false;
        select.value = '';
    }
}
function openResetPassword(userId, username) {
    const newPass = prompt('Masukkan password baru untuk "' + username + '" (minimal 12 karakter):');
    if (newPass === null) return;
    if (newPass.length < 12) {
        alert('Password minimal 12 karakter.');
        return;
    }
    document.getElementById('reset_user_id').value = userId;
    document.getElementById('reset_new_password').value = newPass;
    document.getElementById('resetPasswordForm').submit();
}
toggleProdiField();
</script>
<?php page_footer(); ?>