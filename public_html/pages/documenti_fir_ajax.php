<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

// Verifica autenticazione
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Non autorizzato']);
    exit;
}

// Verifica permessi
if (!in_array($_SESSION['ruolo'], ['admin', 'segreteria', 'operatore'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Accesso negato']);
    exit;
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'getFirDocuments':
        getFirDocuments();
        break;
    case 'getFirDocument':
        getFirDocument();
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Azione non valida']);
        break;
}

function getFirDocuments() {
    $tipo = $_POST['tipo'] ?? '';
    $data = $_POST['data'] ?? '';
    $numero = $_POST['numero'] ?? '';
    
    $whereConditions = [];
    $params = [];
    
    if (!empty($tipo)) {
        $whereConditions[] = "df.tipo_fir = ?";
        $params[] = $tipo;
    }
    
    if (!empty($data)) {
        $whereConditions[] = "df.data_fir = ?";
        $params[] = $data;
    }
    
    if (!empty($numero)) {
        $whereConditions[] = "df.numero_fir LIKE ?";
        $params[] = "%$numero%";
    }
    
    $whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    $query = "
        SELECT 
            df.*,
            CONCAT(u.nome, ' ', u.cognome) as operatore_nome,
            CASE 
                WHEN df.movimento_serbatoi_id IS NOT NULL THEN 
                    CONCAT('Serbatoio - ', s.nome, ' (', DATE_FORMAT(ms.data_movimento, '%d/%m/%Y'), ')')
                WHEN df.movimento_rifiuti_id IS NOT NULL THEN 
                    CONCAT('Rifiuti - ', DATE_FORMAT(mr.data_movimento, '%d/%m/%Y'))
                ELSE 'N/A'
            END as movimento_info
        FROM documenti_fir df
        LEFT JOIN utenti u ON df.operatore_id = u.id
        LEFT JOIN movimenti_serbatoi ms ON df.movimento_serbatoi_id = ms.id
        LEFT JOIN serbatoi s ON ms.serbatoio_id = s.id
        LEFT JOIN movimenti_rifiuti mr ON df.movimento_rifiuti_id = mr.id
        $whereClause
        ORDER BY df.data_creazione DESC
    ";
    
    $documents = db_get_rows($query, $params);
    
    echo json_encode([
        'success' => true,
        'documents' => $documents
    ]);
}

function getFirDocument() {
    $docId = (int)($_POST['id'] ?? 0);
    
    if (!$docId) {
        echo json_encode(['success' => false, 'message' => 'ID documento non valido']);
        return;
    }
    
    $document = db_get_row("
        SELECT 
            df.*,
            CONCAT(u.nome, ' ', u.cognome) as operatore_nome
        FROM documenti_fir df
        LEFT JOIN utenti u ON df.operatore_id = u.id
        WHERE df.id = ?
    ", [$docId]);
    
    if (!$document) {
        echo json_encode(['success' => false, 'message' => 'Documento non trovato']);
        return;
    }
    
    echo json_encode([
        'success' => true,
        'document' => $document
    ]);
}
?> 