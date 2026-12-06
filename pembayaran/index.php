<?php
/**
 * Fast Wash - Entry Point Modul Pembayaran
 * Rute: GET /pembayaran
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

pembayaran_controller_index($pdo);
