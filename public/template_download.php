<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// Gunakan fungsi login bawaan sistem
require_login();
$u = current_user();

if (!in_array($u['role'] ?? '', ['admin_utama', 'admin_kaprodi'], true)) {
    http_response_code(403);
    exit('Akses ditolak.');
}

// Whitelist template yang diizinkan
$allowedTemplates = [
    'monitoring' => [
        'filename' => 'template_laporan_monitoring.docx',
        'download_name' => 'Template_Laporan_Monitoring_Akbara.docx',
        'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ],
    'mou' => [
        'filename' => 'template_mou_akbara.docx',
        'download_name' => 'Draft_Template_MoU_Politeknik_Akbara.docx',
        'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ],
];

$key = $_GET['type'] ?? '';
if (!isset($allowedTemplates[$key])) {
    http_response_code(404);
    exit('Template tidak ditemukan.');
}

$template = $allowedTemplates[$key];
$filePath = __DIR__ . '/../storage/templates/' . $template['filename'];

if (!is_file($filePath)) {
    http_response_code(404);
    exit('File template belum diunggah ke server (storage/templates/' . htmlspecialchars($template['filename']) . ').');
}

// Bersihkan buffer output agar file DOCX tidak korup saat diunduh
if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Description: File Transfer');
header('Content-Type: ' . $template['mime']);
header('Content-Disposition: attachment; filename="' . $template['download_name'] . '"');
header('Content-Length: ' . filesize($filePath));
header('Pragma: public');
header('Cache-Control: must-revalidate');

readfile($filePath);
exit;