<?php
require_once 'config.php';
require_once 'db.php';

/**
 * Calcola il periodo automatico per la generazione PDF
 */
function calcolaPeriodoAutomatico($tipo_registro) {
    // Trova l'ultima generazione per questo tipo di registro
    $ultimaGenerazione = db_get_row("
        SELECT data_fine, numero_progressivo, anno 
        FROM registro_pdf_generazioni 
        WHERE tipo_registro = ? 
        ORDER BY data_generazione DESC 
        LIMIT 1
    ", [$tipo_registro], 's');
    
    if ($ultimaGenerazione) {
        // Inizia dal giorno successivo all'ultima generazione
        $dataInizio = date('Y-m-d', strtotime($ultimaGenerazione['data_fine'] . ' +1 day'));
    } else {
        // Prima generazione: inizia dal 1° gennaio dell'anno corrente
        $dataInizio = date('Y-01-01');
    }
    
    // Calcola la domenica precedente alla data corrente
    $oggi = new DateTime();
    $domenicaPrecedente = clone $oggi;
    $domenicaPrecedente->modify('last sunday');
    $dataFine = $domenicaPrecedente->format('Y-m-d');
    
    // Se la data di inizio è successiva alla domenica precedente, usa la domenica precedente
    if (strtotime($dataInizio) > strtotime($dataFine)) {
        $dataInizio = $dataFine;
    }
    
    return [
        'data_inizio' => $dataInizio,
        'data_fine' => $dataFine,
        'numero_progressivo' => $ultimaGenerazione ? $ultimaGenerazione['numero_progressivo'] + 1 : 1,
        'anno' => date('Y')
    ];
}

/**
 * Calcola il periodo per una settimana specifica
 */
function calcolaPeriodoSettimana($tipo_registro, $dataInizio, $dataFine) {
    // Verifica se esiste già una generazione per questa settimana
    $generazioneEsistente = db_get_row("
        SELECT numero_progressivo, anno 
        FROM registro_pdf_generazioni 
        WHERE tipo_registro = ? 
        AND data_inizio = ? AND data_fine = ?
        ORDER BY data_generazione DESC 
        LIMIT 1
    ", [$tipo_registro, $dataInizio, $dataFine], 'sss');
    
    if ($generazioneEsistente) {
        // Usa il progressivo esistente per mantenere la continuità
        return [
            'data_inizio' => $dataInizio,
            'data_fine' => $dataFine,
            'numero_progressivo' => $generazioneEsistente['numero_progressivo'],
            'anno' => $generazioneEsistente['anno'],
            'esistente' => true
        ];
    } else {
        // Nuova generazione: calcola il prossimo progressivo
        $anno = date('Y', strtotime($dataInizio));
        $numeroProgressivo = getProssimoProgressivo($anno);
        
        return [
            'data_inizio' => $dataInizio,
            'data_fine' => $dataFine,
            'numero_progressivo' => $numeroProgressivo,
            'anno' => $anno,
            'esistente' => false
        ];
    }
}

/**
 * Ottiene il prossimo numero progressivo annuale
 */
function getProssimoProgressivo($anno) {
    $ultimoProgressivo = db_get_value("
        SELECT MAX(numero_progressivo) 
        FROM registro_pdf_generazioni 
        WHERE anno = ?
    ", [$anno], 'i');
    
    return ($ultimoProgressivo ?? 0) + 1;
}

/**
 * Formatta il numero progressivo con zeri iniziali
 */
function formattaProgressivo($numero, $anno) {
    return sprintf("%04d/%d", $numero, $anno);
}

/**
 * Ottiene i movimenti per il periodo specificato
 */
function getMovimentiPeriodo($tipo_movimento, $dataInizio, $dataFine) {
    // Debug: log dei parametri
    error_log("DEBUG getMovimentiPeriodo: tipo_movimento=$tipo_movimento, dataInizio=$dataInizio, dataFine=$dataFine");
    
    // Debug: verifica se esistono movimenti nella tabella
            $countQuery = "SELECT COUNT(*) as total FROM movimenti_rifiuti WHERE tipo_movimento = ? AND (peso_da_verificare = 0 OR peso_da_verificare IS NULL)";
    $totalCount = db_get_value($countQuery, [$tipo_movimento], 's');
    error_log("DEBUG getMovimentiPeriodo: totale movimenti $tipo_movimento = $totalCount");
    
    // Debug: verifica movimenti nel periodo
            $periodCountQuery = "SELECT COUNT(*) as total FROM movimenti_rifiuti WHERE tipo_movimento = ? AND data_movimento BETWEEN ? AND ? AND (peso_da_verificare = 0 OR peso_da_verificare IS NULL)";
    $periodCount = db_get_value($periodCountQuery, [$tipo_movimento, $dataInizio, $dataFine], 'sss');
    error_log("DEBUG getMovimentiPeriodo: movimenti nel periodo = $periodCount");
    
    $query = "
        SELECT 
            mr.*,
            cer.codice_cer,
            cer.descrizione as descrizione_cer,
            cer.categoria as categoria_cer,
            cer.unita_misura,
            v.targa,
            v.marca,
            v.modello,
            v.stato as stato_veicolo,
            u.nome as operatore_nome,
            u.cognome as operatore_cognome,
            u.id as operatore_id
        FROM movimenti_rifiuti mr
        JOIN codici_cer cer ON mr.codice_cer_id = cer.id
        LEFT JOIN veicoli v ON mr.veicolo_id = v.id
        LEFT JOIN utenti u ON mr.operatore_id = u.id
        WHERE mr.tipo_movimento = ?
        AND mr.data_movimento BETWEEN ? AND ?
        AND (mr.peso_da_verificare = 0 OR mr.peso_da_verificare IS NULL)
        ORDER BY mr.data_movimento ASC, mr.id ASC
    ";
    
    $result = db_get_rows($query, [$tipo_movimento, $dataInizio, $dataFine], 'sss');
    
    // Debug: log del risultato
    error_log("DEBUG getMovimentiPeriodo: trovati " . count($result ?: []) . " movimenti");
    if ($result && count($result) > 0) {
        error_log("DEBUG getMovimentiPeriodo: primo movimento - " . json_encode($result[0]));
    }
    
    return $result;
}

/**
 * Ottiene i movimenti per il periodo specificato con tutti i campi ministeriali
 */
function getMovimentiPeriodoMinisterial($tipo_movimento, $dataInizio, $dataFine) {
    return db_get_rows("
        SELECT 
            mr.*,
            cer.codice_cer,
            cer.descrizione as descrizione_cer,
            cer.categoria as categoria_cer,
            cer.unita_misura,
            v.targa,
            v.marca,
            v.modello,
            v.stato as stato_veicolo,
            u.nome as operatore_nome,
            u.cognome as operatore_cognome,
            u.id as operatore_id,
            e.nome as ente_nome,
            e.tipo as ente_tipo,
            e.partita_iva as ente_piva,
            e.codice_fiscale as ente_cf,
            e.numero_autorizzazione as ente_autorizzazione
        FROM movimenti_rifiuti mr
        JOIN codici_cer cer ON mr.codice_cer_id = cer.id
        LEFT JOIN veicoli v ON mr.veicolo_id = v.id
        LEFT JOIN utenti u ON mr.operatore_id = u.id
        LEFT JOIN enti e ON mr.ente_id = e.id
        WHERE mr.tipo_movimento = ?
        AND mr.data_movimento BETWEEN ? AND ?
        AND (mr.peso_da_verificare = 0 OR mr.peso_da_verificare IS NULL)
        ORDER BY mr.data_movimento ASC, mr.id ASC
    ", [$tipo_movimento, $dataInizio, $dataFine], 'sss');
}

/**
 * Genera PDF Registro di Carico conforme DM 59/2023
 */
function generateCaricoPDF($movements, $startDate, $endDate, $numeroProgressivo, $anno) {
    require_once '../dompdf/autoload.inc.php';
    
    $dompdf = new \Dompdf\Dompdf();
    $dompdf->setPaper('A4', 'landscape');
    
    $progressivoFormattato = formattaProgressivo($numeroProgressivo, $anno);
    
    // Raggruppa i movimenti per codice CER
    $groupedMovements = [];
    $totalWeight = 0;
    $totalVehicles = 0;
    $vehiclesList = [];
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $movement) {
            $cerCode = $movement['codice_cer'];
            
            if (!isset($groupedMovements[$cerCode])) {
                $groupedMovements[$cerCode] = [
                    'codice_cer' => $cerCode,
                    'descrizione' => $movement['descrizione_cer'],
                    'categoria' => $movement['categoria_cer'],
                    'unita_misura' => $movement['unita_misura'],
                    'quantita_totale' => 0,
                    'peso_totale' => 0,
                    'veicoli' => [],
                    'movimenti_count' => 0
                ];
            }
            
            $groupedMovements[$cerCode]['quantita_totale'] += floatval($movement['quantita']);
            $groupedMovements[$cerCode]['peso_totale'] += floatval($movement['peso_effettivo_kg']);
            $groupedMovements[$cerCode]['movimenti_count']++;
            
            if ($movement['targa'] && !in_array($movement['targa'], $groupedMovements[$cerCode]['veicoli'])) {
                $groupedMovements[$cerCode]['veicoli'][] = $movement['targa'];
            }
            
            if ($movement['targa'] && !in_array($movement['targa'], $vehiclesList)) {
                $vehiclesList[] = $movement['targa'];
                $totalVehicles++;
            }
            
            $totalWeight += floatval($movement['peso_effettivo_kg']);
        }
    }
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Registro di Carico - DM 59/2023</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                font-size: 9px; 
                margin: 10px;
            }
            .header { 
                text-align: center; 
                margin-bottom: 15px; 
                border-bottom: 2px solid #000;
                padding-bottom: 10px;
            }
            .header h1 { 
                color: #000; 
                margin: 0; 
                font-size: 16px;
                font-weight: bold;
            }
            .header p { 
                margin: 2px 0; 
                font-size: 10px;
            }
            .period { 
                background: #f0f0f0; 
                padding: 8px; 
                margin-bottom: 15px; 
                text-align: center;
                font-weight: bold;
                border: 1px solid #000;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-bottom: 15px; 
                font-size: 8px;
            }
            th, td { 
                border: 1px solid #000; 
                padding: 3px; 
                text-align: center; 
                vertical-align: middle;
            }
            th { 
                background: #e0e0e0; 
                color: #000; 
                font-weight: bold;
                font-size: 8px;
            }
            .total { 
                background: #f9f9f9; 
                font-weight: bold;
                border-top: 2px solid #000;
            }
            .footer { 
                margin-top: 20px; 
                text-align: center; 
                font-size: 8px; 
                color: #000;
                border-top: 1px solid #000;
                padding-top: 10px;
            }
            .small-text { font-size: 7px; }
            .left-align { text-align: left; }
            .right-align { text-align: right; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>REGISTRO DI CARICO RIFIUTI</h1>
            <p><strong>Autodemolizioni Europa S.r.l.</strong></p>
            <p>Via Example, 123 - 12345 Città (PR) - P.IVA: 12345678901</p>
            <p>Registro n. ' . $progressivoFormattato . '</p>
        </div>
        
        <div class="period">
            <strong>Periodo: ' . date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate)) . '</strong>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th rowspan="2">Registrazione n.</th>
                    <th rowspan="2">Data</th>
                    <th rowspan="2">Tipo<br>Carico</th>
                    <th colspan="4">Identificazione del rifiuto</th>
                    <th rowspan="2">Quantità<br>Totale</th>
                    <th rowspan="2">Unità</th>
                    <th rowspan="2">Peso<br>Totale (kg)</th>
                    <th rowspan="2">Numero<br>Movimenti</th>
                    <th rowspan="2">Annotazioni</th>
                </tr>
                <tr>
                    <th>Codice CER</th>
                    <th>Provenienza</th>
                    <th>Descrizione</th>
                    <th>Caratteristiche<br>di pericolo</th>
                </tr>
            </thead>
            <tbody>';
    
    if (!empty($groupedMovements)) {
        $numeroRiga = 1;
        foreach ($groupedMovements as $cerCode => $group) {
            $progressivoRiga = formattaProgressivo($numeroProgressivo, $anno);
            
            // Tipo carico: DT (locale) o RE (esterno)
            $tipoCarico = 'DT'; // Default locale, da implementare logica per esterno
            
            // Provenienza
            $provenienza = 'Speciale'; // Default, da implementare logica
            
            // Caratteristiche di pericolo
            $caratteristiche = $group['categoria'] === 'pericoloso' ? 'HP' : '-';
            
            // Annotazioni con info sui veicoli
            $annotazioni = 'Movimenti: ' . $group['movimenti_count'];
            if (!empty($group['veicoli'])) {
                $annotazioni .= ' | Veicoli: ' . count($group['veicoli']) . ' (' . implode(', ', array_slice($group['veicoli'], 0, 3));
                if (count($group['veicoli']) > 3) {
                    $annotazioni .= '...';
                }
                $annotazioni .= ')';
            }
            
            $html .= '
                <tr>
                    <td>' . $progressivoRiga . '</td>
                    <td>' . date('d/m/Y', strtotime($startDate)) . '</td>
                    <td>' . $tipoCarico . '</td>
                    <td>' . htmlspecialchars($cerCode) . '</td>
                    <td>' . $provenienza . '</td>
                    <td class="left-align">' . htmlspecialchars($group['descrizione']) . '</td>
                    <td>' . $caratteristiche . '</td>
                    <td class="right-align">' . number_format($group['quantita_totale'], 2) . '</td>
                    <td>' . $group['unita_misura'] . '</td>
                    <td class="right-align">' . number_format($group['peso_totale'], 2) . '</td>
                    <td>' . $group['movimenti_count'] . '</td>
                    <td class="left-align">' . htmlspecialchars($annotazioni) . '</td>
                </tr>';
            
            $numeroRiga++;
        }
    } else {
        $html .= '<tr><td colspan="12" style="text-align: center;">Nessun movimento di carico registrato in questo periodo</td></tr>';
    }
    
    $html .= '
                <tr class="total">
                    <td colspan="8"><strong>TOTALE</strong></td>
                    <td class="right-align"><strong>' . number_format($totalWeight, 2) . '</strong></td>
                    <td><strong>' . count($groupedMovements) . '</strong></td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>
        
        <div class="footer">
            <p><strong>Totale peso carico: ' . number_format($totalWeight, 2) . ' kg</strong></p>
            <p><strong>Numero veicoli: ' . $totalVehicles . '</strong></p>
            <p><strong>Codici CER utilizzati: ' . count($groupedMovements) . '</strong></p>
            <p>Documento generato automaticamente il ' . date('d/m/Y H:i') . '</p>
        </div>
    </body>
    </html>';
    
    $dompdf->loadHtml($html);
    $dompdf->render();
    
    return $dompdf->output();
}

/**
 * Genera PDF Registro di Scarico conforme DM 59/2023
 */
function generateScaricoPDF($movements, $startDate, $endDate, $numeroProgressivo, $anno) {
    require_once '../dompdf/autoload.inc.php';
    
    $dompdf = new \Dompdf\Dompdf();
    $dompdf->setPaper('A4', 'landscape');
    
    $progressivoFormattato = formattaProgressivo($numeroProgressivo, $anno);
    
    // Raggruppa i movimenti per codice CER
    $groupedMovements = [];
    $totalWeight = 0;
    $totalVehicles = 0;
    $vehiclesList = [];
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $movement) {
            $cerCode = $movement['codice_cer'];
            
            if (!isset($groupedMovements[$cerCode])) {
                $groupedMovements[$cerCode] = [
                    'codice_cer' => $cerCode,
                    'descrizione' => $movement['descrizione_cer'],
                    'categoria' => $movement['categoria_cer'],
                    'unita_misura' => $movement['unita_misura'],
                    'quantita_totale' => 0,
                    'peso_totale' => 0,
                    'veicoli' => [],
                    'movimenti_count' => 0
                ];
            }
            
            $groupedMovements[$cerCode]['quantita_totale'] += floatval($movement['quantita']);
            $groupedMovements[$cerCode]['peso_totale'] += floatval($movement['peso_effettivo_kg']);
            $groupedMovements[$cerCode]['movimenti_count']++;
            
            if ($movement['targa'] && !in_array($movement['targa'], $groupedMovements[$cerCode]['veicoli'])) {
                $groupedMovements[$cerCode]['veicoli'][] = $movement['targa'];
            }
            
            if ($movement['targa'] && !in_array($movement['targa'], $vehiclesList)) {
                $vehiclesList[] = $movement['targa'];
                $totalVehicles++;
            }
            
            $totalWeight += floatval($movement['peso_effettivo_kg']);
        }
    }
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Registro di Scarico - DM 59/2023</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                font-size: 9px; 
                margin: 10px;
            }
            .header { 
                text-align: center; 
                margin-bottom: 15px; 
                border-bottom: 2px solid #000;
                padding-bottom: 10px;
            }
            .header h1 { 
                color: #000; 
                margin: 0; 
                font-size: 16px;
                font-weight: bold;
            }
            .header p { 
                margin: 2px 0; 
                font-size: 10px;
            }
            .period { 
                background: #f0f0f0; 
                padding: 8px; 
                margin-bottom: 15px; 
                text-align: center;
                font-weight: bold;
                border: 1px solid #000;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-bottom: 15px; 
                font-size: 8px;
            }
            th, td { 
                border: 1px solid #000; 
                padding: 3px; 
                text-align: center; 
                vertical-align: middle;
            }
            th { 
                background: #e0e0e0; 
                color: #000; 
                font-weight: bold;
                font-size: 8px;
            }
            .total { 
                background: #f9f9f9; 
                font-weight: bold;
                border-top: 2px solid #000;
            }
            .footer { 
                margin-top: 20px; 
                text-align: center; 
                font-size: 8px; 
                color: #000;
                border-top: 1px solid #000;
                padding-top: 10px;
            }
            .small-text { font-size: 7px; }
            .left-align { text-align: left; }
            .right-align { text-align: right; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>REGISTRO DI SCARICO RIFIUTI</h1>
            <p><strong>Autodemolizioni Europa S.r.l.</strong></p>
            <p>Via Example, 123 - 12345 Città (PR) - P.IVA: 12345678901</p>
            <p>Registro n. ' . $progressivoFormattato . '</p>
        </div>
        
        <div class="period">
            <strong>Periodo: ' . date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate)) . '</strong>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th rowspan="2">Registrazione n.</th>
                    <th rowspan="2">Data</th>
                    <th rowspan="2">Riferimento<br>Operazione</th>
                    <th colspan="4">Identificazione del rifiuto</th>
                    <th rowspan="2">Quantità<br>Totale</th>
                    <th rowspan="2">Unità</th>
                    <th rowspan="2">Peso<br>Totale (kg)</th>
                    <th rowspan="2">Esito<br>Conferimento</th>
                    <th rowspan="2">Destinato a</th>
                    <th rowspan="2">Trasportatore</th>
                    <th rowspan="2">Annotazioni</th>
                </tr>
                <tr>
                    <th>Codice CER</th>
                    <th>Provenienza</th>
                    <th>Descrizione</th>
                    <th>Caratteristiche<br>di pericolo</th>
                </tr>
            </thead>
            <tbody>';
    
    if (!empty($groupedMovements)) {
        $numeroRiga = 1;
        foreach ($groupedMovements as $cerCode => $group) {
            $progressivoRiga = formattaProgressivo($numeroProgressivo, $anno);
            
            // Riferimento operazione (progressivo carico di origine)
            $riferimentoOperazione = '-'; // Da implementare logica per collegare al carico
            
            // Provenienza
            $provenienza = 'Speciale';
            
            // Caratteristiche di pericolo
            $caratteristiche = $group['categoria'] === 'pericoloso' ? 'HP' : '-';
            
            // Esito conferimento
            $esitoConferimento = 'Conferito'; // Default
            
            // Destinato a (codice R1-R10 o D1-D10)
            $destinatoA = 'R1'; // Default recupero, da implementare logica
            
            // Trasportatore
            $trasportatore = 'Autodemolizioni Europa S.r.l.';
            
            // Annotazioni con info sui veicoli
            $annotazioni = 'Movimenti: ' . $group['movimenti_count'];
            if (!empty($group['veicoli'])) {
                $annotazioni .= ' | Veicoli: ' . count($group['veicoli']) . ' (' . implode(', ', array_slice($group['veicoli'], 0, 3));
                if (count($group['veicoli']) > 3) {
                    $annotazioni .= '...';
                }
                $annotazioni .= ')';
            }
            
            $html .= '
                <tr>
                    <td>' . $progressivoRiga . '</td>
                    <td>' . date('d/m/Y', strtotime($startDate)) . '</td>
                    <td>' . $riferimentoOperazione . '</td>
                    <td>' . htmlspecialchars($cerCode) . '</td>
                    <td>' . $provenienza . '</td>
                    <td class="left-align">' . htmlspecialchars($group['descrizione']) . '</td>
                    <td>' . $caratteristiche . '</td>
                    <td class="right-align">' . number_format($group['quantita_totale'], 2) . '</td>
                    <td>' . $group['unita_misura'] . '</td>
                    <td class="right-align">' . number_format($group['peso_totale'], 2) . '</td>
                    <td>' . $esitoConferimento . '</td>
                    <td>' . $destinatoA . '</td>
                    <td class="left-align">' . htmlspecialchars($trasportatore) . '</td>
                    <td class="left-align">' . htmlspecialchars($annotazioni) . '</td>
                </tr>';
            
            $numeroRiga++;
        }
    } else {
        $html .= '<tr><td colspan="14" style="text-align: center;">Nessun movimento di scarico registrato in questo periodo</td></tr>';
    }
    
    $html .= '
                <tr class="total">
                    <td colspan="8"><strong>TOTALE</strong></td>
                    <td class="right-align"><strong>' . number_format($totalWeight, 2) . '</strong></td>
                    <td colspan="5"></td>
                </tr>
            </tbody>
        </table>
        
        <div class="footer">
            <p><strong>Totale peso scarico: ' . number_format($totalWeight, 2) . ' kg</strong></p>
            <p><strong>Numero veicoli: ' . $totalVehicles . '</strong></p>
            <p><strong>Codici CER utilizzati: ' . count($groupedMovements) . '</strong></p>
            <p>Documento generato automaticamente il ' . date('d/m/Y H:i') . '</p>
        </div>
    </body>
    </html>';
    
    $dompdf->loadHtml($html);
    $dompdf->render();
    
    return $dompdf->output();
}

/**
 * Registra la generazione PDF nel database
 */
function registraGenerazionePDF($tipo_registro, $dataInizio, $dataFine, $numeroProgressivo, $anno, $filePath = null, $operatoreId = null, $note = null) {
    return db_query("
        INSERT INTO registro_pdf_generazioni 
        (tipo_registro, data_inizio, data_fine, numero_progressivo, anno, file_path, operatore_id, note)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ", [$tipo_registro, $dataInizio, $dataFine, $numeroProgressivo, $anno, $filePath, $operatoreId, $note], 'sssiisis');
}

/**
 * Ottiene le statistiche per il periodo
 */
function getStatistichePeriodo($dataInizio, $dataFine) {
    $stats = [];
    
    // Statistiche carico
    $caricoStats = db_get_row("
        SELECT 
            COUNT(*) as count,
            SUM(peso_effettivo_kg) as peso,
            COUNT(DISTINCT veicolo_id) as veicoli
        FROM movimenti_rifiuti 
        WHERE tipo_movimento = 'carico' 
        AND data_movimento BETWEEN ? AND ?
    ", [$dataInizio, $dataFine], 'ss');
    
    $stats['carico'] = [
        'count' => $caricoStats['count'] ?? 0,
        'peso' => $caricoStats['peso'] ?? 0,
        'veicoli' => $caricoStats['veicoli'] ?? 0
    ];
    
    // Statistiche scarico
    $scaricoStats = db_get_row("
        SELECT 
            COUNT(*) as count,
            SUM(peso_effettivo_kg) as peso,
            COUNT(DISTINCT veicolo_id) as veicoli
        FROM movimenti_rifiuti 
        WHERE tipo_movimento = 'scarico' 
        AND data_movimento BETWEEN ? AND ?
    ", [$dataInizio, $dataFine], 'ss');
    
    $stats['scarico'] = [
        'count' => $scaricoStats['count'] ?? 0,
        'peso' => $scaricoStats['peso'] ?? 0,
        'veicoli' => $scaricoStats['veicoli'] ?? 0
    ];
    
    return $stats;
}

/**
 * Genera PDF Dettaglio Movimenti Carico con tutti i movimenti individuali
 */
function generateDettaglioCaricoPDF($movements, $startDate, $endDate) {
    require_once '../dompdf/autoload.inc.php';
    
    $dompdf = new \Dompdf\Dompdf();
    $dompdf->setPaper('A4', 'landscape');
    
    $startDateFormatted = date('d/m/Y', strtotime($startDate));
    $endDateFormatted = date('d/m/Y', strtotime($endDate));
    $generatedDate = date('d/m/Y H:i');
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Dettaglio Movimenti Carico</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                font-size: 9px; 
                margin: 10px;
            }
            .header { 
                text-align: center; 
                margin-bottom: 15px; 
                border-bottom: 2px solid #000;
                padding-bottom: 10px;
            }
            .header h1 { 
                color: #000; 
                margin: 0; 
                font-size: 16px;
                font-weight: bold;
            }
            .header p { 
                margin: 2px 0; 
                font-size: 10px;
            }
            .period { 
                background: #f0f0f0; 
                padding: 8px; 
                margin-bottom: 15px; 
                text-align: center;
                font-weight: bold;
                border: 1px solid #000;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-bottom: 15px; 
                font-size: 8px;
            }
            th, td { 
                border: 1px solid #000; 
                padding: 3px; 
                text-align: center; 
                vertical-align: middle;
            }
            th { 
                background: #e0e0e0; 
                color: #000; 
                font-weight: bold;
                font-size: 8px;
            }
            .total { 
                background: #f9f9f9; 
                font-weight: bold;
                border-top: 2px solid #000;
            }
            .footer { 
                margin-top: 20px; 
                text-align: center; 
                font-size: 8px; 
                color: #000;
                border-top: 1px solid #000;
                padding-top: 10px;
            }
            .small-text { font-size: 7px; }
            .left-align { text-align: left; }
            .right-align { text-align: right; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>📋 DETTAGLIO MOVIMENTI CARICO</h1>
            <p><strong>Autodemolizioni Europa S.r.l.</strong></p>
            <p>Via Example, 123 - 12345 Città (PR) - P.IVA: 12345678901</p>
            <p>Dettaglio completo movimenti di carico</p>
        </div>
        
        <div class="period">
            <strong>Periodo: ' . $startDateFormatted . ' - ' . $endDateFormatted . '</strong>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>N°</th>
                    <th>Data</th>
                    <th>Veicolo</th>
                    <th>Codice CER</th>
                    <th>Descrizione</th>
                    <th>Categoria</th>
                    <th>Quantità</th>
                    <th>Unita</th>
                    <th>Peso (kg)</th>
                    <th>Operatore</th>
                    <th>Note</th>
                </tr>
            </thead>
            <tbody>';
    
    $totalWeight = 0;
    $totalVehicles = 0;
    $vehiclesList = [];
    $cerCodes = [];
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $index => $movement) {
            $numeroRiga = $index + 1;
            
            // Veicolo
            $veicolo = $movement['targa'] ? $movement['targa'] : '-';
            if ($movement['targa'] && !in_array($movement['targa'], $vehiclesList)) {
                $vehiclesList[] = $movement['targa'];
                $totalVehicles++;
            }
            
            // Codice CER
            $cerCode = $movement['codice_cer'];
            if (!in_array($cerCode, $cerCodes)) {
                $cerCodes[] = $cerCode;
            }
            
            // Operatore
            $operatore = $movement['operatore_nome'] && $movement['operatore_cognome'] 
                ? $movement['operatore_nome'] . ' ' . $movement['operatore_cognome']
                : 'Sistema';
            
            $html .= '
                <tr>
                    <td>' . $numeroRiga . '</td>
                    <td>' . date('d/m/Y', strtotime($movement['data_movimento'])) . '</td>
                    <td>' . htmlspecialchars($veicolo) . '</td>
                    <td>' . htmlspecialchars($cerCode) . '</td>
                    <td class="left-align">' . htmlspecialchars($movement['descrizione_cer']) . '</td>
                    <td>' . ucfirst($movement['categoria_cer']) . '</td>
                    <td class="right-align">' . number_format($movement['quantita'], 2) . '</td>
                    <td>' . $movement['unita_misura'] . '</td>
                    <td class="right-align">' . number_format($movement['peso_effettivo_kg'], 2) . '</td>
                    <td class="left-align">' . htmlspecialchars($operatore) . '</td>
                    <td class="left-align">' . htmlspecialchars($movement['note'] ?? '') . '</td>
                </tr>';
            
            $totalWeight += floatval($movement['peso_effettivo_kg']);
        }
    } else {
        $html .= '<tr><td colspan="11" style="text-align: center;">Nessun movimento di carico registrato in questo periodo</td></tr>';
    }
    
    $html .= '
                <tr class="total">
                    <td colspan="8"><strong>TOTALE</strong></td>
                    <td class="right-align"><strong>' . number_format($totalWeight, 2) . '</strong></td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>
        
        <div class="footer">
            <p><strong>Totale peso carico: ' . number_format($totalWeight, 2) . ' kg</strong></p>
            <p><strong>Numero veicoli: ' . $totalVehicles . '</strong></p>
            <p><strong>Codici CER utilizzati: ' . count($cerCodes) . '</strong></p>
            <p>Documento generato automaticamente il ' . $generatedDate . '</p>
        </div>
    </body>
    </html>';
    
    $dompdf->loadHtml($html);
    $dompdf->render();
    
    return $dompdf->output();
}

/**
 * Genera PDF Dettaglio Movimenti Scarico con tutti i movimenti individuali
 */
function generateDettaglioScaricoPDF($movements, $startDate, $endDate) {
    require_once '../dompdf/autoload.inc.php';
    
    $dompdf = new \Dompdf\Dompdf();
    $dompdf->setPaper('A4', 'landscape');
    
    $startDateFormatted = date('d/m/Y', strtotime($startDate));
    $endDateFormatted = date('d/m/Y', strtotime($endDate));
    $generatedDate = date('d/m/Y H:i');
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Dettaglio Movimenti Scarico</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                font-size: 9px; 
                margin: 10px;
            }
            .header { 
                text-align: center; 
                margin-bottom: 15px; 
                border-bottom: 2px solid #000;
                padding-bottom: 10px;
            }
            .header h1 { 
                color: #000; 
                margin: 0; 
                font-size: 16px;
                font-weight: bold;
            }
            .header p { 
                margin: 2px 0; 
                font-size: 10px;
            }
            .period { 
                background: #f0f0f0; 
                padding: 8px; 
                margin-bottom: 15px; 
                text-align: center;
                font-weight: bold;
                border: 1px solid #000;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-bottom: 15px; 
                font-size: 8px;
            }
            th, td { 
                border: 1px solid #000; 
                padding: 3px; 
                text-align: center; 
                vertical-align: middle;
            }
            th { 
                background: #e0e0e0; 
                color: #000; 
                font-weight: bold;
                font-size: 8px;
            }
            .total { 
                background: #f9f9f9; 
                font-weight: bold;
                border-top: 2px solid #000;
            }
            .footer { 
                margin-top: 20px; 
                text-align: center; 
                font-size: 8px; 
                color: #000;
                border-top: 1px solid #000;
                padding-top: 10px;
            }
            .small-text { font-size: 7px; }
            .left-align { text-align: left; }
            .right-align { text-align: right; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>📋 DETTAGLIO MOVIMENTI SCARICO</h1>
            <p><strong>Autodemolizioni Europa S.r.l.</strong></p>
            <p>Via Example, 123 - 12345 Città (PR) - P.IVA: 12345678901</p>
            <p>Dettaglio completo movimenti di scarico</p>
        </div>
        
        <div class="period">
            <strong>Periodo: ' . $startDateFormatted . ' - ' . $endDateFormatted . '</strong>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>N°</th>
                    <th>Data</th>
                    <th>Veicolo</th>
                    <th>Codice CER</th>
                    <th>Descrizione</th>
                    <th>Categoria</th>
                    <th>Quantità</th>
                    <th>Unita</th>
                    <th>Peso (kg)</th>
                    <th>Operatore</th>
                    <th>Note</th>
                </tr>
            </thead>
            <tbody>';
    
    $totalWeight = 0;
    $totalVehicles = 0;
    $vehiclesList = [];
    $cerCodes = [];
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $index => $movement) {
            $numeroRiga = $index + 1;
            
            // Veicolo
            $veicolo = $movement['targa'] ? $movement['targa'] : '-';
            if ($movement['targa'] && !in_array($movement['targa'], $vehiclesList)) {
                $vehiclesList[] = $movement['targa'];
                $totalVehicles++;
            }
            
            // Codice CER
            $cerCode = $movement['codice_cer'];
            if (!in_array($cerCode, $cerCodes)) {
                $cerCodes[] = $cerCode;
            }
            
            // Operatore
            $operatore = $movement['operatore_nome'] && $movement['operatore_cognome'] 
                ? $movement['operatore_nome'] . ' ' . $movement['operatore_cognome']
                : 'Sistema';
            
            $html .= '
                <tr>
                    <td>' . $numeroRiga . '</td>
                    <td>' . date('d/m/Y', strtotime($movement['data_movimento'])) . '</td>
                    <td>' . htmlspecialchars($veicolo) . '</td>
                    <td>' . htmlspecialchars($cerCode) . '</td>
                    <td class="left-align">' . htmlspecialchars($movement['descrizione_cer']) . '</td>
                    <td>' . ucfirst($movement['categoria_cer']) . '</td>
                    <td class="right-align">' . number_format($movement['quantita'], 2) . '</td>
                    <td>' . $movement['unita_misura'] . '</td>
                    <td class="right-align">' . number_format($movement['peso_effettivo_kg'], 2) . '</td>
                    <td class="left-align">' . htmlspecialchars($operatore) . '</td>
                    <td class="left-align">' . htmlspecialchars($movement['note'] ?? '') . '</td>
                </tr>';
            
            $totalWeight += floatval($movement['peso_effettivo_kg']);
        }
    } else {
        $html .= '<tr><td colspan="11" style="text-align: center;">Nessun movimento di scarico registrato in questo periodo</td></tr>';
    }
    
    $html .= '
                <tr class="total">
                    <td colspan="8"><strong>TOTALE</strong></td>
                    <td class="right-align"><strong>' . number_format($totalWeight, 2) . '</strong></td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>
        
        <div class="footer">
            <p><strong>Totale peso scarico: ' . number_format($totalWeight, 2) . ' kg</strong></p>
            <p><strong>Numero veicoli: ' . $totalVehicles . '</strong></p>
            <p><strong>Codici CER utilizzati: ' . count($cerCodes) . '</strong></p>
            <p>Documento generato automaticamente il ' . $generatedDate . '</p>
        </div>
    </body>
    </html>';
    
    $dompdf->loadHtml($html);
    $dompdf->render();
    
    return $dompdf->output();
}

/**
 * Genera PDF Ministeriale Carico conforme DM 59/2023
 * Layout identico al modello ufficiale con tutti i campi normativi
 */
function generateMinisterialCaricoPDF($movements, $startDate, $endDate, $numeroProgressivo, $anno) {
    require_once __DIR__ . '/../dompdf/autoload.inc.php';
    
    $dompdf = new \Dompdf\Dompdf();
    $dompdf->setPaper('A4', 'landscape'); // Template ufficiale è landscape
    
    $progressivoFormattato = formattaProgressivo($numeroProgressivo, $anno);
    $dataRegistrazione = date('d/m/Y');
    $dataInizioTrasporto = date('d/m/Y', strtotime($startDate));
    
    // Dati azienda
    $datiAzienda = [
        'nome' => 'AUTODEMOLIZIONI EUROPA DI SPERANZA FRANCESCO',
        'codice_fiscale' => 'SPRFNC71T08E379W'
    ];
    
    // Prepara i dati per il template
    $cerCodes = [];
    $descriptions = [];
    $totalQuantity = 0;
    $totalWeight = 0;
    $vehicles = [];
    $operators = [];
    $hasDangerous = false;
    $unitOfMeasure = '';
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $movement) {
            $cerCodes[] = $movement['codice_cer'];
            $descriptions[] = $movement['descrizione_cer'];
            $totalQuantity += floatval($movement['quantita']);
            $totalWeight += floatval($movement['peso_effettivo_kg']);
            $unitOfMeasure = $movement['unita_misura'];
            
            if ($movement['targa']) {
                $vehicles[] = $movement['targa'];
            }
            
            if ($movement['operatore_nome'] && $movement['operatore_cognome']) {
                $operators[] = $movement['operatore_nome'] . ' ' . $movement['operatore_cognome'];
            }
            
            if ($movement['categoria_cer'] === 'pericoloso') {
                $hasDangerous = true;
            }
        }
        
        $cerCodes = array_unique($cerCodes);
        $descriptions = array_unique($descriptions);
        $vehicles = array_unique($vehicles);
        $operators = array_unique($operators);
    }
    
    // Crea HTML che replica esattamente il layout del registro ufficiale
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Registro Ministeriale Carico - DM 59/2023</title>
        <style>
            @page {
                size: A4 landscape;
                margin: 15mm;
            }
            body { 
                font-family: Arial, sans-serif; 
                font-size: 8px; 
                margin: 0;
                padding: 0;
                line-height: 1.2;
            }
            .registro-container {
                width: 100%;
                height: 100%;
                position: relative;
                border: 2px solid #000;
            }
            .header {
                text-align: center;
                padding: 5px;
                border-bottom: 1px solid #000;
                background: #f0f0f0;
                font-weight: bold;
                font-size: 10px;
            }
            .content {
                display: flex;
                height: calc(100% - 40px);
            }
            .left-section, .right-section {
                width: 50%;
                padding: 10px;
                border-right: 1px solid #000;
            }
            .right-section {
                border-right: none;
            }
            .section-title {
                font-weight: bold;
                font-size: 9px;
                margin-bottom: 5px;
                border-bottom: 1px solid #000;
                padding-bottom: 2px;
            }
            .field-group {
                margin-bottom: 8px;
            }
            .field-label {
                font-size: 7px;
                font-weight: bold;
                margin-bottom: 2px;
            }
            .field-value {
                font-size: 8px;
                padding: 2px 4px;
                border: 1px solid #ccc;
                background: #fff;
                min-height: 12px;
            }
            .checkbox-group {
                display: flex;
                gap: 15px;
                margin: 3px 0;
            }
            .checkbox-item {
                display: flex;
                align-items: center;
                gap: 3px;
                font-size: 7px;
            }
            .checkbox {
                width: 8px;
                height: 8px;
                border: 1px solid #000;
                background: #fff;
                display: inline-block;
                position: relative;
            }
            .checkbox.checked::after {
                content: "X";
                position: absolute;
                top: -1px;
                left: 1px;
                font-size: 6px;
                font-weight: bold;
            }
            .grid-2 {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }
            .grid-3 {
                display: grid;
                grid-template-columns: 1fr 1fr 1fr;
                gap: 8px;
            }
            .full-width {
                grid-column: 1 / -1;
            }
            .text-small {
                font-size: 6px;
            }
            .text-center {
                text-align: center;
            }
            .border-box {
                border: 1px solid #000;
                padding: 3px;
                margin: 2px 0;
            }
        </style>
    </head>
    <body>
        <div class="registro-container">
            <div class="header">
                REGISTRO DI CARICO E SCARICO RIFIUTI - DM 59/2023
            </div>
            
            <div class="content">
                <!-- PRIMA ENTRATA - CARICO -->
                <div class="left-section">
                    <div class="section-title">PRIMA ENTRATA</div>
                    
                    <!-- RIFERIMENTI OPERAZIONE -->
                    <div class="field-group">
                        <div class="field-label">RIFERIMENTI OPERAZIONE</div>
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Registro n.</div>
                                <div class="field-value">' . $progressivoFormattato . '</div>
                            </div>
                            <div>
                                <div class="field-label">Data</div>
                                <div class="field-value">' . $dataRegistrazione . '</div>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>Carico</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Scarico</span>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>DT</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>RE</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>TR</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>CO</span>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Riferimento operazione</div>
                            <div class="field-value">n/' . $progressivoFormattato . '</div>
                        </div>
                    </div>
                    
                    <!-- IDENTIFICAZIONE DEL RIFIUTO -->
                    <div class="field-group">
                        <div class="section-title">IDENTIFICAZIONE DEL RIFIUTO</div>
                        
                        <div>
                            <div class="field-label">Codice CER</div>
                            <div class="field-value">' . implode(', ', $cerCodes) . '</div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Ordinario</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>Speciale</span>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Descrizione del rifiuto</div>
                            <div class="field-value">' . implode('; ', $descriptions) . '</div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Caratteristica di pericolo</div>
                                <div class="field-value">' . ($hasDangerous ? 'HP' : '') . '</div>
                            </div>
                            <div>
                                <div class="field-label">Stato fisico</div>
                                <div class="field-value">S</div>
                            </div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Quantità</div>
                                <div class="field-value">' . number_format($totalQuantity, 2) . '</div>
                            </div>
                            <div>
                                <div class="field-label">Unità di misura</div>
                                <div class="field-value">kg</div>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>R1</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>R2</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>R3</span>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Categoria AEE</div>
                            <div class="field-value">AEE</div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Veicolo fuori uso</div>
                                <div class="field-value">' . count($vehicles) . '</div>
                            </div>
                            <div>
                                <div class="field-label">Data</div>
                                <div class="field-value">' . $dataRegistrazione . '</div>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Materiali</div>
                            <div class="field-value">Rifiuti autodemolizioni</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Peso totale (kg)</div>
                            <div class="field-value">' . number_format($totalWeight, 2) . '</div>
                        </div>
                    </div>
                    
                    <!-- INTEGRAZIONE FIR/REGISTRO C/S -->
                    <div class="field-group">
                        <div class="section-title">INTEGRAZIONE FIR/REGISTRO C/S</div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Numero FIR</div>
                                <div class="field-value">FIR/' . $progressivoFormattato . '</div>
                            </div>
                            <div>
                                <div class="field-label">Data inizio trasporto</div>
                                <div class="field-value">' . $dataInizioTrasporto . '</div>
                            </div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Data conferimento</div>
                                <div class="field-value">' . $dataRegistrazione . '</div>
                            </div>
                            <div>
                                <div class="field-label">Quantità conferita (kg)</div>
                                <div class="field-value">' . number_format($totalWeight, 2) . '</div>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Respingimento</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Non applicabile</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- PROVENIENZA DEL RIFIUTO -->
                    <div class="field-group">
                        <div class="section-title">PROVENIENZA DEL RIFIUTO</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">' . $datiAzienda['nome'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">' . $datiAzienda['codice_fiscale'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Indirizzo</div>
                            <div class="field-value">Sede operativa</div>
                        </div>
                    </div>
                    
                    <!-- TRASPORTATORE -->
                    <div class="field-group">
                        <div class="section-title">TRASPORTATORE</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">Trasporto interno</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">' . $datiAzienda['codice_fiscale'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Numero autorizzazione</div>
                            <div class="field-value">AUT/2023/001</div>
                        </div>
                    </div>
                    
                    <!-- DESTINATARIO -->
                    <div class="field-group">
                        <div class="section-title">DESTINATARIO</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">' . $datiAzienda['nome'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">' . $datiAzienda['codice_fiscale'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Numero autorizzazione</div>
                            <div class="field-value">AUT/2023/001</div>
                        </div>
                    </div>
                    
                    <!-- INTERMEDIARIO -->
                    <div class="field-group">
                        <div class="section-title">INTERMEDIARIO</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">-</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">-</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Numero autorizzazione</div>
                            <div class="field-value">-</div>
                        </div>
                    </div>
                    
                    <!-- ANNOTAZIONI -->
                    <div class="field-group">
                        <div class="field-label">ANNOTAZIONI</div>
                        <div class="field-value">Registro automatico generato per periodo ' . date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate)) . '</div>
                    </div>
                </div>
                
                <!-- SECONDA ENTRATA - VUOTA PER CARICO -->
                <div class="right-section">
                    <div class="section-title">SECONDA ENTRATA</div>
                    <div class="text-center" style="margin-top: 50px; color: #999;">
                        <div>Sezione vuota per operazioni di carico</div>
                        <div class="text-small">I dati verranno compilati in caso di scarico</div>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>';
    
    $dompdf->loadHtml($html);
    $dompdf->render();
    
    return $dompdf->output();
}

/**
 * Genera PDF Registro di Scarico conforme DM 59/2023
 * Layout identico al template ufficiale
 */
function generateMinisterialScaricoPDF($movements, $startDate, $endDate, $numeroProgressivo, $anno) {
    require_once __DIR__ . '/../dompdf/autoload.inc.php';
    
    $dompdf = new \Dompdf\Dompdf();
    $dompdf->setPaper('A4', 'landscape'); // Template ufficiale è landscape
    
    $progressivoFormattato = formattaProgressivo($numeroProgressivo, $anno);
    $dataRegistrazione = date('d/m/Y');
    $dataInizioTrasporto = date('d/m/Y', strtotime($startDate));
    
    // Dati azienda
    $datiAzienda = [
        'nome' => 'AUTODEMOLIZIONI EUROPA DI SPERANZA FRANCESCO',
        'codice_fiscale' => 'SPRFNC71T08E379W'
    ];
    
    // Prepara i dati per il template
    $cerCodes = [];
    $descriptions = [];
    $totalQuantity = 0;
    $totalWeight = 0;
    $vehicles = [];
    $operators = [];
    $hasDangerous = false;
    $unitOfMeasure = '';
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $movement) {
            $cerCodes[] = $movement['codice_cer'];
            $descriptions[] = $movement['descrizione_cer'];
            $totalQuantity += floatval($movement['quantita']);
            $totalWeight += floatval($movement['peso_effettivo_kg']);
            $unitOfMeasure = $movement['unita_misura'];
            
            if ($movement['targa']) {
                $vehicles[] = $movement['targa'];
            }
            
            if ($movement['operatore_nome'] && $movement['operatore_cognome']) {
                $operators[] = $movement['operatore_nome'] . ' ' . $movement['operatore_cognome'];
            }
            
            if ($movement['categoria_cer'] === 'pericoloso') {
                $hasDangerous = true;
            }
        }
        
        $cerCodes = array_unique($cerCodes);
        $descriptions = array_unique($descriptions);
        $vehicles = array_unique($vehicles);
        $operators = array_unique($operators);
    }
    
    // Crea HTML che replica esattamente il layout del registro ufficiale
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Registro Ministeriale Scarico - DM 59/2023</title>
        <style>
            @page {
                size: A4 landscape;
                margin: 15mm;
            }
            body { 
                font-family: Arial, sans-serif; 
                font-size: 8px; 
                margin: 0;
                padding: 0;
                line-height: 1.2;
            }
            .registro-container {
                width: 100%;
                height: 100%;
                position: relative;
                border: 2px solid #000;
            }
            .header {
                text-align: center;
                padding: 5px;
                border-bottom: 1px solid #000;
                background: #f0f0f0;
                font-weight: bold;
                font-size: 10px;
            }
            .content {
                display: flex;
                height: calc(100% - 40px);
            }
            .left-section, .right-section {
                width: 50%;
                padding: 10px;
                border-right: 1px solid #000;
            }
            .right-section {
                border-right: none;
            }
            .section-title {
                font-weight: bold;
                font-size: 9px;
                margin-bottom: 5px;
                border-bottom: 1px solid #000;
                padding-bottom: 2px;
            }
            .field-group {
                margin-bottom: 8px;
            }
            .field-label {
                font-size: 7px;
                font-weight: bold;
                margin-bottom: 2px;
            }
            .field-value {
                font-size: 8px;
                padding: 2px 4px;
                border: 1px solid #ccc;
                background: #fff;
                min-height: 12px;
            }
            .checkbox-group {
                display: flex;
                gap: 15px;
                margin: 3px 0;
            }
            .checkbox-item {
                display: flex;
                align-items: center;
                gap: 3px;
                font-size: 7px;
            }
            .checkbox {
                width: 8px;
                height: 8px;
                border: 1px solid #000;
                background: #fff;
                display: inline-block;
                position: relative;
            }
            .checkbox.checked::after {
                content: "X";
                position: absolute;
                top: -1px;
                left: 1px;
                font-size: 6px;
                font-weight: bold;
            }
            .grid-2 {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }
            .grid-3 {
                display: grid;
                grid-template-columns: 1fr 1fr 1fr;
                gap: 8px;
            }
            .full-width {
                grid-column: 1 / -1;
            }
            .text-small {
                font-size: 6px;
            }
            .text-center {
                text-align: center;
            }
            .border-box {
                border: 1px solid #000;
                padding: 3px;
                margin: 2px 0;
            }
        </style>
    </head>
    <body>
        <div class="registro-container">
            <div class="header">
                REGISTRO DI CARICO E SCARICO RIFIUTI - DM 59/2023
            </div>
            
            <div class="content">
                <!-- PRIMA ENTRATA - VUOTA PER SCARICO -->
                <div class="left-section">
                    <div class="section-title">PRIMA ENTRATA</div>
                    <div class="text-center" style="margin-top: 50px; color: #999;">
                        <div>Sezione vuota per operazioni di scarico</div>
                        <div class="text-small">I dati sono stati compilati nella sezione carico</div>
                    </div>
                </div>
                
                <!-- SECONDA ENTRATA - SCARICO -->
                <div class="right-section">
                    <div class="section-title">SECONDA ENTRATA</div>
                    
                    <!-- RIFERIMENTI OPERAZIONE -->
                    <div class="field-group">
                        <div class="field-label">RIFERIMENTI OPERAZIONE</div>
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Registro n.</div>
                                <div class="field-value">' . $progressivoFormattato . '</div>
                            </div>
                            <div>
                                <div class="field-label">Data</div>
                                <div class="field-value">' . $dataRegistrazione . '</div>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Carico</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>Scarico</span>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>DT</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>RE</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>TR</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>CO</span>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Riferimento operazione</div>
                            <div class="field-value">n/' . $progressivoFormattato . '</div>
                        </div>
                    </div>
                    
                    <!-- IDENTIFICAZIONE DEL RIFIUTO -->
                    <div class="field-group">
                        <div class="section-title">IDENTIFICAZIONE DEL RIFIUTO</div>
                        
                        <div>
                            <div class="field-label">Codice CER</div>
                            <div class="field-value">' . implode(', ', $cerCodes) . '</div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Ordinario</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>Speciale</span>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Descrizione del rifiuto</div>
                            <div class="field-value">' . implode('; ', $descriptions) . '</div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Caratteristica di pericolo</div>
                                <div class="field-value">' . ($hasDangerous ? 'HP' : '') . '</div>
                            </div>
                            <div>
                                <div class="field-label">Stato fisico</div>
                                <div class="field-value">S</div>
                            </div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Quantità</div>
                                <div class="field-value">' . number_format($totalQuantity, 2) . '</div>
                            </div>
                            <div>
                                <div class="field-label">Unità di misura</div>
                                <div class="field-value">kg</div>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox checked"></div>
                                <span>R1</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>R2</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>R3</span>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Categoria AEE</div>
                            <div class="field-value">AEE</div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Veicolo fuori uso</div>
                                <div class="field-value">' . count($vehicles) . '</div>
                            </div>
                            <div>
                                <div class="field-label">Data</div>
                                <div class="field-value">' . $dataRegistrazione . '</div>
                            </div>
                        </div>
                        
                        <div>
                            <div class="field-label">Materiali</div>
                            <div class="field-value">Rifiuti autodemolizioni</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Peso totale (kg)</div>
                            <div class="field-value">' . number_format($totalWeight, 2) . '</div>
                        </div>
                    </div>
                    
                    <!-- INTEGRAZIONE FIR/REGISTRO C/S -->
                    <div class="field-group">
                        <div class="section-title">INTEGRAZIONE FIR/REGISTRO C/S</div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Numero FIR</div>
                                <div class="field-value">FIR/' . $progressivoFormattato . '</div>
                            </div>
                            <div>
                                <div class="field-label">Data inizio trasporto</div>
                                <div class="field-value">' . $dataInizioTrasporto . '</div>
                            </div>
                        </div>
                        
                        <div class="grid-2">
                            <div>
                                <div class="field-label">Data conferimento</div>
                                <div class="field-value">' . $dataRegistrazione . '</div>
                            </div>
                            <div>
                                <div class="field-label">Quantità conferita (kg)</div>
                                <div class="field-value">' . number_format($totalWeight, 2) . '</div>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Respingimento</span>
                            </div>
                            <div class="checkbox-item">
                                <div class="checkbox"></div>
                                <span>Non applicabile</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- PROVENIENZA DEL RIFIUTO -->
                    <div class="field-group">
                        <div class="section-title">PROVENIENZA DEL RIFIUTO</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">' . $datiAzienda['nome'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">' . $datiAzienda['codice_fiscale'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Indirizzo</div>
                            <div class="field-value">Sede operativa</div>
                        </div>
                    </div>
                    
                    <!-- TRASPORTATORE -->
                    <div class="field-group">
                        <div class="section-title">TRASPORTATORE</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">Trasporto interno</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">' . $datiAzienda['codice_fiscale'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Numero autorizzazione</div>
                            <div class="field-value">AUT/2023/001</div>
                        </div>
                    </div>
                    
                    <!-- DESTINATARIO -->
                    <div class="field-group">
                        <div class="section-title">DESTINATARIO</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">' . $datiAzienda['nome'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">' . $datiAzienda['codice_fiscale'] . '</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Numero autorizzazione</div>
                            <div class="field-value">AUT/2023/001</div>
                        </div>
                    </div>
                    
                    <!-- INTERMEDIARIO -->
                    <div class="field-group">
                        <div class="section-title">INTERMEDIARIO</div>
                        
                        <div>
                            <div class="field-label">Denominazione</div>
                            <div class="field-value">-</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Codice fiscale/P.IVA</div>
                            <div class="field-value">-</div>
                        </div>
                        
                        <div>
                            <div class="field-label">Numero autorizzazione</div>
                            <div class="field-value">-</div>
                        </div>
                    </div>
                    
                    <!-- ANNOTAZIONI -->
                    <div class="field-group">
                        <div class="field-label">ANNOTAZIONI</div>
                        <div class="field-value">Registro automatico generato per periodo ' . date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate)) . '</div>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>';
    
    $dompdf->loadHtml($html);
    $dompdf->render();
    
    return $dompdf->output();
}

/**
 * Genera PDF Registro di Carico usando template PNG con FPDF
 * Layout identico al modello ufficiale DM 59/2023
 */
function generateMinisterialCaricoPDFWithTemplate($movements, $startDate, $endDate, $numeroProgressivo, $anno) {
    // Includi Composer autoload per FPDI
    require_once __DIR__ . '/../vendor/autoload.php';
    
    $pdf = new \setasign\Fpdi\Fpdi('L', 'mm', 'A4');
    $pdf->AddPage();
    
    // Carica il PDF ufficiale come template
    $templatePath = __DIR__ . '/../templates/foglio_registro_vuoto.pdf';
    if (file_exists($templatePath)) {
        $pageCount = $pdf->setSourceFile($templatePath);
        $tpl = $pdf->importPage(1);
        $pdf->useTemplate($tpl, 0, 0, 297, 210); // A4 landscape
    }
    
    $progressivoFormattato = formattaProgressivo($numeroProgressivo, $anno);
    $dataRegistrazione = date('d/m/Y');
    $dataInizioTrasporto = date('d/m/Y', strtotime($startDate));
    
    // Dati azienda
    $datiAzienda = [
        'nome' => 'AUTODEMOLIZIONI EUROPA DI SPERANZA FRANCESCO',
        'codice_fiscale' => 'SPRFNC71T08E379W'
    ];
    
    // Prepara i dati per il template
    $cerCodes = [];
    $descriptions = [];
    $totalQuantity = 0;
    $totalWeight = 0;
    $vehicles = [];
    $operators = [];
    $hasDangerous = false;
    $unitOfMeasure = '';
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $movement) {
            $cerCodes[] = $movement['codice_cer'];
            $descriptions[] = $movement['descrizione_cer'];
            $totalQuantity += floatval($movement['quantita']);
            $totalWeight += floatval($movement['peso_effettivo_kg']);
            $unitOfMeasure = $movement['unita_misura'];
            
            if ($movement['targa']) {
                $vehicles[] = $movement['targa'];
            }
            
            if ($movement['operatore_nome'] && $movement['operatore_cognome']) {
                $operators[] = $movement['operatore_nome'] . ' ' . $movement['operatore_cognome'];
            }
            
            if ($movement['categoria_cer'] === 'pericoloso') {
                $hasDangerous = true;
            }
        }
        
        $cerCodes = array_unique($cerCodes);
        $descriptions = array_unique($descriptions);
        $vehicles = array_unique($vehicles);
        $operators = array_unique($operators);
    }
    
    // Configura font e colori
    $pdf->SetFont('Arial', '', 8);
    $pdf->SetTextColor(0, 0, 0);
    
    // PRIMA ENTRATA - CARICO (lato sinistro)
    
    // 1) Registrazione n.
    $pdf->SetXY(25, 25);
    $pdf->Write(0, $progressivoFormattato);
    
    // 2) Del
    $pdf->SetXY(25, 32);
    $pdf->Write(0, $dataRegistrazione);
    
    // 3) Carico - Checkbox DT
    $pdf->SetXY(25, 40);
    $pdf->Write(0, 'X');
    
    // 5) Riferimento operazione - Prima riga
    $pdf->SetXY(25, 55);
    $pdf->Write(0, 'n');
    $pdf->SetXY(35, 55);
    $pdf->Write(0, '/');
    $pdf->SetXY(45, 55);
    $pdf->Write(0, 'n');
    $pdf->SetXY(55, 55);
    $pdf->Write(0, '/');
    
    // Seconda riga riferimento
    $pdf->SetXY(25, 62);
    $pdf->Write(0, 'n');
    $pdf->SetXY(35, 62);
    $pdf->Write(0, '/');
    $pdf->SetXY(45, 62);
    $pdf->Write(0, 'n');
    $pdf->SetXY(55, 62);
    $pdf->Write(0, '/');
    
    // 8) Codice EER
    $pdf->SetXY(75, 25);
    $pdf->Write(0, implode(', ', $cerCodes));
    
    // 9) Provenienza - Speciale
    $pdf->SetXY(75, 35);
    $pdf->Write(0, 'X');
    
    // 10) Descrizione del rifiuto
    $pdf->SetXY(75, 45);
    $pdf->Write(0, implode('; ', $descriptions));
    
    // 11) Caratteristica di Pericolo
    $pdf->SetXY(75, 60);
    $pdf->Write(0, $hasDangerous ? 'HP' : '');
    
    // 12) Stato fisico
    $pdf->SetXY(75, 70);
    $pdf->Write(0, 'S');
    
    // 13) Quantità
    $pdf->SetXY(75, 80);
    $pdf->Write(0, number_format($totalQuantity, 2));
    
    // 15) Destinato a - R1
    $pdf->SetXY(75, 90);
    $pdf->Write(0, 'X');
    
    // 16) Categoria AEE
    $pdf->SetXY(75, 100);
    $pdf->Write(0, 'AEE');
    
    // 17) Veicolo Fuori Uso
    $pdf->SetXY(75, 110);
    $pdf->Write(0, count($vehicles));
    
    // 19) Materiale
    $pdf->SetXY(75, 125);
    $pdf->Write(0, 'Rifiuti autodemolizioni');
    
    // 21) Quantità Kg
    $pdf->SetXY(75, 135);
    $pdf->Write(0, number_format($totalWeight, 2));
    
    // 22) Num. Formulario
    $pdf->SetXY(150, 25);
    $pdf->Write(0, 'FIR/' . $progressivoFormattato);
    
    // 23) Data inizio trasporto
    $pdf->SetXY(150, 35);
    $pdf->Write(0, $dataInizioTrasporto);
    
    // 24) Data fine trasporto
    $pdf->SetXY(150, 50);
    $pdf->Write(0, $dataRegistrazione);
    
    // 25) Peso verificato a destino
    $pdf->SetXY(150, 60);
    $pdf->Write(0, number_format($totalWeight, 2));
    
    // 30) Denominazione Produttore
    $pdf->SetXY(150, 80);
    $pdf->Write(0, $datiAzienda['nome']);
    
    // 31) Codice fiscale Produttore
    $pdf->SetXY(150, 90);
    $pdf->Write(0, $datiAzienda['codice_fiscale']);
    
    // 32) Indirizzo/luogo di produzione
    $pdf->SetXY(150, 100);
    $pdf->Write(0, 'Sede operativa');
    
    // 33) Denominazione Trasportatore
    $pdf->SetXY(220, 25);
    $pdf->Write(0, 'Trasporto interno');
    
    // 34) Codice fiscale Trasportatore
    $pdf->SetXY(220, 35);
    $pdf->Write(0, $datiAzienda['codice_fiscale']);
    
    // 35) N. Iscrizione Albo
    $pdf->SetXY(220, 45);
    $pdf->Write(0, 'AUT/2023/001');
    
    // 36) Denominazione Destinatario
    $pdf->SetXY(220, 65);
    $pdf->Write(0, $datiAzienda['nome']);
    
    // 37) Codice fiscale Destinatario
    $pdf->SetXY(220, 75);
    $pdf->Write(0, $datiAzienda['codice_fiscale']);
    
    // 38) N. Autorizzazione Destinatario
    $pdf->SetXY(220, 85);
    $pdf->Write(0, 'AUT/2023/001');
    
    // 42) Annotazioni
    $pdf->SetXY(25, 160);
    $pdf->Write(0, 'Registro automatico generato per periodo ' . date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate)));
    
    return $pdf->Output('S');
}

/**
 * Genera PDF Registro di Scarico scrivendo direttamente sul PDF ufficiale
 * Layout identico al modello ufficiale DM 59/2023
 */
function generateMinisterialScaricoPDFWithTemplate($movements, $startDate, $endDate, $numeroProgressivo, $anno) {
    // Includi Composer autoload per FPDI
    require_once __DIR__ . '/../vendor/autoload.php';
    
    $pdf = new \setasign\Fpdi\Fpdi('L', 'mm', 'A4');
    $pdf->AddPage();
    
    // Carica il PDF ufficiale come template
    $templatePath = __DIR__ . '/../templates/foglio_registro_vuoto.pdf';
    if (file_exists($templatePath)) {
        $pageCount = $pdf->setSourceFile($templatePath);
        $tpl = $pdf->importPage(1);
        $pdf->useTemplate($tpl, 0, 0, 297, 210); // A4 landscape
    }
    
    $progressivoFormattato = formattaProgressivo($numeroProgressivo, $anno);
    $dataRegistrazione = date('d/m/Y');
    $dataInizioTrasporto = date('d/m/Y', strtotime($startDate));
    
    // Dati azienda
    $datiAzienda = [
        'nome' => 'AUTODEMOLIZIONI EUROPA DI SPERANZA FRANCESCO',
        'codice_fiscale' => 'SPRFNC71T08E379W'
    ];
    
    // Prepara i dati per il template
    $cerCodes = [];
    $descriptions = [];
    $totalQuantity = 0;
    $totalWeight = 0;
    $vehicles = [];
    $operators = [];
    $hasDangerous = false;
    $unitOfMeasure = '';
    
    if ($movements && count($movements) > 0) {
        foreach ($movements as $movement) {
            $cerCodes[] = $movement['codice_cer'];
            $descriptions[] = $movement['descrizione_cer'];
            $totalQuantity += floatval($movement['quantita']);
            $totalWeight += floatval($movement['peso_effettivo_kg']);
            $unitOfMeasure = $movement['unita_misura'];
            
            if ($movement['targa']) {
                $vehicles[] = $movement['targa'];
            }
            
            if ($movement['operatore_nome'] && $movement['operatore_cognome']) {
                $operators[] = $movement['operatore_nome'] . ' ' . $movement['operatore_cognome'];
            }
            
            if ($movement['categoria_cer'] === 'pericoloso') {
                $hasDangerous = true;
            }
        }
        
        $cerCodes = array_unique($cerCodes);
        $descriptions = array_unique($descriptions);
        $vehicles = array_unique($vehicles);
        $operators = array_unique($operators);
    }
    
    // Configura font e colori
    $pdf->SetFont('Arial', '', 8);
    $pdf->SetTextColor(0, 0, 0);
    
    // SECONDA ENTRATA - SCARICO (lato destro)
    
    // 1) Registrazione n.
    $pdf->SetXY(25, 25);
    $pdf->Write(0, $progressivoFormattato);
    
    // 2) Del
    $pdf->SetXY(25, 32);
    $pdf->Write(0, $dataRegistrazione);
    
    // 4) Scarico - Checkbox TR
    $pdf->SetXY(25, 40);
    $pdf->Write(0, 'X');
    
    // 5) Riferimento operazione - Prima riga
    $pdf->SetXY(25, 55);
    $pdf->Write(0, 'n');
    $pdf->SetXY(35, 55);
    $pdf->Write(0, '/');
    $pdf->SetXY(45, 55);
    $pdf->Write(0, 'n');
    $pdf->SetXY(55, 55);
    $pdf->Write(0, '/');
    
    // Seconda riga riferimento
    $pdf->SetXY(25, 62);
    $pdf->Write(0, 'n');
    $pdf->SetXY(35, 62);
    $pdf->Write(0, '/');
    $pdf->SetXY(45, 62);
    $pdf->Write(0, 'n');
    $pdf->SetXY(55, 62);
    $pdf->Write(0, '/');
    
    // 8) Codice EER
    $pdf->SetXY(75, 25);
    $pdf->Write(0, implode(', ', $cerCodes));
    
    // 9) Provenienza - Speciale
    $pdf->SetXY(75, 35);
    $pdf->Write(0, 'X');
    
    // 10) Descrizione del rifiuto
    $pdf->SetXY(75, 45);
    $pdf->Write(0, implode('; ', $descriptions));
    
    // 11) Caratteristica di Pericolo
    $pdf->SetXY(75, 60);
    $pdf->Write(0, $hasDangerous ? 'HP' : '');
    
    // 12) Stato fisico
    $pdf->SetXY(75, 70);
    $pdf->Write(0, 'S');
    
    // 13) Quantità
    $pdf->SetXY(75, 80);
    $pdf->Write(0, number_format($totalQuantity, 2));
    
    // 15) Destinato a - R1
    $pdf->SetXY(75, 90);
    $pdf->Write(0, 'X');
    
    // 16) Categoria AEE
    $pdf->SetXY(75, 100);
    $pdf->Write(0, 'AEE');
    
    // 17) Veicolo Fuori Uso
    $pdf->SetXY(75, 110);
    $pdf->Write(0, count($vehicles));
    
    // 19) Materiale
    $pdf->SetXY(75, 125);
    $pdf->Write(0, 'Rifiuti autodemolizioni');
    
    // 21) Quantità Kg
    $pdf->SetXY(75, 135);
    $pdf->Write(0, number_format($totalWeight, 2));
    
    // 22) Num. Formulario
    $pdf->SetXY(150, 25);
    $pdf->Write(0, 'FIR/' . $progressivoFormattato);
    
    // 23) Data inizio trasporto
    $pdf->SetXY(150, 35);
    $pdf->Write(0, $dataInizioTrasporto);
    
    // 24) Data fine trasporto
    $pdf->SetXY(150, 50);
    $pdf->Write(0, $dataRegistrazione);
    
    // 25) Peso verificato a destino
    $pdf->SetXY(150, 60);
    $pdf->Write(0, number_format($totalWeight, 2));
    
    // 30) Denominazione Produttore
    $pdf->SetXY(150, 80);
    $pdf->Write(0, $datiAzienda['nome']);
    
    // 31) Codice fiscale Produttore
    $pdf->SetXY(150, 90);
    $pdf->Write(0, $datiAzienda['codice_fiscale']);
    
    // 32) Indirizzo/luogo di produzione
    $pdf->SetXY(150, 100);
    $pdf->Write(0, 'Sede operativa');
    
    // 33) Denominazione Trasportatore
    $pdf->SetXY(220, 25);
    $pdf->Write(0, 'Trasporto interno');
    
    // 34) Codice fiscale Trasportatore
    $pdf->SetXY(220, 35);
    $pdf->Write(0, $datiAzienda['codice_fiscale']);
    
    // 35) N. Iscrizione Albo
    $pdf->SetXY(220, 45);
    $pdf->Write(0, 'AUT/2023/001');
    
    // 36) Denominazione Destinatario
    $pdf->SetXY(220, 65);
    $pdf->Write(0, 'Centro di trattamento autorizzato');
    
    // 37) Codice fiscale Destinatario
    $pdf->SetXY(220, 75);
    $pdf->Write(0, '12345678901');
    
    // 38) N. Autorizzazione Destinatario
    $pdf->SetXY(220, 85);
    $pdf->Write(0, 'AUT/2023/002');
    
    // 42) Annotazioni
    $pdf->SetXY(25, 160);
    $pdf->Write(0, 'Registro automatico generato per periodo ' . date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate)));
    
    return $pdf->Output('S');
}
?> 