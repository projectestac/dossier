<?php

/**
 * Monitoring of Dossier: checks the connection to the global database and that the uploads directory is writable.
 *
 * Answers "OK" with HTTP 200 when everything works, and the list of errors with HTTP 500 otherwise. If the database
 * is down, WordPress stops while loading the network and answers its own error page, also with HTTP 500.
 */

// Loads WordPress without the plugins and themes
const SHORTINIT = true;
require_once __DIR__ . '/wp-load.php';

global $wpdb;

$errors = [];

// Check the connection to the global database
$wpdb->suppress_errors(true);
if (!$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->base_prefix}site")) {
    $errors[] = 'ERROR: No es pot connectar a la base de dades';
}

// Check the access to the uploaded files (mount point of wp-content/uploads)
if (!is_writable(WP_CONTENT_DIR . '/uploads')) {
    $errors[] = 'ERROR: No es pot escriure al sistema de fitxers. Reviseu el punt de muntatge de wp-content/uploads';
}

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');

if (!empty($errors)) {
    http_response_code(500);
    echo implode("\n", $errors);
    exit;
}

echo 'OK';
