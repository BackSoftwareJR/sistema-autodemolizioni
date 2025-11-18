<?php
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    echo "mPDF caricata!";
} else {
    echo "mPDF NON trovata!";
}