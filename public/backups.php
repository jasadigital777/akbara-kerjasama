<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_admin(); // Pastikan hanya admin yang dapat mengakses
$p = db();

$backupDir = __DIR__ . '/../storage/backups/';

// Pastikan folder penyimpanan backup ada
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

// 1. PROSES BUAT BACKUP BARU
if (isset($_GET['action']) && $_GET['action'] === 'create') {
    try {
        $tables = [];
        $result = $p->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        
        $sqlScript = "-- Backup Database\n-- Waktu: " . date('Y-m-d H:i:s') . "\n\n";
        $sqlScript .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($result as $table) {
            // Struktur Tabel
            $row = $p->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
            $sqlScript .= "\n\n" . $row[1] . ";\n\n";

            // Data Tabel
            $rows = $p->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $sqlScript .= "INSERT INTO `$table` VALUES(";
                $values = array_map(function ($value) use ($p) {
                    return $value === null ? 'NULL' : $p->quote($value);
                }, array_values($r));
                $sqlScript .= implode(', ', $values);
                $sqlScript .= ");\n";
            }
        }
        $sqlScript .= "\nSET FOREIGN_KEY_CHECKS=1;\n";

        // Simpan File
        $filename = 'backup-' . date('Y-m-d_H-i-s') . '.sql';
        file_put_contents($backupDir . $filename, $sqlScript);

        $_SESSION['success_message'] = "Backup database berhasil dibuat: " . $filename;
    } catch (Throwable $e) {
        $_SESSION['error_message'] = "Gagal membuat backup: " . $e->getMessage();
    }

    redirect('/backups.php');
}

// 2. PROSES UNDUH FILE BACKUP
if (isset($_GET['download'])) {
    $filename = basename($_GET['download']);
    $filePath = $backupDir . $filename;
    
    if (preg_match('/^backup-.*\.sql$/', $filename) && file_exists($filePath)) {
        header('Content-Type: application/sql');
        header('Content-Length: ' . filesize($filePath));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($filePath);
        exit;
    } else {
        $_SESSION['error_message'] = "File backup tidak ditemukan atau tidak valid.";
        redirect('/backups.php');
    }
}

// 3. BACA DAFTAR FILE BACKUP
$backupFiles = [];
if (is_dir($backupDir)) {
    $files = scandir($backupDir);
    foreach ($files as $file) {
        if ($file !== '.' && $file !== '..' && pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
            $filePath = $backupDir . $file;
            $backupFiles[] = [
                'name' => $file,
                'size' => filesize($filePath),
                'date' => filemtime($filePath)
            ];
        }
    }
    usort($backupFiles, function($a, $b) {
        return $b['date'] <=> $a['date'];
    });
}

page_header('Kelola Backup Database');
?>

<section class="card">
    <h1>Daftar Backup Database</h1>
    <p class="muted">Berikut adalah daftar file cadangan (backup) database sistem yang tersimpan di server.</p>

    <?php if(isset($_SESSION['error_message'])): ?>
        <div class="alert" style="background:#fee4e2; color:#b42318; padding:12px; border-radius:8px; margin-bottom:16px;">
            <?= e($_SESSION['error_message']); unset($_SESSION['error_message']); ?>
        </div>
    <?php endif; ?>

    <?php if(isset($_SESSION['success_message'])): ?>
        <div class="alert" style="background:#d1fadf; color:#027a48; padding:12px; border-radius:8px; margin-bottom:16px;">
            <?= e($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>

    <div style="margin-bottom: 20px;">
        <a href="<?= BASE_URL ?>/backups.php?action=create" class="btn" onclick="return confirm('Apakah Anda yakin ingin membackup database sekarang?');">
            Buat Backup Baru Sekarang
        </a>
    </div>

    <?php if(empty($backupFiles)): ?>
        <p class="muted">Belum ada file backup yang tersedia.</p>
    <?php else: ?>
        <table>
            <tr>
                <th>Nama File</th>
                <th>Ukuran</th>
                <th>Tanggal Dibuat</th>
                <th>Aksi</th>
            </tr>
            <?php foreach($backupFiles as $bf): ?>
            <tr>
                <td><strong><?= e($bf['name']) ?></strong></td>
                <td><?= number_format($bf['size'] / 1024, 2) ?> KB</td>
                <td><?= date('Y-m-d H:i:s', $bf['date']) ?></td>
                <td>
                    <a href="<?= BASE_URL ?>/backups.php?download=<?= urlencode($bf['name']) ?>" class="btn secondary" style="padding: 6px 12px; font-size: 13px;">
                        Unduh SQL
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</section>

<?php page_footer(); ?>