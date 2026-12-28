<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin(); // Hanya admin_utama yang dapat mengakses & mengedit mitra
$p = db();
$error = '';

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Proses Hapus Mitra
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_partner') {
    verify_csrf();
    $partnerId = (int) ($_POST['partner_id'] ?? 0);

    if ($partnerId <= 0) {
        $_SESSION['flash_error'] = 'ID mitra tidak valid.';
        redirect('/partners.php');
    }

    $stmtCheck = $p->prepare('SELECT COUNT(*) FROM cooperation_documents WHERE partner_id = ?');
    $stmtCheck->execute([$partnerId]);
    $docCount = (int) $stmtCheck->fetchColumn();

    if ($docCount > 0) {
        $_SESSION['flash_error'] = "Mitra tidak dapat dihapus karena masih memiliki {$docCount} dokumen kerja sama.";
    } else {
        $stmtDel = $p->prepare('DELETE FROM partners WHERE id = ?');
        $stmtDel->execute([$partnerId]);
        log_activity($p, 'delete_partner', 'partner', $partnerId, [
            'deleted_by' => current_user()['id'],
        ]);
        $_SESSION['flash_success'] = 'Data mitra berhasil dihapus.';
    }

    redirect('/partners.php');
}

// Proses Update / Edit Mitra
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_partner') {
    verify_csrf();
    $partnerId = (int) ($_POST['partner_id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $cat = strtolower(trim((string) ($_POST['category'] ?? 'dalam_negeri')));
    $country = trim((string) ($_POST['country'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $website = trim((string) ($_POST['website'] ?? ''));

    if ($partnerId <= 0 || $name === '' || !in_array($cat, ['dalam_negeri', 'luar_negeri'], true)) {
        $error = 'Data mitra tidak valid. Nama mitra dan kategori wajib diisi.';
    } else {
        $s = $p->prepare('UPDATE partners SET name=?, category=?, country=?, address=?, website=? WHERE id=?');
        $s->execute([$name, $cat, $country ?: null, $address ?: null, $website ?: null, $partnerId]);
        log_activity($p, 'update_partner', 'partner', $partnerId, ['name' => $name]);
        $_SESSION['flash_success'] = 'Data mitra berhasil diperbarui.';
        redirect('/partners.php');
    }
}

// Proses Tambah Mitra
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $cat = strtolower(trim((string) ($_POST['category'] ?? 'dalam_negeri')));
    $country = trim((string) ($_POST['country'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $website = trim((string) ($_POST['website'] ?? ''));

    if ($name === '' || !in_array($cat, ['dalam_negeri', 'luar_negeri'], true)) {
        $error = 'Nama mitra dan kategori wajib valid.';
    } else {
        $s = $p->prepare('INSERT INTO partners(name,category,country,address,website,created_by) VALUES(?,?,?,?,?,?)');
        $s->execute([$name, $cat, $country ?: null, $address ?: null, $website ?: null, current_user()['id']]);
        log_activity($p, 'create_partner', 'partner', (int) $p->lastInsertId(), ['name' => $name]);
        $_SESSION['flash_success'] = 'Data mitra berhasil ditambahkan.';
        redirect('/partners.php');
    }
}

// Cek apakah sedang dalam mode edit
$editPartner = null;
$editId = (int) ($_GET['edit_id'] ?? 0);
if ($editId > 0) {
    $stmtEdit = $p->prepare('SELECT * FROM partners WHERE id = ?');
    $stmtEdit->execute([$editId]);
    $editPartner = $stmtEdit->fetch() ?: null;
}

// Pencarian & Paginasi
$q = trim((string) ($_GET['q'] ?? ''));
$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(name LIKE ? OR country LIKE ? OR address LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term);
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countSql = 'SELECT COUNT(*) FROM partners ' . $whereSql;
$countStmt = $p->prepare($countSql);
$countStmt->execute($params);
$totalPartners = (int) $countStmt->fetchColumn();

$perPage = 10;
$totalPages = max(1, (int) ceil($totalPartners / $perPage));
$page = max(1, (int) ($_GET['page'] ?? 1));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = 'SELECT * FROM partners ' . $whereSql . ' ORDER BY name LIMIT ' . $perPage . ' OFFSET ' . $offset;
$stmt = $p->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

function partner_pagination_url(int $targetPage): string {
    $params = $_GET;
    $params['page'] = $targetPage;
    return BASE_URL . '/partners.php?' . http_build_query($params);
}

page_header('Kelola Mitra');
?>
<section class="card">
    <h1><?= $editPartner ? 'Edit Mitra' : 'Kelola Mitra' ?></h1>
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

    <form method="post" action="<?= BASE_URL ?>/partners.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php if ($editPartner): ?>
            <input type="hidden" name="action" value="update_partner">
            <input type="hidden" name="partner_id" value="<?= (int) $editPartner['id'] ?>">
        <?php endif; ?>
        <div class="grid">
            <div>
                <label>Nama mitra</label>
                <input name="name" required value="<?= e($editPartner['name'] ?? '') ?>">
            </div>
            <div>
                <label>Kategori</label>
                <?php $selCat = strtolower($editPartner['category'] ?? 'dalam_negeri'); ?>
                <select name="category">
                    <option value="dalam_negeri" <?= $selCat === 'dalam_negeri' ? 'selected' : '' ?>>Dalam Negeri</option>
                    <option value="luar_negeri" <?= $selCat === 'luar_negeri' ? 'selected' : '' ?>>Luar Negeri</option>
                </select>
            </div>
            <div>
                <label>Negara</label>
                <input name="country" value="<?= e($editPartner['country'] ?? '') ?>">
            </div>
            <div>
                <label>Website</label>
                <input name="website" type="url" placeholder="https://" value="<?= e($editPartner['website'] ?? '') ?>">
            </div>
        </div>
        <label>Alamat</label>
        <textarea name="address" rows="2"><?= e($editPartner['address'] ?? '') ?></textarea>
        <div class="actions">
            <button class="btn"><?= $editPartner ? 'Simpan Perubahan' : 'Tambah mitra' ?></button>
            <?php if ($editPartner): ?>
                <a class="btn secondary" href="<?= BASE_URL ?>/partners.php">Batal Edit</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="card">
    <h2>Data mitra</h2>

    <form method="get" action="<?= BASE_URL ?>/partners.php" style="margin-bottom: 16px;">
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama mitra, negara, atau alamat..." style="flex: 1; min-width: 220px;">
            <button class="btn" type="submit">Cari</button>
            <?php if ($q !== ''): ?>
                <a class="btn secondary" href="<?= BASE_URL ?>/partners.php">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if (!$rows): ?>
        <p class="muted">Tidak ada data mitra yang cocok dengan pencarian.</p>
    <?php else: ?>
        <table>
            <tr>
                <th>Nama</th>
                <th>Kategori</th>
                <th>Negara</th>
                <th>Website</th>
                <th>Aksi</th>
            </tr>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= e($r['name']) ?></td>
                <td><?= strtolower($r['category']) === 'luar_negeri' ? 'Luar Negeri' : 'Dalam Negeri' ?></td>
                <td><?= e($r['country'] ?? '—') ?></td>
                <td><?= e($r['website'] ?? '—') ?></td>
                <td style="white-space:nowrap;">
                    <a class="btn secondary" style="padding:4px 10px; font-size:13px;" href="<?= BASE_URL ?>/partners.php?edit_id=<?= (int) $r['id'] ?>">Edit</a>
                    <form method="post" action="<?= BASE_URL ?>/partners.php" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus mitra ini?');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete_partner">
                        <input type="hidden" name="partner_id" value="<?= (int) $r['id'] ?>">
                        <button type="submit" class="btn secondary" style="padding:4px 10px; font-size:13px; color:#991b1b; border-color:#fca5a5;">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>

        <?php if ($totalPages > 1): ?>
        <nav class="actions" aria-label="Navigasi halaman mitra" style="justify-content:center;align-items:center;margin-top:16px;flex-wrap:wrap">
            <?php if ($page > 1): ?>
                <a class="btn secondary" href="<?= e(partner_pagination_url($page - 1)) ?>">Sebelumnya</a>
            <?php endif; ?>

            <?php for ($pg = max(1, $page - 2); $pg <= min($totalPages, $page + 2); $pg++): ?>
                <a class="btn <?= $pg === $page ? '' : 'secondary' ?>" href="<?= e(partner_pagination_url($pg)) ?>"><?= $pg ?></a>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a class="btn secondary" href="<?= e(partner_pagination_url($page + 1)) ?>">Selanjutnya</a>
            <?php endif; ?>

            <span class="muted" style="align-self:center">Halaman <?= $page ?> dari <?= $totalPages ?> · <?= $totalPartners ?> mitra ditemukan</span>
        </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php page_footer(); ?>