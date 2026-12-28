<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$currentUser = current_user();
page_header('Profil Kerja Sama dan MoU');
?>

<section class="card akbara-brand-banner">
    <div class="akbara-brand-logo">
        <img src="<?= BASE_URL ?>/assets/logo-akbara.png" alt="Logo Politeknik Akbara" class="akbara-logo-image">
    </div>
    <div class="akbara-brand-copy">
        <h1>Profil Kerja Sama &amp; MoU</h1>
        <p>Unit Kerja Sama, Humas, dan Kemitraan — Politeknik Akbara Surakarta.</p>
    </div>
</section>

<style>
.profil-steps {
    padding-left: 20px;
    margin: 12px 0 0;
    line-height: 1.7;
}
.profil-steps li {
    margin-bottom: 10px;
}
.partner-logos-box {
    background: #ffffff;
    border: 1px solid #e6f0fa;
    border-radius: 16px;
    padding: 20px;
    margin-top: 14px;
    text-align: center;
    box-shadow: inset 0 0 0 1px rgba(46, 155, 230, 0.08);
}
.partner-logos-box img {
    display: block;
    width: 100%;
    max-width: 100%;
    height: auto;
    margin: 0 auto;
    border-radius: 8px;
}
.card h2 {
    position: relative;
    padding-left: 14px;
    margin-bottom: 12px;
}
.card h2::before {
    content: "";
    position: absolute;
    left: 0;
    top: 4px;
    bottom: 4px;
    width: 5px;
    border-radius: 6px;
    background: linear-gradient(180deg, #2e9be6, #0b3d75);
}
</style>

<section class="card">
    <h2>Tentang Kerja Sama Politeknik Akbara</h2>
    <p style="line-height: 1.75; margin-bottom: 0;">
        Politeknik Akbara Surakarta membuka kemitraan strategis dengan instansi pemerintah, rumah sakit,
        PMI, perguruan tinggi dalam maupun luar negeri, serta dunia usaha dan dunia industri (DUDI)
        untuk mendukung Tridharma Perguruan Tinggi pada tiga program studi:
        <strong>D3 Teknologi Bank Darah</strong>,
        <strong>D4 Manajemen Penanggulangan Bencana</strong>, dan
        <strong>D4 Bisnis Digital</strong>.
    </p>
</section>

<section class="card">
    <h2>Alur Pengajuan MoU / MoA / IA</h2>
    <ol class="profil-steps">
        <li><strong>Penjajakan &amp; Surat Permohonan:</strong> Mitra atau unit prodi menyampaikan maksud kerja sama kepada Unit Kerja Sama Politeknik Akbara.</li>
        <li><strong>Penyusunan Draft:</strong> Pembahasan ruang lingkup kerja sama dalam bentuk <em>Memorandum of Understanding</em> (MoU), <em>Memorandum of Agreement</em> (MoA), atau <em>Implementation Arrangement</em> (IA).</li>
        <li><strong>Review &amp; Penandatanganan:</strong> Peninjauan oleh pimpinan institusi dan penandatanganan kedua belah pihak.</li>
        <li><strong>Arsip Digital &amp; Monitoring:</strong> Dokumen yang telah sah diunggah ke sistem <strong>Akbara Kerja Sama</strong> dan dimonitor tindak lanjut kegiatannya secara berkala.</li>
    </ol>
    <div class="actions" style="margin-top: 22px;">
        <a href="<?= BASE_URL ?>/index.php" class="btn">Lihat Dokumen Terpublikasi</a>
        
    </div>
</section>

<section class="card">
    <h2>Mitra Strategis Kami</h2>
    <p class="muted" style="margin-top: 0;">
        Beberapa perguruan tinggi, Palang Merah Indonesia (PMI), rumah sakit, dan instansi yang telah menjalin kerja sama dengan Politeknik Akbara Surakarta:
    </p>
    <div class="partner-logos-box">
        <img src="<?= BASE_URL ?>/assets/logo-kerjasama.webp" alt="Logo Mitra Kerja Sama Politeknik Akbara Surakarta" loading="lazy">
    </div>
</section>

<?php page_footer(); ?>