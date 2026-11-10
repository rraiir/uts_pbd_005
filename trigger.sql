USE uts_pbd_005;

-- ====================================================================
-- 1. FUNCTION: fn_hitung_harga_jual
-- Menghitung harga jual: modal + (modal * persen_margin_aktif / 100)
-- ====================================================================
DELIMITER $$

DROP FUNCTION IF EXISTS fn_hitung_harga_jual$$
CREATE FUNCTION fn_hitung_harga_jual(p_idbarang INT)
RETURNS INT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_harga_modal INT DEFAULT 0;
    DECLARE v_persen_margin DOUBLE DEFAULT 0;
    DECLARE v_harga_jual INT DEFAULT 0;

    -- ambil harga modal barang
    SELECT harga INTO v_harga_modal
    FROM barang
    WHERE idbarang = p_idbarang;

    -- ambil margin yang statusnya aktif (1)
    SELECT persen INTO v_persen_margin
    FROM margin_penjualan
    WHERE status = 1
    ORDER BY updated_at DESC
    LIMIT 1;

    IF v_persen_margin IS NULL THEN
        SET v_persen_margin = 0;
    END IF;

    SET v_harga_jual = v_harga_modal + ROUND(v_harga_modal * (v_persen_margin / 100));

    RETURN v_harga_jual;
END$$

DELIMITER ;


-- ====================================================================
-- 2. FUNCTION: fn_hitung_total_transaksi
-- Menghitung total: subtotal + PPN
-- ====================================================================
DELIMITER $$

DROP FUNCTION IF EXISTS fn_hitung_total_transaksi$$
CREATE FUNCTION fn_hitung_total_transaksi(p_subtotal INT, p_persen_ppn INT)
RETURNS INT
DETERMINISTIC
NO SQL
BEGIN
    DECLARE v_ppn INT DEFAULT 0;
    DECLARE v_total INT DEFAULT 0;

    SET v_ppn = ROUND(p_subtotal * (p_persen_ppn / 100));
    SET v_total = p_subtotal + v_ppn;

    RETURN v_total;
END$$

DELIMITER ;


-- ====================================================================
-- 3. FUNCTION: fn_hitung_subtotal
-- Menghitung subtotal: jumlah * harga_satuan (di detail pengadaan & penerimaan)
-- ====================================================================
DELIMITER $$

DROP FUNCTION IF EXISTS fn_hitung_subtotal$$
CREATE FUNCTION fn_hitung_subtotal(p_jumlah INT, p_harga_satuan INT)
RETURNS INT
DETERMINISTIC
NO SQL
BEGIN
    RETURN p_jumlah * p_harga_satuan;
END$$

DELIMITER ;


-- ====================================================================
-- 3. TRIGGER: trg_after_insert_detail_penerimaan
-- Satu-satunya yang mencatat mutasi Masuk ('M') ke kartu_stok & update harga beli
-- ====================================================================
DELIMITER $$

DROP TRIGGER IF EXISTS trg_after_insert_detail_penerimaan$$
CREATE TRIGGER trg_after_insert_detail_penerimaan
AFTER INSERT ON detail_penerimaan
FOR EACH ROW
BEGIN
    DECLARE v_stok_terakhir INT DEFAULT 0;
    DECLARE v_stok_baru INT DEFAULT 0;

    -- ambil saldo stok fisik terakhir dari kartu_stok
    SELECT COALESCE(stok, 0) INTO v_stok_terakhir
    FROM kartu_stok
    WHERE idbarang = NEW.barang_idbarang
    ORDER BY idkartu_stok DESC
    LIMIT 1;

    IF v_stok_terakhir IS NULL THEN
        SET v_stok_terakhir = 0;
    END IF;

    SET v_stok_baru = v_stok_terakhir + NEW.jumlah_terima;

    -- otomatis catat mutasi Masuk ('M') ke kartu_stok
    INSERT INTO kartu_stok (
        jenis_transaksi, masuk, keluar, stok, idtransaksi, idbarang, created_at
    ) VALUES (
        'M', NEW.jumlah_terima, 0, v_stok_baru, NEW.idpenerimaan, NEW.barang_idbarang, CURRENT_TIMESTAMP
    );

    -- otomatis update harga beli terbaru di master barang
    UPDATE barang
    SET harga = NEW.harga_satuan_terima
    WHERE idbarang = NEW.barang_idbarang;
END$$

DELIMITER ;


-- ====================================================================
-- 4. TRIGGER: trg_after_insert_detail_penjualan
-- Satu-satunya yang mencatat mutasi Keluar ('K') ke kartu_stok pas kasir jualan
-- ====================================================================
DELIMITER $$

DROP TRIGGER IF EXISTS trg_after_insert_detail_penjualan$$
CREATE TRIGGER trg_after_insert_detail_penjualan
AFTER INSERT ON detail_penjualan
FOR EACH ROW
BEGIN
    DECLARE v_stok_terakhir INT DEFAULT 0;
    DECLARE v_stok_baru INT DEFAULT 0;

    -- ambil saldo stok fisik terakhir dari kartu_stok
    SELECT COALESCE(stok, 0) INTO v_stok_terakhir
    FROM kartu_stok
    WHERE idbarang = NEW.idbarang
    ORDER BY idkartu_stok DESC
    LIMIT 1;

    IF v_stok_terakhir IS NULL THEN
        SET v_stok_terakhir = 0;
    END IF;

    SET v_stok_baru = v_stok_terakhir - NEW.jumlah;

    -- otomatis catat mutasi Keluar ('K') ke kartu_stok
    INSERT INTO kartu_stok (
        jenis_transaksi, masuk, keluar, stok, idtransaksi, idbarang, created_at
    ) VALUES (
        'K', 0, NEW.jumlah, v_stok_baru, NEW.penjualan_idpenjualan, NEW.idbarang, CURRENT_TIMESTAMP
    );
END$$

DELIMITER ;


-- ====================================================================
-- 5. STORED PROCEDURE: sp_buat_penjualan
-- Membuat nota transaksi penjualan baru (Header) sesuai relasi Many-to-Many
-- ====================================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_buat_penjualan$$
CREATE PROCEDURE sp_buat_penjualan(
    IN p_iduser INT,
    OUT p_idpenjualan_baru INT
)
BEGIN
    DECLARE v_idmargin INT DEFAULT 1;

    -- ambil ID margin yang sedang aktif
    SELECT idmargin_penjualan INTO v_idmargin
    FROM margin_penjualan
    WHERE status = 1
    ORDER BY updated_at DESC
    LIMIT 1;

    IF v_idmargin IS NULL THEN
        SET v_idmargin = 1;
    END IF;

    -- buat header nota penjualan baru (nilai awal 0)
    INSERT INTO penjualan (subtotal_nilai, ppn, total_nilai, iduser, idmargin_penjualan, created_at)
    VALUES (0, 0, 0, p_iduser, v_idmargin, CURRENT_TIMESTAMP);

    SET p_idpenjualan_baru = LAST_INSERT_ID();
END$$

DELIMITER ;


-- ====================================================================
-- 6. STORED PROCEDURE: sp_tambah_item_penjualan
-- Menambahkan satu item barang ke nota penjualan:
-- - Validasi ketersediaan stok
-- - Ambil harga jual lewat fn_hitung_harga_jual
-- - Insert ke detail_penjualan (Trigger otomatis motong kartu_stok!)
-- - Update subtotal, ppn, dan total di header penjualan
-- ====================================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_tambah_item_penjualan$$
CREATE PROCEDURE sp_tambah_item_penjualan(
    IN p_idpenjualan INT,
    IN p_idbarang INT,
    IN p_jumlah INT,
    OUT p_status VARCHAR(100)
)
BEGIN
    DECLARE v_stok_tersedia INT DEFAULT 0;
    DECLARE v_harga_jual INT DEFAULT 0;
    DECLARE v_subtotal INT DEFAULT 0;
    DECLARE v_total_subtotal INT DEFAULT 0;
    DECLARE v_ppn INT DEFAULT 0;
    DECLARE v_total_akhir INT DEFAULT 0;

    -- 1. Validasi cek ketersediaan stok di kartu stok
    SELECT COALESCE(stok, 0) INTO v_stok_tersedia
    FROM kartu_stok
    WHERE idbarang = p_idbarang
    ORDER BY idkartu_stok DESC
    LIMIT 1;

    IF v_stok_tersedia < p_jumlah THEN
        SET p_status = 'GAGAL: Stok barang tidak mencukupi!';
    ELSE
        -- 2. Ambil harga jual kasir via Function & hitung subtotal
        SET v_harga_jual = fn_hitung_harga_jual(p_idbarang);
        SET v_subtotal   = fn_hitung_subtotal(p_jumlah, v_harga_jual);

        -- 3. Masukkan item ke detail_penjualan
        -- (TRIGGER trg_after_insert_detail_penjualan otomatis jalan motong kartu_stok!)
        INSERT INTO detail_penjualan (harga_satuan, jumlah, subtotal, penjualan_idpenjualan, idbarang)
        VALUES (v_harga_jual, p_jumlah, v_subtotal, p_idpenjualan, p_idbarang);

        -- 4. Hitung ulang total nota penjualan dari seluruh detail
        SELECT COALESCE(SUM(subtotal), 0) INTO v_total_subtotal
        FROM detail_penjualan
        WHERE penjualan_idpenjualan = p_idpenjualan;

        SET v_ppn         = ROUND(v_total_subtotal * 0.11);
        SET v_total_akhir = fn_hitung_total_transaksi(v_total_subtotal, 11);

        -- 5. Update header penjualan
        UPDATE penjualan
        SET subtotal_nilai = v_total_subtotal,
            ppn            = v_ppn,
            total_nilai    = v_total_akhir
        WHERE idpenjualan  = p_idpenjualan;

        SET p_status = 'BERHASIL';
    END IF;
END$$

DELIMITER ;
