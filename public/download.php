<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/bootstrap.php';
$p=db();
$id=(int)($_GET['id']??0);
if($id<1){http_response_code(404);exit('Dokumen tidak ditemukan.');}
$s=$p->prepare("SELECT d.id,d.status,d.current_revision_id,r.file_path,r.title,r.document_number FROM cooperation_documents d JOIN document_revisions r ON r.id=d.current_revision_id WHERE d.id=?");
$s->execute([$id]);$doc=$s->fetch();
if(!$doc||empty($doc['file_path'])){http_response_code(404);exit('File dokumen tidak ditemukan.');}
$user=current_user();
// Public visitors may only download the currently published version.
if($doc['status']!=='published'){
 if(!$user){http_response_code(403);exit('Dokumen belum dipublikasikan.');}
 if(!can_access_document($p,$id,$user)){http_response_code(404);exit('Dokumen tidak ditemukan.');}
}
$relative=(string)$doc['file_path'];
if(!preg_match('#^storage/documents/[a-f0-9]{40}\.pdf$#',$relative)){http_response_code(404);exit('Lokasi file tidak valid.');}
$base=realpath(dirname(__DIR__).'/storage/documents');$path=realpath(dirname(__DIR__).'/'.$relative);
if(!$base||!$path||!str_starts_with($path,$base.DIRECTORY_SEPARATOR)||!is_file($path)){http_response_code(404);exit('File tidak ditemukan.');}
$filename='dokumen-kerja-sama-'.$id.'.pdf';

// TAMBAHAN: Cek apakah ini permintaan preview (inline) atau download (attachment)
$disposition = (isset($_GET['inline']) && $_GET['inline'] === '1') ? 'inline' : 'attachment';

header('Content-Type: application/pdf');
header('Content-Length: '.(string)filesize($path));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: '.$disposition.'; filename="'.$filename.'"');
header('Cache-Control: private, no-store, max-age=0');
readfile($path);exit;