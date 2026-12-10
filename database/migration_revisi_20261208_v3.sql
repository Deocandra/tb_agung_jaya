-- =====================================================================
-- Migrasi Revisi v3 - TB. Agung Jaya
-- Menambahkan pilihan bank BRI, BNI, Mandiri (kosong untuk diisi admin)
-- serta mempertahankan data BCA yang sudah ada (aman untuk data lama).
-- =====================================================================

ALTER TABLE rekening_bank
    MODIFY COLUMN nomor_rekening VARCHAR(50) NOT NULL DEFAULT '',
    MODIFY COLUMN atas_nama VARCHAR(120) NOT NULL DEFAULT '';

-- Pastikan BCA awal ada jika belum pernah di-seed (tidak menimpa jika sudah ada)
INSERT INTO rekening_bank (nama_bank, nomor_rekening, atas_nama, keterangan, aktif, urutan)
SELECT 'BCA', '1987081122', 'TB. Agung Jaya', 'Rekening BCA toko - harap periksa/sesuaikan melalui Pengaturan Admin.', 1, 1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM rekening_bank WHERE UPPER(nama_bank) = 'BCA'
);

-- Tambahkan BRI, BNI, dan Mandiri dengan nomor rekening & pemilik kosong (nonaktif hingga diisi admin)
INSERT INTO rekening_bank (nama_bank, nomor_rekening, atas_nama, keterangan, aktif, urutan)
SELECT 'BRI', '', '', 'Nomor rekening belum diisi. Isi dan aktifkan melalui Pengaturan Admin.', 0, 2
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM rekening_bank WHERE UPPER(nama_bank) = 'BRI'
);

INSERT INTO rekening_bank (nama_bank, nomor_rekening, atas_nama, keterangan, aktif, urutan)
SELECT 'BNI', '', '', 'Nomor rekening belum diisi. Isi dan aktifkan melalui Pengaturan Admin.', 0, 3
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM rekening_bank WHERE UPPER(nama_bank) = 'BNI'
);

INSERT INTO rekening_bank (nama_bank, nomor_rekening, atas_nama, keterangan, aktif, urutan)
SELECT 'Mandiri', '', '', 'Nomor rekening belum diisi. Isi dan aktifkan melalui Pengaturan Admin.', 0, 4
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM rekening_bank WHERE UPPER(nama_bank) = 'MANDIRI'
);
