<?php
/**
 * Fast Wash - Entry Point Modul Dasbor (Pemilik & Karyawan)
 * Rute: GET /dashboard
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/partials.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

dashboard_controller_index($pdo);
