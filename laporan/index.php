<?php
/**
 * Fast Wash - Entry Point Modul Laporan
 * Rute: GET /laporan
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

laporan_controller_index($pdo);
