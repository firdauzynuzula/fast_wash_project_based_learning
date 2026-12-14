<?php
/**
 * Fast Wash - Entry Point Void Transaksi Pembayaran
 * Rute: POST /pembayaran/proses_void (khusus pemilik)
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

pembayaran_controller_void($pdo);
