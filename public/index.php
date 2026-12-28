<?php
require_once __DIR__.'/../includes/bootstrap.php';
$p = db();

$q = trim((string)($_GET['q'] ?? ''));
$prodiId = filter_input(INPUT_GET, 'prodi', FILTER_VALIDATE_INT);
$type = trim((string)($_GET['jenis'] ?? ''));

$programs = $p->query('SELECT id, name FROM study_programs ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

// Daftar jenis dokumen tetap agar pilihan tidak hanya mengikuti kategori yang sudah ada di database.
$types = ['MoU', 'MoA', 'PKS', 'IA', 'Adendum', 'LoI', 'LoA', 'Lainnya'];

$where = ["d.status='published'"];
$params = [];

if ($q !== '') {
    $where[] = "(r.title LIKE ? OR r.document_number LIKE ? OR pa.name LIKE ?)";
    $term = '%'.$q.'%';
    array_push($params, $term, $term, $term);
}
if ($prodiId && $prodiId > 0) {
    $where[] = "EXISTS (
        SELECT 1 FROM document_programs dp_filter
        WHERE dp_filter.document_id=d.id AND dp_filter.prodi_id=?
    )";
    $params[] = $prodiId;
}
if ($type !== '') {
    $where[] = 'r.document_type=?';
    $params[] = $type;
}

// Pagination: tampilkan 10 dokumen per halaman.
$perPage = 10;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$whereSql = implode(' AND ', $where);

$countSql = "SELECT COUNT(*) FROM cooperation_documents d
             JOIN document_revisions r ON r.id=d.current_revision_id
             JOIN partners pa ON pa.id=r.partner_id
             WHERE ".$whereSql;
$countStmt = $p->prepare($countSql);
$countStmt->execute($params);
$totalDocs = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalDocs / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

$sql = "SELECT d.id,d.status,r.title,r.document_type,r.document_number,r.start_date,r.end_date,r.file_path,pa.name partner
        FROM cooperation_documents d
        JOIN document_revisions r ON r.id=d.current_revision_id
        JOIN partners pa ON pa.id=r.partner_id
        WHERE ".$whereSql."
        ORDER BY r.start_date DESC,d.id DESC
        LIMIT ".$perPage." OFFSET ".$offset;
$stmt = $p->prepare($sql);
$stmt->execute($params);
$docs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pertahankan kata kunci dan filter ketika berpindah halaman.
$paginationParams = $_GET;
unset($paginationParams['page']);
$paginationUrl = BASE_URL.'/index.php';
page_header('Kerja Sama dan MoU');
?>
<section class="card akbara-brand-banner">
 <div class="akbara-brand-logo"><img src="<?= BASE_URL ?>/assets/logo-akbara.png" alt="Logo Politeknik Akbara" class="akbara-logo-image"></div>
 <div class="akbara-brand-copy"><h1>Kerja Sama dan MoU</h1><p>Portal informasi dokumen kerja sama Politeknik Akbara yang telah disetujui untuk dipublikasikan.</p></div>
</section>
<style>
/* ====== STYLE ASLI (tidak diubah) ====== */
.akbara-brand-banner{display:flex;align-items:center;gap:28px;padding:28px;margin-bottom:18px;color:#fff;background:#173f73;border-radius:14px;overflow:hidden}
.akbara-brand-logo{flex:0 1 48%;min-width:0}.akbara-logo-image{display:block;width:100%;max-width:490px;height:auto;object-fit:contain}
.akbara-brand-copy{flex:1 1 52%}.akbara-brand-copy h1{margin:0 0 10px;color:#fff;line-height:1.2}.akbara-brand-copy p{margin:0;color:#e8eef7;line-height:1.6}
.search-grid{display:grid;grid-template-columns:minmax(220px,2fr) minmax(200px,1fr) minmax(200px,1fr) auto;gap:12px;align-items:end}
.search-grid label{margin-top:0}.search-actions{display:flex;gap:8px;flex-wrap:wrap}.result-count{margin:14px 0;color:#667085;font-size:14px}
.pagination{display:flex;justify-content:center;align-items:center;gap:7px;flex-wrap:wrap;margin-top:20px}.pagination a,.pagination span{display:inline-flex;align-items:center;justify-content:center;min-width:36px;padding:8px 11px;border:1px solid #d0d5dd;border-radius:8px;text-decoration:none;color:#173f73;background:#fff;font-size:14px}.pagination .active{background:#173f73;color:#fff;border-color:#173f73}.pagination .disabled{color:#98a2b3;background:#f2f4f7;border-color:#e4e7ec}
@media(max-width:850px){.search-grid{grid-template-columns:1fr 1fr}}
@media(max-width:680px){.akbara-brand-banner{flex-direction:column;align-items:flex-start;gap:18px;padding:20px}.akbara-brand-logo{flex-basis:auto;width:100%}.akbara-logo-image{max-width:420px}.search-grid{grid-template-columns:1fr}}

/* ====== TEMA BIRU ORGANIK ====== */
:root{
  --blue-900:#0b3d75;
  --blue-700:#1a6fc4;
  --blue-500:#2e9be6;
  --blue-300:#7cc6f2;
  --blue-100:#e6f4fd;
  --ink:#0f2a4a;
}

body{
  font-family:'Segoe UI', 'Poppins', system-ui, sans-serif;
  color:var(--ink);
  background:
    radial-gradient(1200px 600px at 110% -10%, rgba(46,155,230,.25), transparent 60%),
    radial-gradient(900px 500px at -10% 110%, rgba(124,198,242,.35), transparent 60%),
    linear-gradient(180deg,#ffffff 0%, #f3f9ff 100%);
  min-height:100vh;
  position:relative;
  overflow-x:hidden;
}

body::before,
body::after{
  content:"";
  position:fixed;
  z-index:-1;
  border-radius:50%;
  filter:blur(2px);
  pointer-events:none;
}
body::before{
  width:520px;height:520px;
  right:-160px;top:-160px;
  background:radial-gradient(circle at 30% 30%, #2e9be6, #1a6fc4 60%, transparent 70%);
  opacity:.25;
}
body::after{
  width:640px;height:640px;
  left:-220px;bottom:-220px;
  background:radial-gradient(circle at 60% 40%, #7cc6f2, #2e9be6 60%, transparent 70%);
  opacity:.22;
}

.card{
  background:rgba(255,255,255,.85);
  backdrop-filter:blur(10px);
  border:1px solid rgba(46,155,230,.15);
  border-radius:20px !important;
  box-shadow:0 10px 30px rgba(26,111,196,.08);
  padding:26px !important;
}

.akbara-brand-banner{
  position:relative;
  background:linear-gradient(135deg, #0b3d75 0%, #1a6fc4 55%, #2e9be6 100%) !important;
  border-radius:24px !important;
  overflow:hidden;
  box-shadow:0 18px 40px rgba(11,61,117,.25);
}
.akbara-brand-banner::after{
  content:"";
  position:absolute;
  width:420px;height:420px;
  right:-120px;bottom:-160px;
  background:radial-gradient(circle at 30% 30%, rgba(255,255,255,.35), transparent 65%);
  border-radius:50%;
  pointer-events:none;
}

h1,h2{letter-spacing:-.3px}
.akbara-brand-copy h1{font-size:clamp(1.6rem,2.6vw,2.4rem)}
.card h2{
  color:var(--blue-900);
  font-weight:700;
  margin-bottom:14px;
  position:relative;
  padding-left:14px;
}
.card h2::before{
  content:"";
  position:absolute;left:0;top:6px;bottom:6px;width:5px;border-radius:6px;
  background:linear-gradient(180deg,#2e9be6,#0b3d75);
}

input[type="search"], select, input[type="text"]{
  width:100%;
  padding:12px 14px;
  border:1px solid #cfe3f6;
  border-radius:12px;
  background:#f7fbff;
  color:var(--ink);
  outline:none;
  transition:all .2s ease;
  box-sizing:border-box;
}
input[type="search"]:focus, select:focus, input[type="text"]:focus{
  border-color:#2e9be6;
  background:#fff;
  box-shadow:0 0 0 4px rgba(46,155,230,.15);
}
label{
  display:block;
  font-size:13px;
  font-weight:600;
  color:#3a5a7a;
  margin-bottom:6px;
}

.btn{
  display:inline-flex;align-items:center;justify-content:center;
  padding:11px 22px;
  border-radius:999px;
  border:none;
  cursor:pointer;
  font-weight:600;
  font-size:14px;
  text-decoration:none;
  transition:transform .15s ease, box-shadow .2s ease, background .2s ease;
  background:linear-gradient(135deg,#2e9be6,#1a6fc4);
  color:#fff;
  box-shadow:0 8px 18px rgba(46,155,230,.35);
}
.btn:hover{transform:translateY(-1px);box-shadow:0 12px 22px rgba(46,155,230,.45)}
.btn.secondary{
  background:#e6f4fd;
  color:var(--blue-900);
  box-shadow:inset 0 0 0 1px rgba(46,155,230,.25);
}
.btn.secondary:hover{background:#d5ebfb}

table{
  width:100%;
  border-collapse:separate;
  border-spacing:0;
  margin-top:10px;
  font-size:14px;
}
table th{
  text-align:left;
  padding:12px 14px;
  background:linear-gradient(135deg,#eaf5fe,#d7ecfb);
  color:var(--blue-900);
  font-weight:700;
  font-size:13px;
  text-transform:uppercase;
  letter-spacing:.4px;
}
table th:first-child{border-top-left-radius:14px}
table th:last-child{border-top-right-radius:14px}
table td{
  padding:14px;
  border-bottom:1px solid #e7f1fb;
  vertical-align:top;
  background:rgba(255,255,255,.6);
}
table tr:hover td{background:#f2f9ff}
table strong{color:var(--blue-900)}

.pagination a, .pagination span{
  border-radius:12px !important;
  transition:all .18s ease;
}
.pagination a:hover{
  background:#e6f4fd;
  border-color:#2e9be6;
  transform:translateY(-1px);
}
.pagination .active{
  background:linear-gradient(135deg,#2e9be6,#1a6fc4) !important;
  border-color:transparent !important;
  box-shadow:0 8px 18px rgba(46,155,230,.35);
}

/* Modal preview & Canvas Container */
#pdfPreviewModal > div{
  border-radius:18px !important;
  box-shadow:0 24px 60px rgba(11,61,117,.4) !important;
}
#pdfPreviewModal > div > div:first-child{
  background:linear-gradient(135deg,#0b3d75,#1a6fc4) !important;
}
#pdfCanvasContainer{
  flex:1;
  background:#525659;
  overflow-y:auto;
  padding:20px;
  display:flex;
  flex-direction:column;
  align-items:center;
  gap:16px;
  user-select:none;
  -webkit-user-select:none;
}
#pdfCanvasContainer canvas{
  max-width:100%;
  height:auto !important;
  box-shadow:0 4px 16px rgba(0,0,0,0.35);
  background:#fff;
}

.result-count{color:#4b6b8a !important}

@media (max-width:680px){
  .card{padding:18px !important}
  .akbara-brand-banner{border-radius:18px !important}
}
</style>
<section class="card">
<h2>Cari Dokumen Kerja Sama</h2>
<form method="get" action="<?= BASE_URL ?>/index.php">
 <div class="search-grid">
  <div><label for="q">Kata kunci</label><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Judul, nomor dokumen, atau nama mitra"></div>
  <div><label for="prodi">Program studi</label><select id="prodi" name="prodi"><option value="">Semua program studi</option>
   <?php foreach($programs as $program): ?><option value="<?= (int)$program['id'] ?>" <?= ($prodiId && (int)$prodiId===(int)$program['id'])?'selected':'' ?>><?= e($program['name']) ?></option><?php endforeach; ?>
  </select></div>
  <div><label for="jenis">Jenis dokumen</label><select id="jenis" name="jenis"><option value="">Semua jenis dokumen</option>
   <?php foreach($types as $docType): ?><option value="<?= e((string)$docType) ?>" <?= $type===(string)$docType?'selected':'' ?>><?= e((string)$docType) ?></option><?php endforeach; ?>
  </select></div>
  <div class="search-actions"><button class="btn" type="submit">Cari</button><a class="btn secondary" href="<?= BASE_URL ?>/index.php">Reset</a></div>
 </div>
</form>
<p class="muted" style="margin-bottom:0;font-size:13px">Pilih jenis dokumen untuk menyaring hasil. Hasil akan muncul jika jenis tersebut sesuai dengan data pada database.</p>
</section>
<section class="card">
<h2>Dokumen Terpublikasi</h2><p class="result-count">Ditemukan <?= $totalDocs ?> dokumen. Menampilkan <?= $totalDocs ? ($offset + 1) : 0 ?>–<?= min($offset + count($docs), $totalDocs) ?> dari <?= $totalDocs ?> dokumen.</p>
<?php if(!$docs): ?><p class="muted">Tidak ada dokumen yang cocok dengan pencarian. Coba kata kunci atau filter lain.</p>
<?php else: ?><table><tr><th>Dokumen</th><th>Mitra</th><th>Masa berlaku</th><th>Program studi</th><th>File</th></tr>
<?php foreach($docs as $d): $s=$p->prepare('SELECT sp.name FROM document_programs dp JOIN study_programs sp ON sp.id=dp.prodi_id WHERE dp.document_id=? ORDER BY sp.name'); $s->execute([$d['id']]); $programNames=$s->fetchAll(PDO::FETCH_COLUMN); ?>
<tr>
  <td><strong><?= e($d['title']) ?></strong><br><small><?= e($d['document_type']) ?> · <?= e($d['document_number']??'—') ?></small></td>
  <td><?= e($d['partner']) ?></td>
  <td>
    <?php $expiryInfo = expiry_info($d['end_date'] ?? null); ?>
    <div><?= e($d['start_date']??'—') ?> – <?= e($d['end_date']??'—') ?></div>
    <span class="expiry-badge <?= e($expiryInfo['class']) ?>" style="margin-top:4px;"><?= e($expiryInfo['label']) ?></span>
  </td>
  <td><?= e(implode(', ',$programNames)) ?></td>
  <td>
    <?php if(!empty($d['file_path'])): ?>
        <!-- Tautan Unduh PDF dihapus, hanya menyisakan tombol Preview -->
        <button type="button" class="btn secondary" style="padding: 6px 14px; font-size: 13px;" 
                onclick="openPreview('<?= BASE_URL ?>/download.php?id=<?= (int)$d['id'] ?>&inline=1', '<?= e($d['title']) ?>')">
            Preview
        </button>
    <?php else: ?>—<?php endif; ?>
  </td>
</tr>
<?php endforeach; ?></table>
<?php if($totalPages > 1): ?>
<nav class="pagination" aria-label="Navigasi halaman dokumen">
 <?php if($currentPage > 1): ?>
  <a href="<?= e($paginationUrl.'?'.http_build_query(array_merge($paginationParams, ['page' => $currentPage - 1]))) ?>">Sebelumnya</a>
 <?php else: ?><span class="disabled">Sebelumnya</span><?php endif; ?>
 <?php
   $startPage = max(1, $currentPage - 2);
   $endPage = min($totalPages, $currentPage + 2);
   if ($startPage > 1) {
       echo '<a href="'.e($paginationUrl.'?'.http_build_query(array_merge($paginationParams, ['page' => 1]))).'">1</a>';
       if ($startPage > 2) echo '<span class="disabled">…</span>';
   }
   for ($i = $startPage; $i <= $endPage; $i++) {
       if ($i === $currentPage) echo '<span class="active" aria-current="page">'.$i.'</span>';
       else echo '<a href="'.e($paginationUrl.'?'.http_build_query(array_merge($paginationParams, ['page' => $i]))).'">'.$i.'</a>';
   }
   if ($endPage < $totalPages) {
       if ($endPage < $totalPages - 1) echo '<span class="disabled">…</span>';
       echo '<a href="'.e($paginationUrl.'?'.http_build_query(array_merge($paginationParams, ['page' => $totalPages]))).'">'.$totalPages.'</a>';
   }
 ?>
 <?php if($currentPage < $totalPages): ?>
  <a href="<?= e($paginationUrl.'?'.http_build_query(array_merge($paginationParams, ['page' => $currentPage + 1]))) ?>">Selanjutnya</a>
 <?php else: ?><span class="disabled">Selanjutnya</span><?php endif; ?>
</nav>
<?php endif; ?>
<?php endif; ?>
</section>

<!-- Modal Preview PDF (View-Only tanpa tombol Download & Print) -->
<div id="pdfPreviewModal" oncontextmenu="return false;" style="display:none; position:fixed; z-index:9999; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.65); align-items:center; justify-content:center;">
    <div style="background:#fff; width:92%; max-width:920px; height:88vh; border-radius:18px; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 10px 25px rgba(0,0,0,0.25);">
        <div style="padding:16px 20px; background:#173f73; color:#fff; display:flex; justify-content:space-between; align-items:center;">
            <h3 id="previewTitle" style="margin:0; font-size:16px; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:85%;">Preview Dokumen</h3>
            <button type="button" onclick="closePreview()" title="Tutup" style="background:rgba(255,255,255,0.15); border:none; color:#fff; width:32px; height:32px; border-radius:50%; font-size:20px; line-height:1; cursor:pointer; display:flex; align-items:center; justify-content:center;">&times;</button>
        </div>
        <div id="pdfCanvasContainer">
            <div id="pdfLoading" style="color:#fff; padding:40px; font-size:14px;">Memuat dokumen...</div>
        </div>
    </div>
</div>

<!-- Library PDF.js untuk merender halaman tanpa toolbar browser -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

let currentRenderTask = null;

async function openPreview(pdfUrl, docTitle) {
    const modal = document.getElementById('pdfPreviewModal');
    const container = document.getElementById('pdfCanvasContainer');
    document.getElementById('previewTitle').innerText = 'Preview: ' + docTitle;
    
    container.innerHTML = '<div style="color:#fff; padding:40px; font-size:14px;">Memuat dokumen...</div>';
    modal.style.display = 'flex';

    try {
        const loadingTask = pdfjsLib.getDocument(pdfUrl);
        const pdf = await loadingTask.promise;
        container.innerHTML = ''; // Bersihkan teks loading

        for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
            const page = await pdf.getPage(pageNum);
            const scale = 1.4; // Resolusi tajam untuk dibaca
            const viewport = page.getViewport({ scale: scale });

            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');
            canvas.height = viewport.height;
            canvas.width = viewport.width;

            container.appendChild(canvas);

            await page.render({
                canvasContext: context,
                viewport: viewport
            }).promise;
        }
    } catch (error) {
        console.error('Gagal memuat PDF:', error);
        container.innerHTML = '<div style="color:#ffb4b4; padding:40px; text-align:center;">Gagal memuat pratinjau dokumen. Pastikan file PDF valid.</div>';
    }
}

function closePreview() {
    document.getElementById('pdfPreviewModal').style.display = 'none';
    document.getElementById('pdfCanvasContainer').innerHTML = '';
}

// Tutup modal jika klik di luar area box
window.addEventListener('click', function(event) {
    const modal = document.getElementById('pdfPreviewModal');
    if (event.target === modal) {
        closePreview();
    }
});

// Blokir shortcut Print (Ctrl+P) & Save (Ctrl+S) saat modal terbuka
document.addEventListener('keydown', function(e) {
    const modal = document.getElementById('pdfPreviewModal');
    if (modal.style.display === 'flex') {
        if ((e.ctrlKey || e.metaKey) && (e.key.toLowerCase() === 'p' || e.key.toLowerCase() === 's')) {
            e.preventDefault();
        }
        if (e.key === 'Escape') {
            closePreview();
        }
    }
});
</script>

<?php page_footer(); ?>