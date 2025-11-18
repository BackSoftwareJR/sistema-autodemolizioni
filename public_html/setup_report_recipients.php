<?php
/**
 * Setup Report Recipients - Auto Demolition Management System
 * 
 * Script per configurare i destinatari dei report presenze
 */

require_once 'includes/config.php';
require_once 'includes/db.php';

echo "Configurazione destinatari report presenze...\n";

// Inserisci destinatari di default
$defaultRecipients = [
    [
        'email' => 'backsoftware.crm@gmail.com',
        'nome' => 'Admin',
        'tipo_report' => 'tutti',
        'attivo' => 1
    ],
    [
        'email' => 'jrovera05@gmail.com',
        'nome' => 'Segretaria',
        'tipo_report' => 'tutti',
        'attivo' => 1
    ]
];

foreach ($defaultRecipients as $recipient) {
    // Controlla se esiste già
    $existing = db_get_row(
        "SELECT id FROM destinatari_report WHERE email = ?",
        [$recipient['email']]
    );
    
    if (!$existing) {
        $insertId = db_insert('destinatari_report', $recipient);
        if ($insertId) {
            echo "✓ Aggiunto destinatario: {$recipient['email']}\n";
        } else {
            echo "✗ Errore aggiunta destinatario: {$recipient['email']}\n";
        }
    } else {
        echo "- Destinatario già esistente: {$recipient['email']}\n";
    }
}

echo "\nConfigurazione completata!\n";
echo "I report presenze verranno inviati ai destinatari configurati.\n";
echo "Per modificare i destinatari, usa la dashboard admin o modifica direttamente la tabella 'destinatari_report'.\n";
?> 