<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../includes/followup_helpers.php';
require_admin();$p=db();$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$id=(int)($_POST['activity_id']??0);$decision=(string)($_POST['decision']??'');$notes=trim((string)($_POST['notes']??''));
 if(!in_array($decision,['approved','rejected'],true))$error='Keputusan tidak valid.';
 else{
  try{$p->beginTransaction();$s=$p->prepare("SELECT * FROM follow_up_activities WHERE id=? AND publication_status='pending' FOR UPDATE");$s->execute([$id]);$a=$s->fetch();if(!$a)throw new RuntimeException();
   if($decision==='approved')$p->prepare("UPDATE follow_up_activities SET publication_status='published',reviewed_by=?,reviewed_at=NOW(),review_notes=?,published_at=NOW() WHERE id=?")->execute([current_user()['id'],$notes?:null,$id]);
   else $p->prepare("UPDATE follow_up_activities SET publication_status='rejected',reviewed_by=?,reviewed_at=NOW(),review_notes=?,published_at=NULL WHERE id=?")->execute([current_user()['id'],$notes?:null,$id]);
   followup_log($p,$id,(int)current_user()['id'],$decision==='approved'?'approved':'rejected',$notes?:null);log_activity($p,'review_followup','follow_up_activity',$id,['decision'=>$decision,'notes'=>$notes]);$p->commit();redirect('/followup_approvals.php');
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();$error='Keputusan gagal disimpan. Pengajuan mungkin sudah diproses.';}
 }
}
$rows=$p->query("SELECT a.*,sp.name prodi_name,r.title agreement_title,u.name submitter FROM follow_up_activities a JOIN study_programs sp ON sp.id=a.prodi_id JOIN cooperation_documents d ON d.id=a.document_id JOIN document_revisions r ON r.id=d.current_revision_id JOIN users u ON u.id=a.created_by WHERE a.publication_status='pending' ORDER BY a.submitted_at,a.id")->fetchAll();
page_header('Persetujuan Tindak Lanjut');?>
<section class="card"><h1>Persetujuan Monitoring Tindak Lanjut</h1><p class="muted">Hanya Admin Utama yang dapat mempublikasikan kegiatan dan bukti pendukungnya.</p><?php if($error):?><div class="alert"><?=e($error)?></div><?php endif;?><?php if(!$rows):?><p class="muted">Tidak ada pengajuan menunggu.</p><?php else:foreach($rows as $a):?><div class="card"><h2><?=e($a['activity_name'])?></h2><p><?=e($a['agreement_title'])?></p><p class="muted"><?=e($a['prodi_name'])?> · diajukan oleh <?=e($a['submitter'])?> · <?=e($a['submitted_at']??'')?></p><p><?=nl2br(e($a['description']??''))?></p><a href="<?=BASE_URL?>/followup_view.php?id=<?=(int)$a['id']?>">Lihat detail dan bukti</a><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="activity_id" value="<?=(int)$a['id']?>"><label>Catatan verifikasi</label><textarea name="notes" rows="2"></textarea><div class="actions"><button class="btn" name="decision" value="approved">Setujui & Publikasikan</button><button class="btn secondary" name="decision" value="rejected">Tolak</button></div></form></div><?php endforeach;endif;?></section><?php page_footer();?>
