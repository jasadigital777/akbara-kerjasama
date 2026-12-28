<?php
function followup_can_access(PDO $p, int $id, array $u): bool {
    if (($u['role'] ?? '') === 'admin_utama') return true;
    $s=$p->prepare('SELECT 1 FROM follow_up_activities WHERE id=? AND prodi_id=?');
    $s->execute([$id,(int)$u['prodi_id']]); return (bool)$s->fetchColumn();
}
function followup_upload(array $file): ?array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new RuntimeException('Upload bukti kegiatan gagal.');
    if (($file['size'] ?? 0)>10*1024*1024) throw new RuntimeException('Ukuran setiap file maksimal 10 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
    if (!isset($allowed[$mime])) throw new RuntimeException('File bukti harus PDF, JPG, atau PNG.');
    $dir=dirname(__DIR__).'/storage/followups';
    if (!is_dir($dir) && !mkdir($dir,0750,true)) throw new RuntimeException('Folder bukti kegiatan tidak dapat dibuat.');
    $name=bin2hex(random_bytes(20)).'.'.$allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'],$dir.'/'.$name)) throw new RuntimeException('File bukti gagal disimpan.');
    return ['path'=>'storage/followups/'.$name,'mime'=>$mime,'size'=>(int)$file['size']];
}
function followup_save_file(PDO $p,int $activityId,array $upload,int $userId,string $original): void {
    $s=$p->prepare('INSERT INTO follow_up_documents(activity_id,original_name,stored_path,mime_type,file_size,uploaded_by) VALUES(?,?,?,?,?,?)');
    $s->execute([$activityId,mb_substr($original,0,255),$upload['path'],$upload['mime'],$upload['size'],$userId]);
}
function followup_log(PDO $p,int $id,int $actor,string $action,?string $notes=null): void {
    $s=$p->prepare('INSERT INTO follow_up_publication_logs(activity_id,actor_id,action,notes) VALUES(?,?,?,?)');
    $s->execute([$id,$actor,$action,$notes]);
}
function followup_status_label(string $s): string {
    return ['belum_dikerjakan'=>'Belum dikerjakan','sedang_dikerjakan'=>'Sedang dikerjakan','sudah_dikerjakan'=>'Sudah dikerjakan'][$s] ?? $s;
}
function followup_publication_label(string $s): string {
    return ['draft'=>'Draft','pending'=>'Menunggu verifikasi','published'=>'Dipublikasikan','rejected'=>'Ditolak'][$s] ?? $s;
}
