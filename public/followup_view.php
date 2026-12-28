<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../includes/followup_helpers.php';
require_login();$p=db();$u=current_user();$id=(int)($_GET['id']??0);
if(!$id||!followup_can_access($p,$id,$u)){http_response_code(404);exit('Kegiatan tidak ditemukan.');}
$s=$p->prepare("SELECT a.*,sp.name prodi_name,r.title agreement_title,pa.name partner FROM follow_up_activities a JOIN study_programs sp ON sp.id=a.prodi_id JOIN cooperation_documents d ON d.id=a.document_id JOIN document_revisions r ON r.id=d.current_revision_id JOIN partners pa ON pa.id=r.partner_id WHERE a.id=?");
$s->execute([$id]);$a=$s->fetch();if(!$a){http_response_code(404);exit('Kegiatan tidak ditemukan.');}
$editable=($u['role']==='admin_utama'||(int)$u['prodi_id']===(int)$a['prodi_id']);$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 if(!$editable){http_response_code(403);exit('Tidak memiliki akses.');}
 $action=(string)($_POST['action']??'');
 if($action==='save'){
  $name=trim((string)($_POST['activity_name']??''));$desc=trim((string)($_POST['description']??''));$status=(string)($_POST['implementation_status']??'belum_dikerjakan');$planned=$_POST['planned_date']?:null;$real=$_POST['realization_date']?:null;
  if($name===''||!in_array($status,['belum_dikerjakan','sedang_dikerjakan','sudah_dikerjakan'],true))$error='Periksa nama dan status kegiatan.';
  else{
   $upload=null;
   try{
    $upload=followup_upload($_FILES['evidence']??[]);
    $p->beginTransaction();
    $old=$a['implementation_status'];
    // Any content change invalidates an earlier publication until it is reviewed again.
    $p->prepare("UPDATE follow_up_activities SET activity_name=?,description=?,implementation_status=?,planned_date=?,realization_date=?,submitted_at=IF(publication_status='published',NOW(),submitted_at),publication_status=IF(publication_status='published','pending',publication_status),reviewed_by=NULL,reviewed_at=NULL,review_notes=NULL,published_at=NULL WHERE id=?")
      ->execute([$name,$desc?:null,$status,$planned,$real,$id]);
    if($old!==$status)$p->prepare('INSERT INTO follow_up_histories(activity_id,changed_by,old_status,new_status,notes) VALUES(?,?,?,?,?)')->execute([$id,$u['id'],$old,$status,'Perubahan melalui formulir kegiatan']);
    if($upload)followup_save_file($p,$id,$upload,$u['id'],(string)($_FILES['evidence']['name']??'Bukti kegiatan'));
    $p->commit();redirect('/followup_view.php?id='.$id);
   }catch(Throwable $e){if($p->inTransaction())$p->rollBack();if($upload){$f=dirname(__DIR__).'/'.$upload['path'];if(is_file($f))@unlink($f);}$error=$e instanceof RuntimeException?$e->getMessage():'Perubahan gagal disimpan.';}
  }
 } elseif($action==='submit'){
  $s=$p->prepare("UPDATE follow_up_activities SET publication_status='pending',submitted_at=NOW(),reviewed_by=NULL,reviewed_at=NULL,review_notes=NULL,published_at=NULL WHERE id=? AND publication_status IN ('draft','rejected')");
  $s->execute([$id]);
  if($s->rowCount()) {followup_log($p,$id,(int)$u['id'],'submitted');redirect('/followup_view.php?id='.$id);}
  $error='Kegiatan tidak dapat diajukan. Pastikan statusnya Draft atau Ditolak.';
 }
}
$s=$p->prepare('SELECT * FROM follow_up_documents WHERE activity_id=? ORDER BY id DESC');$s->execute([$id]);$docs=$s->fetchAll();
$s=$p->prepare('SELECT h.*,u.name FROM follow_up_histories h JOIN users u ON u.id=h.changed_by WHERE h.activity_id=? ORDER BY h.id DESC');$s->execute([$id]);$history=$s->fetchAll();
page_header('Detail Tindak Lanjut');?>
<section class="card"><a href="<?=BASE_URL?>/followups.php">← Monitoring Tindak Lanjut</a><h1 style="margin-top:14px"><?=e($a['activity_name'])?></h1><p><span class="badge"><?=e(followup_publication_label($a['publication_status']))?></span> <span class="badge"><?=e(followup_status_label($a['implementation_status']))?></span></p><p><strong>Dokumen:</strong> <?=e($a['agreement_title'])?></p><p><strong>Mitra:</strong> <?=e($a['partner'])?> · <strong>Prodi:</strong> <?=e($a['prodi_name'])?></p>
<?php if($a['description']):?><p><?=nl2br(e($a['description']))?></p><?php endif;?>
<p><strong>Rencana:</strong> <?=e($a['planned_date']??'—')?> · <strong>Realisasi:</strong> <?=e($a['realization_date']??'—')?></p>
<?php if($a['review_notes']):?><div class="alert">Catatan Admin Utama: <?=nl2br(e($a['review_notes']))?></div><?php endif;?>
<h2>Bukti kegiatan</h2><?php if(!$docs):?><p class="muted">Belum ada bukti diunggah.</p><?php else:?><ul><?php foreach($docs as $d):?><li><?=e($d['original_name'])?> · <a href="<?=BASE_URL?>/followup_download.php?id=<?=(int)$d['id']?>">Unduh</a></li><?php endforeach;?></ul><?php endif;?>
</section>
<?php if($editable):?><section class="card"><h2>Perbarui kegiatan</h2><?php if($error):?><div class="alert"><?=e($error)?></div><?php endif;?><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save"><label>Nama kegiatan</label><input name="activity_name" required value="<?=e($a['activity_name'])?>"><label>Deskripsi</label><textarea name="description" rows="3"><?=e($a['description']??'')?></textarea><label>Status pelaksanaan</label><select name="implementation_status"><?php foreach(['belum_dikerjakan'=>'Belum dikerjakan','sedang_dikerjakan'=>'Sedang dikerjakan','sudah_dikerjakan'=>'Sudah dikerjakan'] as $v=>$label):?><option value="<?=e($v)?>" <?=$a['implementation_status']===$v?'selected':''?>><?=e($label)?></option><?php endforeach;?></select><div class="grid"><div><label>Rencana tanggal</label><input type="date" name="planned_date" value="<?=e($a['planned_date']??'')?>"></div><div><label>Tanggal realisasi</label><input type="date" name="realization_date" value="<?=e($a['realization_date']??'')?>"></div></div><label>Tambah bukti (PDF/JPG/PNG, maks. 10 MB)</label><input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"><div class="actions"><button class="btn">Simpan perubahan</button></div></form>
<?php if(in_array($a['publication_status'],['draft','rejected'],true)):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="submit"><div class="actions"><button class="btn" type="submit">Ajukan publikasi ke Admin Utama</button></div></form><?php elseif($a['publication_status']==='pending'):?><p class="muted">Menunggu verifikasi Admin Utama.</p><?php else:?><p class="muted">Kegiatan telah dipublikasikan. Jika diperbarui, publikasi akan ditinjau ulang.</p><?php endif;?></section><?php endif;?>
<section class="card"><h2>Riwayat perubahan status</h2><?php if(!$history):?><p class="muted">Belum ada riwayat.</p><?php else:?><ul><?php foreach($history as $h):?><li><?=e($h['created_at'])?> — <?=e($h['name'])?>: <?=e(followup_status_label($h['old_status']??'—'))?> → <?=e(followup_status_label($h['new_status']))?></li><?php endforeach;?></ul><?php endif;?></section>
<?php page_footer();?>
