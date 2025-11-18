<?php
/**
 * Script di debug per verificare i documenti nel database
 */

require_once 'includes/config.php';
require_once 'includes/db.php';

echo "<h2>Debug Certificati nel Database</h2>";

try {
    // Verifica tutti i tipi di documento presenti
    echo "<h3>1. Tutti i tipi di documento presenti:</h3>";
    $tipi_documento = db_get_rows("SELECT DISTINCT tipo_documento, COUNT(*) as count FROM documenti GROUP BY tipo_documento ORDER BY count DESC");
    
    if ($tipi_documento) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Tipo Documento</th><th>Quantità</th></tr>";
        foreach ($tipi_documento as $tipo) {
            $icon = ($tipo['tipo_documento'] === 'certificato_rottamazione') ? "✅" : "•";
            echo "<tr><td>$icon {$tipo['tipo_documento']}</td><td>{$tipo['count']}</td></tr>";
        }
        echo "</table>";
    }
    
    // Verifica tutti i documenti con dettagli
    echo "<h3>2. Tutti i documenti caricati:</h3>";
    $tutti_documenti = db_get_rows("
        SELECT d.*, v.targa, v.marca, v.modello 
        FROM documenti d 
        LEFT JOIN veicoli v ON d.veicolo_id = v.id 
        ORDER BY d.data_creazione DESC
    ");
    
    if ($tutti_documenti) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%; font-size: 12px;'>";
        echo "<tr><th>ID</th><th>Veicolo ID</th><th>Targa</th><th>Tipo</th><th>File Path</th><th>Note</th><th>Data Creazione</th></tr>";
        foreach ($tutti_documenti as $doc) {
            $highlight = ($doc['tipo_documento'] === 'certificato_rottamazione') ? "background-color: #d4edda;" : "";
            echo "<tr style='$highlight'>";
            echo "<td>{$doc['id']}</td>";
            echo "<td>{$doc['veicolo_id']}</td>";
            echo "<td>{$doc['targa']}</td>";
            echo "<td><strong>{$doc['tipo_documento']}</strong></td>";
            echo "<td>{$doc['file_path']}</td>";
            echo "<td>" . substr($doc['note'], 0, 50) . "...</td>";
            echo "<td>{$doc['data_creazione']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // Verifica specifica per certificati di demolizione
    echo "<h3>3. Documenti che potrebbero essere certificati di demolizione:</h3>";
    $certificati_demolizione = db_get_rows("
        SELECT d.*, v.targa, v.marca, v.modello 
        FROM documenti d 
        LEFT JOIN veicoli v ON d.veicolo_id = v.id 
        WHERE d.tipo_documento IN ('certificato_demolizione', 'certificato_rottamazione', 'altro')
        AND (d.note LIKE '%demolizione%' OR d.note LIKE '%rottamazione%' OR d.file_path LIKE '%certificato%')
        ORDER BY d.data_creazione DESC
    ");
    
    if ($certificati_demolizione) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%; font-size: 12px;'>";
        echo "<tr><th>ID</th><th>Veicolo ID</th><th>Targa</th><th>Tipo</th><th>File Path</th><th>Note</th><th>Data Creazione</th></tr>";
        foreach ($certificati_demolizione as $doc) {
            $highlight = ($doc['tipo_documento'] === 'certificato_rottamazione') ? "background-color: #d4edda;" : "background-color: #fff3cd;";
            echo "<tr style='$highlight'>";
            echo "<td>{$doc['id']}</td>";
            echo "<td>{$doc['veicolo_id']}</td>";
            echo "<td>{$doc['targa']}</td>";
            echo "<td><strong>{$doc['tipo_documento']}</strong></td>";
            echo "<td>{$doc['file_path']}</td>";
            echo "<td>{$doc['note']}</td>";
            echo "<td>{$doc['data_creazione']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>Nessun documento trovato che potrebbe essere un certificato di demolizione.</p>";
    }
    
} catch (Exception $e) {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; margin: 10px 0;'>";
    echo "❌ <strong>Errore!</strong> " . $e->getMessage();
    echo "</div>";
}
?> 