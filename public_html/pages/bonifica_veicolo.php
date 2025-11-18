<?php
/**
 * Script per la bonifica dei veicoli
 * Aggiorna automaticamente il serbatoio e il registro di carico/scarico
 */

require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Initialize application
init_app();

// Verifica autorizzazione
if (!isset($_SESSION['user_id'])) {
    die('Accesso non autorizzato');
}

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'bonifica_veicolo':
            $response = bonificaVeicolo();
            break;
            
        case 'get_veicoli_da_bonificare':
            $response = getVeicoliDaBonificare();
            break;
            
        case 'get_statistiche_serbatoio':
            $response = getStatisticheSerbatoio();
            break;
            
        default:
            $response = ['success' => false, 'message' => 'Azione non valida'];
    }
}

header('Content-Type: application/json');
echo json_encode($response);

/**
 * Bonifica un veicolo specifico
 */
function bonificaVeicolo() {
    $veicoloId = (int)($_POST['veicolo_id'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    $operatoreId = $_SESSION['user_id'];
    
    if (!$veicoloId) {
        return ['success' => false, 'message' => 'ID veicolo non valido'];
    }
    
    // Verifica che il veicolo esista e non sia già bonificato
    $veicolo = db_get_row("SELECT * FROM veicoli WHERE id = ?", [$veicoloId]);
    if (!$veicolo) {
        return ['success' => false, 'message' => 'Veicolo non trovato'];
    }
    
    if ($veicolo['stato'] === 'bonificato') {
        return ['success' => false, 'message' => 'Veicolo già bonificato'];
    }
    
    // Inizia transazione
    db_query("START TRANSACTION");
    
    try {
        // Aggiorna lo stato del veicolo a 'bonificato'
        $result = db_update('veicoli', [
            'stato' => 'bonificato',
            'note' => $note ? $veicolo['note'] . "\n" . date('Y-m-d H:i:s') . " - Bonificato da " . $_SESSION['nome'] . ": " . $note : $veicolo['note']
        ], 'id = ?', [$veicoloId]);
        
        if (!$result) {
            throw new Exception('Errore durante l\'aggiornamento del veicolo');
        }
        
        // Il trigger tr_veicoli_update_serbatoio si occuperà automaticamente di:
        // 1. Aggiornare il livello del serbatoio "Auto ancora da bonificare"
        // 2. Registrare il movimento nel serbatoio
        // 3. Registrare il movimento nel registro di carico/scarico
        
        // Commit transazione
        db_query("COMMIT");
        
        return [
            'success' => true,
            'message' => 'Veicolo bonificato con successo',
            'veicolo' => [
                'id' => $veicoloId,
                'targa' => $veicolo['targa'],
                'peso' => $veicolo['peso']
            ]
        ];
        
    } catch (Exception $e) {
        // Rollback transazione
        db_query("ROLLBACK");
        return ['success' => false, 'message' => 'Errore durante la bonifica: ' . $e->getMessage()];
    }
}

/**
 * Ottiene la lista dei veicoli da bonificare
 */
function getVeicoliDaBonificare() {
    $page = (int)($_POST['page'] ?? 1);
    $limit = (int)($_POST['limit'] ?? 20);
    $offset = ($page - 1) * $limit;
    
    $veicoli = db_get_rows("
        SELECT 
            v.*,
            CONCAT(u.nome, ' ', u.cognome) as operatore_registrazione
        FROM veicoli v
        LEFT JOIN utenti u ON v.creato_da = u.id
        WHERE v.stato != 'bonificato'
        AND v.peso > 0
        ORDER BY v.data_consegna DESC, v.targa
        LIMIT ? OFFSET ?
    ", [$limit, $offset]);
    
    $total = db_get_row("
        SELECT COUNT(*) as count
        FROM veicoli 
        WHERE stato != 'bonificato'
        AND peso > 0
    ");
    
    return [
        'success' => true,
        'veicoli' => $veicoli ?: [],
        'total' => $total['count'] ?? 0,
        'page' => $page,
        'limit' => $limit
    ];
}

/**
 * Ottiene le statistiche del serbatoio "Auto ancora da bonificare"
 */
function getStatisticheSerbatoio() {
    // Statistiche del serbatoio
    $serbatoio = db_get_row("
        SELECT 
            s.*,
            CONCAT(u.nome, ' ', u.cognome) as operatore_nome
        FROM serbatoi s
        LEFT JOIN utenti u ON s.operatore_id = u.id
        WHERE s.nome = 'Auto ancora da bonificare'
    ");
    
    if (!$serbatoio) {
        return ['success' => false, 'message' => 'Serbatoio "Auto ancora da bonificare" non trovato'];
    }
    
    // Statistiche veicoli
    $statsVeicoli = db_get_row("
        SELECT 
            COUNT(*) as totale_veicoli,
            SUM(peso) as peso_totale_kg,
            ROUND(SUM(peso) / 1000, 2) as peso_totale_tonnellate,
            ROUND(AVG(peso), 2) as peso_medio_kg,
            COUNT(CASE WHEN stato = 'registrato' THEN 1 END) as in_attesa,
            COUNT(CASE WHEN stato = 'verificato' THEN 1 END) as verificati,
            COUNT(CASE WHEN stato = 'rifiutato' THEN 1 END) as rifiutati
        FROM veicoli 
        WHERE stato != 'bonificato'
        AND peso > 0
    ");
    
    // Movimenti recenti
    $movimentiRecenti = db_get_rows("
        SELECT 
            ms.*,
            v.targa,
            v.marca,
            v.modello,
            CONCAT(u.nome, ' ', u.cognome) as operatore_nome
        FROM movimenti_serbatoi ms
        JOIN veicoli v ON ms.veicolo_id = v.id
        LEFT JOIN utenti u ON ms.operatore_id = u.id
        WHERE ms.serbatoio_id = ?
        ORDER BY ms.data_movimento DESC, ms.data_creazione DESC
        LIMIT 10
    ", [$serbatoio['id']]);
    
    return [
        'success' => true,
        'serbatoio' => $serbatoio,
        'statistiche_veicoli' => $statsVeicoli,
        'movimenti_recenti' => $movimentiRecenti ?: []
    ];
}
?> 