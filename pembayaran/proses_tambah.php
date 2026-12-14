<?php
/**
 * Fast Wash - Entry Point Catat Pembayaran
 * Rute: POST /pembayaran/proses_tambah
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

pembayaran_controller_tambah($pdo);
