<?php
function e(?string $s):string{return htmlspecialchars($s??'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function redirect(string $p):never{header('Location: '.BASE_URL.$p);exit;}
function csrf_token():string{if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));return $_SESSION['csrf_token'];}
function verify_csrf():void{if(!hash_equals(csrf_token(),(string)($_POST['csrf_token']??''))){http_response_code(419);exit('Token keamanan tidak valid. Muat ulang halaman.');}}
function current_user():?array{return $_SESSION['user']??null;}
function require_login():void{if(!current_user())redirect('/login.php');}
function require_admin():void{require_login();if(current_user()['role']!=='admin_utama'){http_response_code(403);exit('Akses khusus Admin Utama.');}}
function log_activity(PDO $p,string $action,string $type,?int $id,array $details=[]):void{$s=$p->prepare('INSERT INTO activity_logs(user_id,action,entity_type,entity_id,details) VALUES(?,?,?,?,?)');$s->execute([current_user()['id']??null,$action,$type,$id,json_encode($details,JSON_UNESCAPED_UNICODE)]);}
function can_access_document(PDO $p,int $id,array $u):bool{if($u['role']==='admin_utama')return true;$s=$p->prepare('SELECT 1 FROM document_programs WHERE document_id=? AND prodi_id=?');$s->execute([$id,$u['prodi_id']]);return (bool)$s->fetchColumn();}
function can_manage_document(PDO $p,int $id,array $u):bool{if($u['role']==='admin_utama')return true;$s=$p->prepare("SELECT 1 FROM document_programs WHERE document_id=? AND prodi_id=? AND relationship_type='penanggung_jawab'");$s->execute([$id,$u['prodi_id']]);return (bool)$s->fetchColumn();}

/**
 * Menghitung status dan sisa hari masa berlaku dokumen berdasarkan tanggal akhir.
 * Dipakai bersama di dashboard.php dan index.php.
 */
function expiry_info(?string $endDate): array {
    if (!$endDate || $endDate === '0000-00-00') {
        return ['label' => 'Tanggal akhir kosong', 'class' => 'expiry-unknown', 'date' => '—', 'days' => null];
    }

    $expiry = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$expiry || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        return ['label' => 'Tanggal tidak valid', 'class' => 'expiry-unknown', 'date' => e($endDate), 'days' => null];
    }

    $today = new DateTimeImmutable('today');
    $days = (int) $today->diff($expiry)->format('%r%a');

    if ($days < 0) {
        return [
            'label' => 'Habis ' . abs($days) . ' hari lalu',
            'class' => 'expiry-expired',
            'date' => $expiry->format('d-m-Y'),
            'days' => $days,
        ];
    }
    if ($days === 0) {
        return [
            'label' => 'Berakhir hari ini',
            'class' => 'expiry-warning',
            'date' => $expiry->format('d-m-Y'),
            'days' => 0,
        ];
    }
    if ($days <= 90) {
        return [
            'label' => 'Sisa ' . $days . ' hari',
            'class' => 'expiry-warning',
            'date' => $expiry->format('d-m-Y'),
            'days' => $days,
        ];
    }
    return [
        'label' => 'Aktif · ' . $days . ' hari',
        'class' => 'expiry-active',
        'date' => $expiry->format('d-m-Y'),
        'days' => $days,
    ];
}

function page_header(string $title):void{
    $currentUser = current_user();
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> · <?=e(APP_NAME)?></title><style>
:root{font-family:Inter,system-ui,"Segoe UI",sans-serif;color:#172033;background:#f3f6fb}*{box-sizing:border-box}body{margin:0}

/* Styling Navbar / Menubar Modern & Sticky */
.top{background:#123b73;color:#fff;padding:14px 5%;display:flex;justify-content:space-between;align-items:center;gap:15px;position:sticky;top:0;z-index:1000;box-shadow:0 2px 8px rgba(0,0,0,0.15)}
.top nav{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.top a{color:white;text-decoration:none;font-size:14px;font-weight:500;padding:6px 10px;border-radius:6px;transition:background 0.2s}
.top a:hover{background:rgba(255,255,255,0.15)}

.brand{font-weight:750;display:inline-flex;align-items:center;gap:12px;min-width:0;text-decoration:none;color:white}
.brand-logo{display:block;width:auto;height:40px;max-width:min(42vw,240px);object-fit:contain}
.brand-name{display:inline-block;line-height:1.25}

/* Tombol Hamburger untuk Mobile */
.nav-toggle{display:none;background:none;border:0;color:white;font-size:24px;cursor:pointer;padding:4px}

/* CSS Responsive untuk Layar HP / Mobile */
@media(max-width:768px){
    .nav-toggle{display:block}
    .top{padding:12px 4%;flex-wrap:wrap}
    .brand-logo{height:34px;max-width:45vw}
    
    .top nav{
        display:none;
        flex-direction:column;
        width:100%;
        background:#123b73;
        position:absolute;
        top:100%;
        left:0;
        padding:15px 20px;
        border-top:1px solid rgba(255,255,255,0.1);
        box-shadow:0 6px 12px rgba(0,0,0,0.15);
        gap:8px;
    }
    .top nav.active{display:flex}
    .top nav a{width:100%;padding:10px 12px;border-radius:6px}
    .top nav a:hover{background:rgba(255,255,255,0.1)}
}

main{max-width:1150px;margin:28px auto;padding:0 16px}
.card{background:#fff;border:1px solid #e1e7f0;border-radius:15px;padding:22px;margin-bottom:18px;box-shadow:0 6px 24px #16365b08;overflow-x:auto}
h1{font-size:clamp(24px,3vw,34px);margin:0 0 8px}h2{font-size:20px;margin-top:0}.muted{color:#667085}
.btn{display:inline-block;background:#164e91;color:#fff;border:0;border-radius:9px;padding:10px 14px;text-decoration:none;cursor:pointer;font:inherit}.secondary{background:#e8eef7;color:#17395f}
input,select,textarea{width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;font:inherit;background:white}
label{display:block;font-weight:650;margin:13px 0 6px}
table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:11px;border-bottom:1px solid #e6ebf2;vertical-align:top}th{font-size:13px;color:#475467}
.badge{display:inline-block;background:#e8eef7;color:#284b75;padding:4px 8px;border-radius:99px;font-size:12px}
.alert{padding:12px;background:#fff0c2;border-radius:9px;margin:12px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.check{display:flex;gap:8px;align-items:center;font-weight:400;margin:8px 0}.check input{width:auto}
small{font-size:12px}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}
footer{text-align:center;padding:24px;color:#667085;font-size:13px}

@media(max-width:650px){
    table{display:block;overflow-x:auto}
    .grid{grid-template-columns:1fr !important}
    .actions .btn{width:100%;text-align:center}
}

/* ============================================================
   TEMA BIRU ORGANIK — GLOBAL (berlaku di semua halaman)
   ============================================================ */
:root{
  --blue-900:#0b3d75;
  --blue-700:#1a6fc4;
  --blue-500:#2e9be6;
  --blue-300:#7cc6f2;
  --blue-100:#e6f4fd;
  --ink:#0f2a4a;
}

body{
  background:
    radial-gradient(1200px 600px at 110% -10%, rgba(46,155,230,.25), transparent 60%),
    radial-gradient(900px 500px at -10% 110%, rgba(124,198,242,.35), transparent 60%),
    linear-gradient(180deg,#ffffff 0%, #f3f9ff 100%) !important;
  color:var(--ink) !important;
  position:relative;
  overflow-x:hidden;
}
body::before,
body::after{
  content:"";position:fixed;z-index:-1;border-radius:50%;
  filter:blur(2px);pointer-events:none;
}
body::before{
  width:520px;height:520px;right:-160px;top:-160px;
  background:radial-gradient(circle at 30% 30%, #2e9be6, #1a6fc4 60%, transparent 70%);
  opacity:.22;
}
body::after{
  width:640px;height:640px;left:-220px;bottom:-220px;
  background:radial-gradient(circle at 60% 40%, #7cc6f2, #2e9be6 60%, transparent 70%);
  opacity:.20;
}

/* Navbar gradient */
.top{
  background:linear-gradient(135deg,#0b3d75 0%,#1a6fc4 100%) !important;
  box-shadow:0 6px 20px rgba(11,61,117,.25) !important;
}
.top a{border-radius:999px !important}
.top a:hover{background:rgba(255,255,255,.18) !important}

/* Card soft & rounded */
.card{
  background:rgba(255,255,255,.9) !important;
  border:1px solid rgba(46,155,230,.15) !important;
  border-radius:20px !important;
  box-shadow:0 10px 30px rgba(26,111,196,.08) !important;
}

/* Judul */
h1,h2{color:var(--blue-900);letter-spacing:-.3px}

/* Input & select */
input,select,textarea{
  border:1px solid #cfe3f6 !important;
  border-radius:12px !important;
  background:#f7fbff !important;
  transition:all .2s ease;
}
input:focus,select:focus,textarea:focus{
  border-color:#2e9be6 !important;
  background:#fff !important;
  box-shadow:0 0 0 4px rgba(46,155,230,.15) !important;
  outline:none;
}

/* Tombol pill gradient */
.btn{
  background:linear-gradient(135deg,#2e9be6,#1a6fc4) !important;
  color:#fff !important;
  border-radius:999px !important;
  padding:11px 22px !important;
  font-weight:600 !important;
  box-shadow:0 8px 18px rgba(46,155,230,.35) !important;
  transition:transform .15s ease, box-shadow .2s ease !important;
}
.btn:hover{
  transform:translateY(-1px);
  box-shadow:0 12px 22px rgba(46,155,230,.45) !important;
}
.btn.secondary{
  background:#e6f4fd !important;
  color:var(--blue-900) !important;
  box-shadow:inset 0 0 0 1px rgba(46,155,230,.25) !important;
}
.btn.secondary:hover{background:#d5ebfb !important}

/* Tabel soft blue */
table th{
  background:linear-gradient(135deg,#eaf5fe,#d7ecfb) !important;
  color:var(--blue-900) !important;
  font-weight:700 !important;
}
table tr:hover td{background:#f2f9ff !important}

/* Badge & alert */
.badge{
  background:#e6f4fd !important;
  color:var(--blue-900) !important;
  border:1px solid rgba(46,155,230,.25);
}
.alert{
  background:#e6f4fd !important;
  border:1px solid #bfe0f7 !important;
  color:#0b3d75 !important;
  border-radius:12px !important;
}

/* Pagination */
.pagination a,.pagination span,
.dashboard-pagination a,.dashboard-pagination span{
  border-radius:12px !important;
}
.pagination .active,.dashboard-pagination .current{
  background:linear-gradient(135deg,#2e9be6,#1a6fc4) !important;
  color:#fff !important;
  border-color:transparent !important;
}

/* Search grid (khusus index.php) */
.search-grid{
  display:grid;
  grid-template-columns:minmax(220px,2fr) minmax(200px,1fr) minmax(200px,1fr) auto;
  gap:12px;align-items:end;
}
.search-actions{display:flex;gap:8px;flex-wrap:wrap}
.result-count{margin:14px 0;color:#4b6b8a !important;font-size:14px}

/* Banner brand (khusus index.php) */
.akbara-brand-banner{
  display:flex;align-items:center;gap:28px;padding:28px;margin-bottom:18px;
  color:#fff;position:relative;overflow:hidden;
  background:linear-gradient(135deg, #0b3d75 0%, #1a6fc4 55%, #2e9be6 100%) !important;
  border-radius:24px !important;
  box-shadow:0 18px 40px rgba(11,61,117,.25);
}
.akbara-brand-banner::after{
  content:"";position:absolute;width:420px;height:420px;
  right:-120px;bottom:-160px;border-radius:50%;
  background:radial-gradient(circle at 30% 30%, rgba(255,255,255,.35), transparent 65%);
  pointer-events:none;
}
.akbara-brand-logo{flex:0 1 48%;min-width:0}
.akbara-logo-image{display:block;width:100%;max-width:490px;height:auto;object-fit:contain}
.akbara-brand-copy{flex:1 1 52%}
.akbara-brand-copy h1{margin:0 0 10px;color:#fff;line-height:1.2;font-size:clamp(1.6rem,2.6vw,2.4rem)}
.akbara-brand-copy p{margin:0;color:#e8eef7;line-height:1.6}

/* Modal preview PDF */
#pdfPreviewModal > div{
  border-radius:18px !important;
  box-shadow:0 24px 60px rgba(11,61,117,.4) !important;
}
#pdfPreviewModal > div > div:first-child{
  background:linear-gradient(135deg,#0b3d75,#1a6fc4) !important;
}

/* Dashboard search (khusus dashboard.php) */
.dashboard-search{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:14px 0 18px}
.dashboard-search input{flex:1 1 260px;min-width:180px}
.dashboard-search button{
  padding:11px 22px;border-radius:999px;border:0;cursor:pointer;font:inherit;font-weight:600;
  background:linear-gradient(135deg,#2e9be6,#1a6fc4);color:#fff;
}
.dashboard-search a{
  padding:11px 22px;border-radius:999px;text-decoration:none;
  background:#e6f4fd;color:var(--blue-900);font-weight:600;
}

/* Expiry badge (dashboard & index) */
.expiry-badge{display:inline-block;padding:5px 9px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}
.expiry-expired{color:#991b1b;background:#fee2e2}
.expiry-warning{color:#854d0e;background:#fef3c7}
.expiry-active{color:#166534;background:#dcfce7}
.expiry-unknown{color:#475569;background:#e2e8f0}
.expiry-date{display:block;margin-top:4px;color:#64748b;font-size:12px}

/* Footer */
footer{color:#5a748f !important}

/* Responsif tema */
@media(max-width:850px){
  .search-grid{grid-template-columns:1fr 1fr}
}
@media(max-width:680px){
  .akbara-brand-banner{
    flex-direction:column;align-items:flex-start;gap:18px;padding:20px;border-radius:18px !important;
  }
  .akbara-brand-logo{flex-basis:auto;width:100%}
  .akbara-logo-image{max-width:420px}
  .search-grid{grid-template-columns:1fr}
}
</style></head><body>

<header class="top">
    <a class="brand" href="<?=BASE_URL?>/index.php">
        <img class="brand-logo" src="<?=BASE_URL?>/assets/logo-akbara.png" alt="Logo Politeknik Akbara">
        <span class="brand-name"><?=e(APP_NAME)?></span>
    </a>
    
    <!-- Tombol Hamburger untuk HP -->
    <button class="nav-toggle" onclick="toggleNavbar()" aria-label="Toggle Menu">☰</button>

    <nav id="mainNav">
        <a href="<?=BASE_URL?>/index.php">Beranda</a>
        <a href="<?=BASE_URL?>/profil.php">Profil Kerja Sama</a>
        <?php if($currentUser):?>
            <a href="<?=BASE_URL?>/dashboard.php">Dashboard</a>
            <a href="<?=BASE_URL?>/followups.php">Monitoring</a>
            <a href="<?=BASE_URL?>/backups.php">Backup Database</a>
            <?php if($currentUser['role']==='admin_utama'):?>
                <a href="<?=BASE_URL?>/approvals.php">Persetujuan</a>
                <a href="<?=BASE_URL?>/followup_approvals.php">Verifikasi Kegiatan</a>
                <a href="<?=BASE_URL?>/users.php">Pengguna</a>
                <a href="<?=BASE_URL?>/partners.php">Mitra</a>
            <?php endif;?>
            <a href="<?=BASE_URL?>/logout.php" style="color:#ffcccc;">Keluar</a>
        <?php else:?>
            <a href="<?=BASE_URL?>/login.php">Login Admin</a>
        <?php endif;?>
    </nav>
</header>

<script>
function toggleNavbar() {
    const nav = document.getElementById('mainNav');
    nav.classList.toggle('active');
}
</script>

<main><?php }

function page_footer():void{?></main><footer>Create by Bayu Nurcahyo BD2303007 . Politeknik Akbara · Sistem Informasi Kerja Sama dan MoU</footer></body></html><?php }

function upload_document_file(array $file):?string {
 if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
 if($file['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Upload gagal.');
 if($file['size']>MAX_UPLOAD_BYTES)throw new RuntimeException('Ukuran file maksimal 10 MB.');
 $finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file($file['tmp_name']);
 $allowed=['application/pdf'=>'pdf'];
 if(!isset($allowed[$mime]))throw new RuntimeException('Format file harus PDF.');
 $dir=dirname(__DIR__).'/storage/documents';if(!is_dir($dir)&&!mkdir($dir,0750,true))throw new RuntimeException('Folder penyimpanan tidak dapat dibuat.');
 $name=bin2hex(random_bytes(20)).'.pdf';
 if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$name))throw new RuntimeException('Gagal menyimpan file.');
 return 'storage/documents/'.$name;
}