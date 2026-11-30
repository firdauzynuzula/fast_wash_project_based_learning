<?php
/**
 * Fast Wash - Entry Point Modul Log Aktivitas (Audit Trail)
 * Rute: GET /log-activity
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

log_activity_controller_index($pdo);
