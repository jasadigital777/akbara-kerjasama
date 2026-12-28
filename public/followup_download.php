<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../includes/followup_helpers.php';
$p=db();$id=(int)($_GET['id']??0);if(!$id){http_response_code(404);exit('Bukti tidak ditemukan.');}
$s=$p->prepare('SELECT f.*,a.publication_status,a.prodi_id FROM follow_up_documents f JOIN follow_up_activities a ON a.id=f.activity_id WHERE f.id=?');$s->execute([$id]);$f=$s->fetch();
if(!$f){http_response_code(404);exit('Bukti tidak ditemukan.');}
$u=current_user();
if($f['publication_status']!=='published'){
 if(!$u || (($u['role']??'')!=='admin_utama' && (int)$u['prodi_id']!==(int)$f['prodi_id'])){http_response_code(403);exit('Bukti belum dipublikasikan.');}
}
$relative=(string)$f['stored_path'];
if(!preg_match('#^storage/followups/[a-f0-9]{40}\.(pdf|jpg|png)$#',$relative)){http_response_code(404);exit('Lokasi file tidak valid.');}
$root=realpath(dirname(__DIR__).'/storage/followups');$path=realpath(dirname(__DIR__).'/'.$relative);
if(!$root||!$path||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)||!is_file($path)){http_response_code(404);exit('File tidak ditemukan.');}
$ext=pathinfo($path,PATHINFO_EXTENSION);$name='bukti-kegiatan-'.$id.'.'.$ext;
header('Content-Type: '.$f['mime_type']);header('Content-Length: '.(string)filesize($path));header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="'.$name.'"');header('Cache-Control: private, no-store, max-age=0');readfile($path);exit;
