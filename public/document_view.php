<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_login();
$p = db();
$u = current_user();
$id = (int)($_GET['id'] ?? 0);

if (!can_access_document($p, $id, $u)) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

// PERBAIKAN: Menambahkan r.partner_id dan r.prodi_responsible_id secara eksplisit
$s = $p->prepare('SELECT d.*, r.partner_id, r.prodi_responsible_id, r.id revision_id, r.revision_number, r.title, r.document_type, r.document_number, r.start_date, r.end_date, r.file_path, r.revision_status, r.change_reason, r.review_notes, pa.name partner, sp.name responsible FROM cooperation_documents d JOIN document_revisions r ON r.id=d.current_revision_id JOIN partners pa ON pa.id=r.partner_id JOIN study_programs sp ON sp.id=r.prodi_responsible_id WHERE d.id=?');
$s->execute([$id]);
$d = $s->fetch();

if (!$d) {
    http_response_code(404);
    exit('Dokumen belum memiliki versi.');
}

$s = $p->prepare('SELECT sp.name, dp.relationship_type FROM document_programs dp JOIN study_programs sp ON sp.id=dp.prodi_id WHERE dp.document_id=? ORDER BY dp.relationship_type, sp.name');
$s->execute([$id]);
$programs = $s->fetchAll();

$canManage = can_manage_document($p, $id, $u);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_revision'])) {
    verify_csrf();
    if (!$canManage) {
        http_response_code(403);
        exit('Hanya penanggung jawab dokumen yang dapat mengajukan revisi.');
    }
    
    if ($d['status'] === 'archived') {
        $error = 'Dokumen arsip tidak dapat direvisi.';
    } else {
        $pending = $p->prepare("SELECT COUNT(*) FROM document_revisions WHERE document_id=? AND revision_status='pending'");
        $pending->execute([$id]);
        
        if ($pending->fetchColumn()) {
            $error = 'Masih ada pengajuan yang menunggu keputusan.';
        } else {
            try {
                $newFile = null;
                $p->beginTransaction();
                
                $last = $p->prepare('SELECT COALESCE(MAX(revision_number), 0) + 1 FROM document_revisions WHERE document_id=?');
                $last->execute([$id]);
                $num = (int)$last->fetchColumn();
                
                $reason = trim((string)($_POST['change_reason'] ?? ''));
                $title = trim((string)($_POST['title'] ?? ''));
                $type = (string)($_POST['document_type'] ?? 'MoU');
                $number = trim((string)($_POST['document_number'] ?? ''));
                $start = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
                $end = !empty($_POST['end_date']) ? $_POST['end_date'] : null;

                if ($title === '' || $reason === '' || !in_array($type, ['MoU', 'MoA', 'IA', 'Lainnya'], true)) {
                    throw new RuntimeException();
                }

                $r = $p->prepare("INSERT INTO document_revisions(document_id, revision_number, partner_id, prodi_responsible_id, document_type, document_number, title, start_date, end_date, file_path, change_reason, revision_status, submitted_by, submitted_at) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW())");
                
                $newFile = upload_document_file($_FILES['document_file'] ?? []);
                $filePath = $newFile ?? $d['file_path'];
                
                $r->execute([$id, $num, $d['partner_id'], $d['prodi_responsible_id'], $type, $number ?: null, $title, $start, $end, $filePath, $reason, $u['id']]);
                $rid = (int)$p->lastInsertId();

                $a = $p->prepare('INSERT INTO document_revision_programs(revision_id, prodi_id, relationship_type) SELECT ?, prodi_id, relationship_type FROM document_programs WHERE document_id=?');
                $a->execute([$rid, $id]);

                log_activity($p, 'submit_revision', 'document_revision', $rid, ['document_id' => $id, 'revision_number' => $num]);
                $p->commit();
                
                redirect('/document_view.php?id=' . $id);
            } catch (Throwable $e) {
                if ($p->inTransaction()) {
                    $p->rollBack();
                }
                if (!empty($newFile)) {
                    $saved = dirname(__DIR__) . '/' . $newFile;
                    if (is_file($saved)) {
                        @unlink($saved);
                    }
                }
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'Revisi gagal diajukan. Periksa semua data.';
            }
        }
    }
}

page_header('Detail Dokumen');
?>
<section class="card">
    <a href="<?= BASE_URL ?>/dashboard.php">← Dashboard</a>
    <h1 style="margin-top:15px"><?= e($d['title']) ?></h1>
    <p><span class="badge"><?= e($d['status']) ?></span> <span class="badge">Versi <?= (int)$d['revision_number'] ?></span></p>
    <div class="grid">
        <div><span class="muted">Mitra</span><p><strong><?= e($d['partner']) ?></strong></p></div>
        <div><span class="muted">Jenis / Nomor</span><p><strong><?= e($d['document_type']) ?> · <?= e($d['document_number'] ?? '—') ?></strong></p></div>
        <div><span class="muted">Masa berlaku</span><p><strong><?= e($d['start_date'] ?? '—') ?> – <?= e($d['end_date'] ?? '—') ?></strong></p></div>
        <div><span class="muted">Penanggung jawab</span><p><strong><?= e($d['responsible']) ?></strong></p></div>
    </div>
    <h2>Prodi terkait</h2>
    <ul>
        <?php foreach ($programs as $x): ?>
            <li><?= e($x['name']) ?> — <?= e($x['relationship_type']) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if (!empty($d['file_path'])): ?>
        <p><a class="btn secondary" href="<?= BASE_URL ?>/download.php?id=<?= (int)$id ?>">Unduh PDF dokumen</a></p>
    <?php else: ?>
        <p class="muted">Belum ada file PDF.</p>
    <?php endif; ?>
</section>

<?php if ($canManage && $d['status'] !== 'archived'): ?>
    <section class="card">
        <h2>Ajukan revisi</h2>
        <p class="muted">Versi publik lama tetap aktif sampai Admin Utama menyetujui revisi.</p>
        <?php if ($error): ?>
            <div class="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="submit_revision" value="1">
            <label>Judul</label>
            <input name="title" value="<?= e($d['title']) ?>" required>
            <div class="grid">
                <div>
                    <label>Jenis dokumen</label>
                    <select name="document_type">
                        <?php foreach (['MoU', 'MoA', 'IA', 'Lainnya'] as $t): ?>
                            <option <?= ($d['document_type'] === $t ? 'selected' : '') ?>><?= e($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>Nomor dokumen</label>
                    <input name="document_number" value="<?= e($d['document_number'] ?? '') ?>">
                </div>
            </div>
            <div class="grid">
                <div>
                    <label>Tanggal mulai</label>
                    <input type="date" name="start_date" value="<?= e($d['start_date'] ?? '') ?>">
                </div>
                <div>
                    <label>Tanggal berakhir</label>
                    <input type="date" name="end_date" value="<?= e($d['end_date'] ?? '') ?>">
                </div>
            </div>
            <label>File PDF pengganti (opsional, maksimal 10 MB)</label>
            <input type="file" name="document_file" accept="application/pdf,.pdf">
            <p class="muted">Kosongkan jika file lama masih berlaku.</p>
            <label>Alasan revisi</label>
            <textarea name="change_reason" rows="3" required></textarea>
            <div class="actions">
                <button class="btn">Ajukan Revisi</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="card">
    <h2>Riwayat revisi</h2>
    <?php
    $s = $p->prepare('SELECT revision_number, revision_status, change_reason, submitted_at, review_notes FROM document_revisions WHERE document_id=? ORDER BY revision_number DESC');
    $s->execute([$id]);
    $revs = $s->fetchAll();
    ?>
    <table>
        <tr>
            <th>Versi</th>
            <th>Status</th>
            <th>Alasan</th>
            <th>Catatan Admin</th>
        </tr>
        <?php foreach ($revs as $x): ?>
            <tr>
                <td><?= (int)$x['revision_number'] ?></td>
                <td><?= e($x['revision_status']) ?></td>
                <td><?= e($x['change_reason'] ?? '—') ?></td>
                <td><?= e($x['review_notes'] ?? '—') ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</section>
<?php page_footer(); ?>