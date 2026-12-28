<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_login();
$p = db();
$u = current_user();
$isAdminUtama = (($u['role'] ?? '') === 'admin_utama');
$errorMsg = '';

// --- PROSES HAPUS DOKUMEN (KHUSUS ADMIN UTAMA) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_document') {
    verify_csrf();
    if (!$isAdminUtama) {
        http_response_code(403);
        exit('Hanya Admin Utama yang dapat menghapus dokumen.');
    }

    $docId = filter_input(INPUT_POST, 'document_id', FILTER_VALIDATE_INT);
    if ($docId && $docId > 0) {
        try {
            $p->beginTransaction();

            $fileStmt = $p->prepare("SELECT file_path FROM document_revisions WHERE document_id = ? AND file_path IS NOT NULL AND file_path != ''");
            $fileStmt->execute([$docId]);
            $docFiles = $fileStmt->fetchAll(PDO::FETCH_COLUMN);

            $fuFileStmt = $p->prepare("
                SELECT f.stored_path 
                FROM follow_up_documents f 
                JOIN follow_up_activities a ON a.id = f.activity_id 
                WHERE a.document_id = ?
            ");
            $fuFileStmt->execute([$docId]);
            $fuFiles = $fuFileStmt->fetchAll(PDO::FETCH_COLUMN);

            $p->prepare("DELETE FROM follow_up_histories WHERE activity_id IN (SELECT id FROM follow_up_activities WHERE document_id = ?)")->execute([$docId]);
            $p->prepare("DELETE FROM follow_up_documents WHERE activity_id IN (SELECT id FROM follow_up_activities WHERE document_id = ?)")->execute([$docId]);
            $p->prepare("DELETE FROM follow_up_activities WHERE document_id = ?")->execute([$docId]);

            $p->prepare("UPDATE cooperation_documents SET current_revision_id = NULL WHERE id = ?")->execute([$docId]);

            $p->prepare("DELETE FROM document_approvals WHERE revision_id IN (SELECT id FROM document_revisions WHERE document_id = ?)")->execute([$docId]);
            $p->prepare("DELETE FROM document_revision_programs WHERE revision_id IN (SELECT id FROM document_revisions WHERE document_id = ?)")->execute([$docId]);

            $p->prepare("DELETE FROM document_programs WHERE document_id = ?")->execute([$docId]);
            $p->prepare("DELETE FROM document_revisions WHERE document_id = ?")->execute([$docId]);

            $p->prepare("DELETE FROM cooperation_documents WHERE id = ?")->execute([$docId]);

            $p->commit();

            $baseDir = dirname(__DIR__);
            foreach (array_merge($docFiles, $fuFiles) as $relPath) {
                $fullPath = $baseDir . '/' . ltrim((string)$relPath, '/');
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }

            if (function_exists('log_activity')) {
                log_activity($p, 'delete_document', 'cooperation_document', $docId);
            }

            redirect('/dashboard.php?msg=deleted');
        } catch (Throwable $e) {
            if ($p->inTransaction()) {
                $p->rollBack();
            }
            $errorMsg = 'Gagal menghapus dokumen: ' . $e->getMessage();
        }
    }
}

if ($isAdminUtama) {
    $docs = $p->query("SELECT d.id,d.status,r.title,r.document_type,r.end_date,pa.name partner,sp.name responsible FROM cooperation_documents d JOIN partners pa ON pa.id=d.partner_id LEFT JOIN document_revisions r ON r.id=d.current_revision_id LEFT JOIN study_programs sp ON sp.id=r.prodi_responsible_id ORDER BY d.id DESC")->fetchAll();
} else {
    $s = $p->prepare("SELECT DISTINCT d.id,d.status,r.title,r.document_type,r.end_date,pa.name partner,sp.name responsible FROM cooperation_documents d JOIN partners pa ON pa.id=d.partner_id JOIN document_programs dp ON dp.document_id=d.id AND dp.prodi_id=? LEFT JOIN document_revisions r ON r.id=d.current_revision_id LEFT JOIN study_programs sp ON sp.id=r.prodi_responsible_id ORDER BY d.id DESC");
    $s->execute([$u['prodi_id']]);
    $docs = $s->fetchAll();
}

// --- HITUNG RINGKASAN MASA BERLAKU (KHUSUS ADMIN UTAMA) ---
$expiryCounts = [
    'active'  => 0,
    'warning' => 0,
    'expired' => 0,
    'unknown' => 0,
];
$expiryFilter = '';
if ($isAdminUtama) {
    $rawFilter = (string)($_GET['expiry'] ?? '');
    if (in_array($rawFilter, ['active', 'warning', 'expired', 'unknown'], true)) {
        $expiryFilter = $rawFilter;
    }

    foreach ($docs as $d) {
        $info = expiry_info($d['end_date'] ?? null);
        $key = match ($info['class'] ?? '') {
            'expiry-active'  => 'active',
            'expiry-warning' => 'warning',
            'expiry-expired' => 'expired',
            default          => 'unknown',
        };
        $expiryCounts[$key]++;
    }
}

$allDocsCount = count($docs);
$search = trim((string)($_GET['q'] ?? ''));

// Filter berdasarkan kartu warna masa berlaku (Admin Utama)
if ($isAdminUtama && $expiryFilter !== '') {
    $docs = array_values(array_filter($docs, function ($d) use ($expiryFilter) {
        $info = expiry_info($d['end_date'] ?? null);
        $expectedClass = 'expiry-' . $expiryFilter;
        return ($info['class'] ?? '') === $expectedClass;
    }));
}

// Filter berdasarkan pencarian teks
if ($search !== '') {
    $needle = function_exists('mb_strtolower') ? mb_strtolower($search, 'UTF-8') : strtolower($search);
    $docs = array_values(array_filter($docs, function ($d) use ($needle) {
        $fields = [
            $d['title'] ?? '',
            $d['partner'] ?? '',
            $d['document_type'] ?? '',
            $d['responsible'] ?? '',
            $d['status'] ?? '',
        ];
        foreach ($fields as $field) {
            $value = function_exists('mb_strtolower') ? mb_strtolower((string)$field, 'UTF-8') : strtolower((string)$field);
            if (function_exists('mb_strpos') ? mb_strpos($value, $needle) !== false : strpos($value, $needle) !== false) {
                return true;
            }
        }
        return false;
    }));
}

$totalDocs = count($docs);
$perPage = 10;
$docsPage = max(1, (int)($_GET['docs_page'] ?? 1));
$totalPages = max(1, (int)ceil($totalDocs / $perPage));
$docsPage = min($docsPage, $totalPages);
$docs = array_slice($docs, ($docsPage - 1) * $perPage, $perPage);

function dashboard_pagination_url(int $page): string {
    $params = $_GET;
    $params['docs_page'] = $page;
    return BASE_URL.'/dashboard.php?'.http_build_query($params);
}

function dashboard_expiry_url(string $filter): string {
    $params = $_GET;
    unset($params['docs_page']);
    if ($filter === '') {
        unset($params['expiry']);
    } else {
        $params['expiry'] = $filter;
    }
    $query = http_build_query($params);
    return BASE_URL.'/dashboard.php'.($query !== '' ? '?'.$query : '');
}

$expiryFilterLabels = [
    'active'  => 'Masih Aktif (> 90 hari)',
    'warning' => 'Akan Habis (≤ 90 hari)',
    'expired' => 'Sudah Habis',
    'unknown' => 'Tanpa Tanggal Akhir',
];

page_header('Dashboard');
?>
<section class="card">
    <h1>Dashboard</h1>
    <p class="muted">Halo, <?=e($u['name'])?> · <?=e($isAdminUtama?'Admin Utama':'Admin Kaprodi')?> · <?=e($u['prodi_name']??'Seluruh prodi')?></p>
    <div class="grid">
        <div class="card">
            <span class="muted">Dokumen dalam cakupan</span>
            <h2><?=$allDocsCount?></h2>
        </div>
        <div class="card">
            <span class="muted">Program studi</span>
            <h2>3</h2>
            <small>D3 TBD · D4 MPB · D4 BD</small>
        </div>
    </div>
    <div class="actions">
        <a class="btn" href="<?=BASE_URL?>/document_create.php">+ Dokumen baru</a>
        <a class="btn secondary" href="<?=BASE_URL?>/followups.php">Monitoring Tindak Lanjut</a>
        <?php if($isAdminUtama):?>
            <a class="btn secondary" href="<?=BASE_URL?>/partners.php">Kelola mitra</a>
            <a class="btn secondary" href="<?=BASE_URL?>/users.php">Kelola pengguna</a>
            <a class="btn secondary" href="<?=BASE_URL?>/approvals.php">Persetujuan</a>
            <a class="btn secondary" href="<?=BASE_URL?>/followup_approvals.php">Verifikasi Kegiatan</a>
            <a class="btn secondary" href="<?=BASE_URL?>/backups.php">Backup Database</a>
        <?php endif;?>
    </div>
</section>

<style>
    .expiry-kpi-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:12px; margin:14px 0 16px; }
    .expiry-kpi-card { display:block; padding:14px 16px; border-radius:14px; text-decoration:none; border:2px solid transparent; transition:transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
    .expiry-kpi-card:hover { transform:translateY(-2px); box-shadow:0 8px 18px rgba(15,42,74,.10); }
    .expiry-kpi-card.is-selected { border-color:currentColor; box-shadow:0 8px 18px rgba(15,42,74,.14); }
    .expiry-kpi-active { background:#dcfce7; color:#166534; }
    .expiry-kpi-warning { background:#fef3c7; color:#854d0e; }
    .expiry-kpi-expired { background:#fee2e2; color:#991b1b; }
    .expiry-kpi-unknown { background:#e2e8f0; color:#475569; }
    .expiry-kpi-label { display:block; font-size:13px; font-weight:700; }
    .expiry-kpi-count { display:block; font-size:28px; font-weight:800; line-height:1.2; margin:4px 0; }
    .expiry-kpi-sub { display:block; font-size:12px; opacity:.85; }
    .expiry-alert-banner { padding:12px 16px; border-radius:12px; margin:0 0 16px; background:#fffbeb; border:1px solid #fcd34d; color:#78350f; font-size:14px; line-height:1.5; }
    .dashboard-search { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin:14px 0 18px; }
    .dashboard-search input { flex:1 1 260px; min-width:180px; padding:11px 13px; border:1px solid #d7deea; border-radius:8px; font:inherit; }
    .dashboard-search button, .dashboard-search a { padding:10px 15px; border:0; border-radius:8px; text-decoration:none; cursor:pointer; font:inherit; }
    .dashboard-search button { background:#174a8b; color:#fff; }
    .dashboard-search a { background:#edf1f6; color:#243247; }
    .dashboard-pagination { display:flex; gap:8px; align-items:center; justify-content:flex-end; flex-wrap:wrap; margin-top:18px; }
    .dashboard-pagination a, .dashboard-pagination span { padding:8px 12px; border:1px solid #d7deea; border-radius:7px; text-decoration:none; }
    .dashboard-pagination .current { background:#174a8b; border-color:#174a8b; color:#fff; }
    .dashboard-pagination .disabled { opacity:.45; }
    .dashboard-table-wrap { overflow-x:auto; }
    .btn-delete-doc { background:#dc2626; color:#fff; border:none; border-radius:6px; padding:5px 10px; font-size:12px; cursor:pointer; }
    .btn-delete-doc:hover { background:#b91c1c; }
    .alert-success-doc { background:#ecfdf3; border:1px solid #abefc6; color:#067647; padding:12px 15px; border-radius:8px; margin-bottom:14px; font-size:14px; }
</style>

<?php if ($isAdminUtama): ?>
<section class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
        <h2 style="margin:0;">Ringkasan Masa Berlaku Dokumen</h2>
        <?php if ($expiryFilter !== ''): ?>
            <a class="btn secondary" style="padding:7px 14px; font-size:13px;" href="<?=e(dashboard_expiry_url(''))?>">Tampilkan Semua</a>
        <?php endif; ?>
    </div>
    <p class="muted" style="margin:6px 0 0; font-size:13px;">Klik salah satu kartu warna untuk menyaring daftar dokumen di bawah.</p>

    <div class="expiry-kpi-grid">
        <a class="expiry-kpi-card expiry-kpi-active <?=$expiryFilter==='active'?'is-selected':''?>" href="<?=e(dashboard_expiry_url($expiryFilter==='active'?'':'active'))?>">
            <span class="expiry-kpi-label">Masih Aktif</span>
            <span class="expiry-kpi-count"><?=$expiryCounts['active']?></span>
            <span class="expiry-kpi-sub">&gt; 90 hari tersisa</span>
        </a>
        <a class="expiry-kpi-card expiry-kpi-warning <?=$expiryFilter==='warning'?'is-selected':''?>" href="<?=e(dashboard_expiry_url($expiryFilter==='warning'?'':'warning'))?>">
            <span class="expiry-kpi-label">Akan Habis</span>
            <span class="expiry-kpi-count"><?=$expiryCounts['warning']?></span>
            <span class="expiry-kpi-sub">&le; 90 hari lagi</span>
        </a>
        <a class="expiry-kpi-card expiry-kpi-expired <?=$expiryFilter==='expired'?'is-selected':''?>" href="<?=e(dashboard_expiry_url($expiryFilter==='expired'?'':'expired'))?>">
            <span class="expiry-kpi-label">Sudah Habis</span>
            <span class="expiry-kpi-count"><?=$expiryCounts['expired']?></span>
            <span class="expiry-kpi-sub">Perlu perpanjangan</span>
        </a>
        <a class="expiry-kpi-card expiry-kpi-unknown <?=$expiryFilter==='unknown'?'is-selected':''?>" href="<?=e(dashboard_expiry_url($expiryFilter==='unknown'?'':'unknown'))?>">
            <span class="expiry-kpi-label">Tanpa Tanggal</span>
            <span class="expiry-kpi-count"><?=$expiryCounts['unknown']?></span>
            <span class="expiry-kpi-sub">Belum diisi / invalid</span>
        </a>
    </div>

    <?php if ($expiryCounts['warning'] > 0 || $expiryCounts['expired'] > 0): ?>
        <div class="expiry-alert-banner" style="margin-bottom:0;">
            <strong>Perhatian:</strong>
            Terdapat <strong><?=$expiryCounts['warning']?> dokumen</strong> yang akan berakhir dalam &le; 90 hari
            dan <strong><?=$expiryCounts['expired']?> dokumen</strong> yang sudah habis masa berlakunya.
            Silakan klik kartu warna di atas untuk meninjau daftarnya.
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
    <h2>Daftar dokumen</h2>

    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
        <div class="alert-success-doc">Dokumen kerja sama dan file terkait berhasil dihapus secara permanen.</div>
    <?php endif; ?>

    <?php if ($errorMsg !== ''): ?>
        <div class="alert"><?=e($errorMsg)?></div>
    <?php endif; ?>

    <form class="dashboard-search" method="get" action="<?=BASE_URL?>/dashboard.php">
        <?php if ($isAdminUtama && $expiryFilter !== ''): ?>
            <input type="hidden" name="expiry" value="<?=e($expiryFilter)?>">
        <?php endif; ?>
        <input type="search" name="q" value="<?=e($search)?>" placeholder="Cari judul, mitra, jenis, penanggung jawab, atau status..." aria-label="Cari dokumen">
        <button type="submit">Cari</button>
        <?php if($search !== '' || ($isAdminUtama && $expiryFilter !== '')): ?>
            <a href="<?=BASE_URL?>/dashboard.php">Reset</a>
        <?php endif; ?>
    </form>
    <p class="muted">
        <?php if ($isAdminUtama && $expiryFilter !== ''): ?>
            Filter aktif: <strong><?=e($expiryFilterLabels[$expiryFilter] ?? $expiryFilter)?></strong> ·
        <?php endif; ?>
        <?php if($search !== ''): ?>
            Menampilkan <?=count($docs)?> dari <?=$totalDocs?> hasil untuk pencarian “<?=e($search)?>”.
        <?php else: ?>
            Total <?=$totalDocs?> dokumen<?=($isAdminUtama && $expiryFilter !== '')?' sesuai filter':''?> dalam cakupan akun ini.
        <?php endif; ?>
    </p>

    <?php if(!$docs): ?>
        <p class="muted">Tidak ada dokumen yang cocok dengan filter atau pencarian.</p>
    <?php else: ?>
        <div class="dashboard-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Judul</th>
                        <th>Mitra</th>
                        <th>Jenis</th>
                        <th>Penanggung jawab</th>
                        <th>Status</th>
                        <th>Masa berlaku</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($docs as $d): ?>
                        <?php $expiryInfo = expiry_info($d['end_date'] ?? null); ?>
                        <tr>
                            <td><?=e($d['title'] ?? '(Belum ada versi)')?></td>
                            <td><?=e($d['partner'] ?? '—')?></td>
                            <td><?=e($d['document_type'] ?? '—')?></td>
                            <td><?=e($d['responsible'] ?? '—')?></td>
                            <td><span class="badge"><?=e($d['status'] ?? '—')?></span></td>
                            <td>
                                <span class="expiry-badge <?=e($expiryInfo['class'])?>"><?=e($expiryInfo['label'])?></span>
                                <span class="expiry-date"><?=e($expiryInfo['date'])?></span>
                            </td>
                            <td>
                                <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                                    <a href="<?=BASE_URL?>/document_view.php?id=<?=(int)$d['id']?>">Detail</a>
                                    <?php if($isAdminUtama): ?>
                                        <form method="post" action="<?=BASE_URL?>/dashboard.php" style="margin:0;" 
                                              onsubmit="return confirm('Yakin ingin menghapus permanen dokumen &quot;<?=e($d['title'] ?? 'ini')?>&quot;? Semua versi dan file PDF terkait akan ikut terhapus.');">
                                            <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                                            <input type="hidden" name="action" value="delete_document">
                                            <input type="hidden" name="document_id" value="<?=(int)$d['id']?>">
                                            <button type="submit" class="btn-delete-doc">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if($totalPages > 1): ?>
            <nav class="dashboard-pagination" aria-label="Navigasi halaman dokumen">
                <?php if($docsPage > 1): ?>
                    <a href="<?=e(dashboard_pagination_url($docsPage - 1))?>">&laquo; Sebelumnya</a>
                <?php else: ?>
                    <span class="disabled">&laquo; Sebelumnya</span>
                <?php endif; ?>
                <span class="current">Halaman <?=$docsPage?> dari <?=$totalPages?></span>
                <?php if($docsPage < $totalPages): ?>
                    <a href="<?=e(dashboard_pagination_url($docsPage + 1))?>">Selanjutnya &raquo;</a>
                <?php else: ?>
                    <span class="disabled">Selanjutnya &raquo;</span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php page_footer(); ?>