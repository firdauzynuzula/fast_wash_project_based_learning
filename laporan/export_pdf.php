<?php
/**
 * Fast Wash - Entry Point Ekspor PDF Laporan Keuangan
 * Rute: GET /laporan/export_pdf
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

laporan_controller_export_pdf($pdo);
