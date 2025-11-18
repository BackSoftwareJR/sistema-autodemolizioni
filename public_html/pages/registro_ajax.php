<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/registro_pdf_functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'get_settimane':
            $settimane = getSettimaneDisponibili();
            echo json_encode(['success' => true, 'settimane' => $settimane]);
            break;
            
        case 'genera_carico_pdf':
            $settimanaSelezionata = $_POST['settimana'] ?? null;
            
            if ($settimanaSelezionata) {
                $periodo = calcolaPeriodoSettimana($settimanaSelezionata);
                $result = generaPDFCarico($periodo['data_inizio'], $periodo['data_fine']);
            } else {
                $result = generaPDFCarico();
            }
            
            if ($result['success']) {
                // Invia il PDF come download
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
                header('Content-Length: ' . strlen($result['pdf']));
                echo $result['pdf'];
                exit;
            } else {
                echo json_encode(['success' => false, 'message' => $result['message']]);
            }
            break;
            
        case 'genera_scarico_pdf':
            $settimanaSelezionata = $_POST['settimana'] ?? null;
            
            if ($settimanaSelezionata) {
                $periodo = calcolaPeriodoSettimana($settimanaSelezionata);
                $result = generaPDFScarico($periodo['data_inizio'], $periodo['data_fine']);
            } else {
                $result = generaPDFScarico();
            }
            
            if ($result['success']) {
                // Invia il PDF come download
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
                header('Content-Length: ' . strlen($result['pdf']));
                echo $result['pdf'];
                exit;
            } else {
                echo json_encode(['success' => false, 'message' => $result['message']]);
            }
            break;
            
        case 'get_statistiche':
            $settimanaSelezionata = $_POST['settimana'] ?? null;
            
            if ($settimanaSelezionata) {
                $periodo = calcolaPeriodoSettimana($settimanaSelezionata);
            } else {
                $periodo = calcolaPeriodoAutomatico();
            }
            
            // Statistiche carico (veicoli bonificati)
            $sqlCarico = "SELECT COUNT(*) as count, SUM(peso) as peso 
                         FROM veicoli 
                         WHERE data_bonifica BETWEEN ? AND ? AND stato = 'bonificato'";
            $statsCarico = db_get_row($sqlCarico, [$periodo['data_inizio'], $periodo['data_fine']]);
            
            // Statistiche scarico (movimenti serbatoi)
            $sqlScarico = "SELECT COUNT(*) as count, SUM(quantita) as peso 
                          FROM movimenti_serbatoi 
                          WHERE tipo = 'scarico' AND DATE(data_movimento) BETWEEN ? AND ?";
            $statsScarico = db_get_row($sqlScarico, [$periodo['data_inizio'], $periodo['data_fine']]);
            
            echo json_encode([
                'success' => true,
                'periodo' => $periodo,
                'statistiche' => [
                    'carico' => [
                        'count' => $statsCarico['count'] ?? 0,
                        'peso' => $statsCarico['peso'] ?? 0
                    ],
                    'scarico' => [
                        'count' => $statsScarico['count'] ?? 0,
                        'peso' => $statsScarico['peso'] ?? 0
                    ]
                ]
            ]);
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Azione non riconosciuta']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Metodo non consentito']);
}
?> 