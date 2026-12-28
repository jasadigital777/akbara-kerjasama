<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_login();
$p = db();
$u = current_user();
$error = '';
$partners = $p->query('SELECT id,name FROM partners ORDER BY name')->fetchAll();
$programs = $p->query('SELECT id,name FROM study_programs WHERE is_active=1 ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $partner = (int)($_POST['partner_id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $type = (string)($_POST['document_type'] ?? 'MoU');
    $number = trim((string)($_POST['document_number'] ?? ''));
    $start = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
    $end = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
    $responsible = $u['role'] === 'admin_kaprodi' ? (int)$u['prodi_id'] : (int)($_POST['responsible_prodi_id'] ?? 0);
    $selected = array_values(array_unique(array_map('intval', $_POST['prodi_ids'] ?? [])));
    
    if ($u['role'] === 'admin_kaprodi') {
        $selected[] = (int)$u['prodi_id'];
    }
    $selected = array_values(array_unique($selected));

    if (!$partner || $title === '' || !in_array($type, ['MoU', 'MoA', 'IA', 'Lainnya'], true) || !$responsible || !in_array($responsible, $selected, true)) {
        $error = 'Lengkapi data wajib dan pastikan prodi penanggung jawab dipilih.';
    } elseif ($u['role'] === 'admin_kaprodi' && !in_array((int)$u['prodi_id'], $selected, true)) {
        $error = 'Dokumen harus terkait dengan prodi akun.';
    } else {
        try {
            $newFile = null;
            $p->beginTransaction();
            
            $s = $p->prepare('SELECT id FROM partners WHERE id=?');
            $s->execute([$partner]);
            if (!$s->fetch()) {
                throw new RuntimeException();
            }

            $d = $p->prepare("INSERT INTO cooperation_documents(partner_id,status,created_by) VALUES(?,'draft',?)");
            $d->execute([$partner, $u['id']]);
            $doc = (int)$p->lastInsertId();

            // PERBAIKAN: Urutan kolom dan jumlah parameter (9 parameter ?) disesuaikan secara tepat
            $r = $p->prepare("INSERT INTO document_revisions(document_id,revision_number,partner_id,prodi_responsible_id,document_type,document_number,title,start_date,end_date,revision_status,submitted_by) VALUES(?,1,?,?,?,?,?,?,?,'draft',?)");
            $r->execute([$doc, $partner, $responsible, $type, $number ?: null, $title, $start, $end, $u['id']]);
            $rid = (int)$p->lastInsertId();

            $newFile = upload_document_file($_FILES['document_file'] ?? []);
            if ($newFile !== null) {
                $p->prepare('UPDATE document_revisions SET file_path=? WHERE id=?')->execute([$newFile, $rid]);
            }
            
            $p->prepare('UPDATE cooperation_documents SET current_revision_id=? WHERE id=?')->execute([$rid, $doc]);
            
            $a = $p->prepare('INSERT INTO document_programs(document_id,prodi_id,relationship_type,created_by) VALUES(?,?,?,?)');
            $b = $p->prepare('INSERT INTO document_revision_programs(revision_id,prodi_id,relationship_type) VALUES(?,?,?)');
            
            foreach ($selected as $pid) {
                $valid = $p->prepare('SELECT id FROM study_programs WHERE id=? AND is_active=1');
                $valid->execute([$pid]);
                if (!$valid->fetch()) {
                    throw new RuntimeException();
                }
                $rel = $pid === $responsible ? 'penanggung_jawab' : 'peserta';
                $a->execute([$doc, $pid, $rel, $u['id']]);
                $b->execute([$rid, $pid, $rel]);
            }

            log_activity($p, 'create_document', 'document', $doc, ['title' => $title]);
            $p->commit();
            redirect('/document_view.php?id=' . $doc);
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
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan. Pastikan mitra dan prodi valid.';
        }
    }
}

page_header('Dokumen Baru');
?>
<section class="card">
    <h1>Dokumen Kerja Sama Baru</h1>
    <p class="muted">Dokumen disimpan sebagai draft sampai diajukan dan disetujui Admin Utama.</p>
    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if (!$partners): ?>
        <div class="alert">Tambahkan data mitra terlebih dahulu di menu Kelola Mitra.</div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="grid">
            <div>
                <label>Mitra</label>
                <select name="partner_id" required>
                    <option value="">Pilih mitra</option>
                    <?php foreach ($partners as $x): ?>
                        <option value="<?= $x['id'] ?>"><?= e($x['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Jenis dokumen</label>
                <select name="document_type">
                    <?php foreach (['MoU', 'MoA', 'IA', 'Lainnya'] as $x): ?>
                        <option><?= e($x) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <label>Judul</label>
        <input name="title" required maxlength="255">
        <label>Nomor dokumen</label>
        <input name="document_number" maxlength="120">
        <div class="grid">
            <div>
                <label>Tanggal mulai</label>
                <input type="date" name="start_date">
            </div>
            <div>
                <label>Tanggal berakhir</label>
                <input type="date" name="end_date">
            </div>
        </div>
        <?php if ($u['role'] === 'admin_utama'): ?>
            <label>Prodi penanggung jawab</label>
            <select name="responsible_prodi_id" required>
                <option value="">Pilih prodi</option>
                <?php foreach ($programs as $x): ?>
                    <option value="<?= $x['id'] ?>"><?= e($x['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <p class="muted">Penanggung jawab: <?= e($u['prodi_name'] ?? 'Prodi akun') ?></p>
        <?php endif; ?>
        <label>Prodi terkait (pilih satu atau lebih)</label>
        <?php foreach ($programs as $x): ?>
            <label class="check">
                <input type="checkbox" name="prodi_ids[]" value="<?= $x['id'] ?>" <?= ($u['role'] === 'admin_kaprodi' && (int)$u['prodi_id'] === (int)$x['id']) ? 'checked disabled' : '' ?>>
                <?= e($x['name']) ?>
            </label>
        <?php endforeach; ?>
        <?php if ($u['role'] === 'admin_kaprodi'): ?>
            <input type="hidden" name="prodi_ids[]" value="<?= (int)$u['prodi_id'] ?>">
        <?php endif; ?>
        <label>File dokumen (PDF, maksimal 10 MB)</label>
        <input type="file" name="document_file" accept="application/pdf,.pdf">
        <p class="muted">File disimpan di folder privat aplikasi dan tidak dapat diakses langsung melalui URL.</p>
        <div class="actions">
            <button class="btn">Simpan Draft</button>
            <a class="btn secondary" href="<?= BASE_URL ?>/dashboard.php">Batal</a>
        </div>
    </form>
</section>
<?php page_footer(); ?>