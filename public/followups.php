<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/followup_helpers.php';
require_login();
$p = db();
$u = current_user();
$error = '';

$programs = $p->query('SELECT id,name FROM study_programs WHERE is_active=1 ORDER BY name')->fetchAll();
$selectedProdi = ($u['role'] === 'admin_utama')
    ? (int) ($_GET['prodi_id'] ?? $_POST['prodi_id'] ?? 0)
    : (int) $u['prodi_id'];

// Cari nama prodi yang sedang dipilih
$selectedProdiName = 'Belum dipilih';
foreach ($programs as $sp) {
    if ((int) $sp['id'] === $selectedProdi) {
        $selectedProdiName = $sp['name'];
        break;
    }
}

$agreements = [];
if ($selectedProdi > 0) {
    $s = $p->prepare("SELECT d.id,r.title,r.document_type,pa.name partner FROM cooperation_documents d JOIN document_revisions r ON r.id=d.current_revision_id JOIN partners pa ON pa.id=r.partner_id JOIN document_programs dp ON dp.document_id=d.id WHERE d.status='published' AND dp.prodi_id=? ORDER BY r.title");
    $s->execute([$selectedProdi]);
    $agreements = $s->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_activity'])) {
    verify_csrf();
    $doc = (int) ($_POST['document_id'] ?? 0);
    $name = trim((string) ($_POST['activity_name'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));
    $planned = $_POST['planned_date'] ?: null;

    if ($u['role'] === 'admin_utama' && !$selectedProdi) {
        $error = 'Pilih program studi.';
    } elseif ($name === '') {
        $error = 'Nama kegiatan wajib diisi.';
    } else {
        $s = $p->prepare("SELECT 1 FROM cooperation_documents d JOIN document_programs dp ON dp.document_id=d.id WHERE d.id=? AND d.status='published' AND dp.prodi_id=?");
        $s->execute([$doc, $selectedProdi]);
        if (!$s->fetchColumn()) {
            $error = 'Dokumen kerja sama tidak valid untuk prodi yang dipilih.';
        } else {
            $upload = null;
            try {
                $upload = followup_upload($_FILES['evidence'] ?? []);
                $p->beginTransaction();
                $s = $p->prepare('INSERT INTO follow_up_activities(document_id,prodi_id,created_by,activity_name,description,planned_date) VALUES(?,?,?,?,?,?)');
                $s->execute([$doc, $selectedProdi, $u['id'], $name, $desc ?: null, $planned]);
                $id = (int) $p->lastInsertId();
                if ($upload) {
                    followup_save_file($p, $id, $upload, $u['id'], (string) ($_FILES['evidence']['name'] ?? 'Bukti kegiatan'));
                }
                $p->commit();
                redirect('/followup_view.php?id=' . $id);
            } catch (Throwable $e) {
                if ($p->inTransaction()) {
                    $p->rollBack();
                }
                if ($upload) {
                    $f = dirname(__DIR__) . '/' . $upload['path'];
                    if (is_file($f)) {
                        @unlink($f);
                    }
                }
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'Kegiatan gagal disimpan.';
            }
        }
    }
}

if ($u['role'] === 'admin_utama') {
    $rows = $p->query("SELECT a.*,sp.name prodi_name,r.title agreement_title FROM follow_up_activities a JOIN study_programs sp ON sp.id=a.prodi_id JOIN document_revisions r ON r.id=(SELECT current_revision_id FROM cooperation_documents WHERE id=a.document_id) ORDER BY a.created_at DESC")->fetchAll();
} else {
    $s = $p->prepare("SELECT a.*,sp.name prodi_name,r.title agreement_title FROM follow_up_activities a JOIN study_programs sp ON sp.id=a.prodi_id JOIN document_revisions r ON r.id=(SELECT current_revision_id FROM cooperation_documents WHERE id=a.document_id) WHERE a.prodi_id=? ORDER BY a.created_at DESC");
    $s->execute([(int) $u['prodi_id']]);
    $rows = $s->fetchAll();
}

$totalRows = count($rows);
$perPage = 10;
$activitiesPage = max(1, (int) ($_GET['activities_page'] ?? 1));
$totalActivityPages = max(1, (int) ceil($totalRows / $perPage));
$activitiesPage = min($activitiesPage, $totalActivityPages);
$rows = array_slice($rows, ($activitiesPage - 1) * $perPage, $perPage);

function followups_pagination_url(int $page): string {
    $params = $_GET;
    $params['activities_page'] = $page;
    return BASE_URL . '/followups.php?' . http_build_query($params);
}

page_header('Monitoring Tindak Lanjut');
?>
<section class="card">
    <h1>Monitoring Tindak Lanjut Kerja Sama</h1>
    <p class="muted">Catat kegiatan pelaksanaan kerja sama berdasarkan dokumen yang telah dipublikasikan.</p>
    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($u['role'] === 'admin_utama'): ?>
        <form method="get" class="grid">
            <div>
                <label>Pilih prodi untuk membuat kegiatan</label>
                <select name="prodi_id" required>
                    <option value="">Pilih prodi</option>
                    <?php foreach ($programs as $sp): ?>
                        <option value="<?= (int) $sp['id'] ?>" <?= ($selectedProdi === (int) $sp['id'] ? 'selected' : '') ?>>
                            <?= e($sp['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="align-self:end">
                <button class="btn" type="submit">Tampilkan dokumen prodi</button>
            </div>
        </form>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="create_activity" value="1">
        <?php if ($u['role'] === 'admin_utama'): ?>
            <input type="hidden" name="prodi_id" value="<?= $selectedProdi ?>">
            <p><strong>Program studi:</strong> <?= e($selectedProdiName) ?></p>
        <?php else: ?>
            <p><strong>Prodi:</strong> <?= e($u['prodi_name'] ?? 'Program studi') ?></p>
        <?php endif; ?>

        <label for="agreement_search">Cari dokumen kerja sama</label>
        <input type="search" id="agreement_search" placeholder="Ketik jenis dokumen, judul, atau nama mitra..." autocomplete="off" oninput="filterAgreementOptions()">

        <label for="agreement_select">Pilih dokumen kerja sama</label>
        <select name="document_id" id="agreement_select" required>
            <option value="">Pilih dokumen</option>
            <?php foreach ($agreements as $a): ?>
                <option value="<?= (int) $a['id'] ?>"><?= e('[' . $a['document_type'] . '] ' . $a['title'] . ' — ' . $a['partner']) ?></option>
            <?php endforeach; ?>
        </select>
        <small class="muted">Ketik kata kunci untuk menyaring daftar dokumen. Contoh: MoU, MoA, IA, judul, atau nama mitra.</small>
        <script>
            function filterAgreementOptions() {
                const q = document.getElementById('agreement_search').value.toLocaleLowerCase('id-ID').trim();
                const select = document.getElementById('agreement_select');
                for (let i = 1; i < select.options.length; i++) {
                    const opt = select.options[i];
                    opt.hidden = !opt.text.toLocaleLowerCase('id-ID').includes(q);
                }
            }
        </script>

        <label>Nama kegiatan</label>
        <input name="activity_name" maxlength="255" required placeholder="Contoh: Pelaksanaan kuliah praktisi">

        <label>Deskripsi kegiatan</label>
        <textarea name="description" rows="3"></textarea>

        <label>Rencana tanggal</label>
        <input type="date" name="planned_date">

        <label>Bukti kegiatan (opsional, PDF/JPG/PNG, maks. 10 MB)</label>
        <input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">

        <div class="actions">
            <button class="btn" type="submit">Simpan kegiatan</button>
            <a href="<?= BASE_URL ?>/template_download.php?type=monitoring" class="btn secondary">Unduh Template Laporan Monitoring</a>
        </div>
    </form>

    <?php if (!$agreements): ?>
        <p class="muted">Belum ada dokumen kerja sama terpublikasi yang terhubung dengan prodi ini.</p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Daftar kegiatan</h2>
    <?php if (!$rows): ?>
        <p class="muted">Belum ada kegiatan tindak lanjut.</p>
    <?php else: ?>
        <table>
            <tr>
                <th>Kegiatan</th>
                <th>Perjanjian</th>
                <th>Prodi</th>
                <th>Pelaksanaan</th>
                <th>Publikasi</th>
                <th></th>
            </tr>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['activity_name']) ?></td>
                    <td><?= e($r['agreement_title']) ?></td>
                    <td><?= e($r['prodi_name']) ?></td>
                    <td><?= e(followup_status_label($r['implementation_status'])) ?></td>
                    <td><?= e(followup_publication_label($r['publication_status'])) ?></td>
                    <td><a href="<?= BASE_URL ?>/followup_view.php?id=<?= (int) $r['id'] ?>">Detail</a></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <?php if ($totalActivityPages > 1): ?>
            <nav class="actions" aria-label="Navigasi halaman kegiatan" style="justify-content:center;align-items:center;margin-top:16px;flex-wrap:wrap">
                <?php if ($activitiesPage > 1): ?>
                    <a class="btn secondary" href="<?= e(followups_pagination_url($activitiesPage - 1)) ?>">Sebelumnya</a>
                <?php endif; ?>
                <?php for ($pg = max(1, $activitiesPage - 2); $pg <= min($totalActivityPages, $activitiesPage + 2); $pg++): ?>
                    <a class="btn <?= $pg === $activitiesPage ? '' : 'secondary' ?>" href="<?= e(followups_pagination_url($pg)) ?>"><?= $pg ?></a>
                <?php endfor; ?>
                <?php if ($activitiesPage < $totalActivityPages): ?>
                    <a class="btn secondary" href="<?= e(followups_pagination_url($activitiesPage + 1)) ?>">Selanjutnya</a>
                <?php endif; ?>
                <span class="muted" style="align-self:center">Halaman <?= $activitiesPage ?> dari <?= $totalActivityPages ?> · <?= $totalRows ?> kegiatan</span>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php page_footer(); ?>