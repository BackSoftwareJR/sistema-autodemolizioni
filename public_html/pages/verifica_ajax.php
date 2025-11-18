<?php
/**
 * Gestione AJAX per le verifiche dei veicoli
 */

// Include configurazione
require_once '../includes/config.php';
require_once '../includes/db.php';

// Verifica che la richiesta sia AJAX
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
    die('Accesso diretto non permesso');
}

// Verifica che sia stata specificata un'azione
if (!isset($_POST['action'])) {
    die(json_encode(['success' => false, 'message' => 'Azione non specificata']));
}

// Gestione delle azioni
switch ($_POST['action']) {
    case 'verifica_veicolo':
        // Verifica che sia stato fornito l'ID del veicolo
        if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
            die(json_encode(['success' => false, 'message' => 'ID veicolo non valido']));
        }
        
        $veicolo_id = (int)$_POST['id'];
        
        // Aggiorna lo stato del veicolo
        $stmt = $conn->prepare("UPDATE veicoli SET stato = 'verificato' WHERE id = ?");
        $stmt->bind_param("i", $veicolo_id);
        
        if ($stmt->execute()) {
            // Log dell'azione
            $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
            $stmt = $conn->prepare("INSERT INTO log_azioni (utente_id, azione, dettagli) VALUES (?, 'verifica_veicolo', ?)");
            $dettagli = "Veicolo ID: " . $veicolo_id . " verificato";
            $stmt->bind_param("is", $user_id, $dettagli);
            $stmt->execute();
            
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Errore durante l\'aggiornamento']);
        }
        break;
        
    case 'rifiuta_veicolo':
        // Verifica che sia stato fornito l'ID del veicolo
        if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
            die(json_encode(['success' => false, 'message' => 'ID veicolo non valido']));
        }
        
        $veicolo_id = (int)$_POST['id'];
        $motivo = isset($_POST['motivo']) ? $_POST['motivo'] : '';
        
        // Aggiorna lo stato del veicolo
        $stmt = $conn->prepare("UPDATE veicoli SET stato = 'rifiutato', note = ? WHERE id = ?");
        $stmt->bind_param("si", $motivo, $veicolo_id);
        
        if ($stmt->execute()) {
            // Log dell'azione
            $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
            $stmt = $conn->prepare("INSERT INTO log_azioni (utente_id, azione, dettagli) VALUES (?, 'rifiuta_veicolo', ?)");
            $dettagli = "Veicolo ID: " . $veicolo_id . " rifiutato. Motivo: " . $motivo;
            $stmt->bind_param("is", $user_id, $dettagli);
            $stmt->execute();
            
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Errore durante l\'aggiornamento']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Azione non riconosciuta']);
        break;
}
?> 