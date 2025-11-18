<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

// Verifica autenticazione
if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

// Verifica permessi
if (!in_array($_SESSION['ruolo'], ['admin', 'segreteria', 'operatore'])) {
    header('Location: ../index.php');
    exit;
}

$pageTitle = "Gestione Documenti FIR";
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - Autodemolizioni</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/bonifica.css" rel="stylesheet">
    <style>
        .fir-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border: 1px solid #e0e0e0;
        }
        
        .fir-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(0,0,0,0.15);
        }
        
        .fir-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1rem;
            border-radius: 12px 12px 0 0;
        }
        
        .fir-body {
            padding: 1.5rem;
        }
        
        .fir-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-weight: 500;
        }
        
        .fir-badge.iniziale {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .fir-badge.finale {
            background: #e8f5e8;
            color: #388e3c;
        }
        
        .fir-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
        }
        
        .btn-fir {
            flex: 1;
            padding: 0.5rem;
            border-radius: 8px;
            text-decoration: none;
            text-align: center;
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }
        
        .btn-view {
            background: #f8f9fa;
            color: #495057;
            border: 1px solid #dee2e6;
        }
        
        .btn-view:hover {
            background: #e9ecef;
            color: #212529;
        }
        
        .btn-download {
            background: #007bff;
            color: white;
        }
        
        .btn-download:hover {
            background: #0056b3;
            color: white;
        }
        
        .filters-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-left: 4px solid #667eea;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: #6c757d;
            font-size: 0.875rem;
        }
    </style>
</head>
<body>
    <?php include '../templates/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <main class="col-12 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-file-pdf text-primary me-2"></i>
                        Gestione Documenti FIR
                    </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="pesature_destino.php" class="btn btn-outline-primary">
                            <i class="fas fa-weight me-1"></i>
                            Pesature a Destino
                        </a>
                    </div>
                </div>
                
                <?php
                // Statistiche
                $stats = db_get_row("
                    SELECT 
                        COUNT(*) as totale,
                        SUM(CASE WHEN tipo_fir = 'iniziale' THEN 1 ELSE 0 END) as iniziali,
                        SUM(CASE WHEN tipo_fir = 'finale' THEN 1 ELSE 0 END) as finali
                    FROM documenti_fir
                ");
                ?>
                
                <div class="stats-cards">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $stats['totale'] ?? 0; ?></div>
                        <div class="stat-label">Documenti Totali</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $stats['iniziali'] ?? 0; ?></div>
                        <div class="stat-label">FIR Iniziali</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $stats['finali'] ?? 0; ?></div>
                        <div class="stat-label">FIR Finali</div>
                    </div>
                </div>
                
                <!-- Filtri -->
                <div class="filters-section">
                    <div class="row">
                        <div class="col-md-3">
                            <label for="filterTipo" class="form-label">Tipo FIR</label>
                            <select class="form-select" id="filterTipo">
                                <option value="">Tutti</option>
                                <option value="iniziale">Iniziale</option>
                                <option value="finale">Finale</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="filterData" class="form-label">Data</label>
                            <input type="date" class="form-control" id="filterData">
                        </div>
                        <div class="col-md-3">
                            <label for="filterNumero" class="form-label">Numero FIR</label>
                            <input type="text" class="form-control" id="filterNumero" placeholder="Cerca numero FIR...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">&nbsp;</label>
                            <button class="btn btn-primary w-100" onclick="loadFirDocuments()">
                                <i class="fas fa-search me-1"></i>
                                Cerca
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Lista documenti FIR -->
                <div id="firDocumentsContainer">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Caricamento...</span>
                        </div>
                        <p class="mt-2 text-muted">Caricamento documenti FIR...</p>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <!-- Modal Visualizzazione FIR -->
    <div class="modal fade" id="firViewModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-file-pdf text-danger me-2"></i>
                        Visualizzazione Documento FIR
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="firViewContent">
                        <div class="text-center py-5">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Caricamento...</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Chiudi</button>
                    <a href="#" class="btn btn-primary" id="downloadFirBtn" download>
                        <i class="fas fa-download me-1"></i>
                        Scarica
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Carica documenti FIR al caricamento della pagina
        document.addEventListener('DOMContentLoaded', function() {
            loadFirDocuments();
        });
        
        function loadFirDocuments() {
            const filterTipo = document.getElementById('filterTipo').value;
            const filterData = document.getElementById('filterData').value;
            const filterNumero = document.getElementById('filterNumero').value;
            
            fetch('documenti_fir_ajax.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=getFirDocuments&tipo=${filterTipo}&data=${filterData}&numero=${filterNumero}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayFirDocuments(data.documents);
                } else {
                    showError(data.message);
                }
            })
            .catch(error => {
                console.error('Errore:', error);
                showError('Errore durante il caricamento dei documenti');
            });
        }
        
        function displayFirDocuments(documents) {
            const container = document.getElementById('firDocumentsContainer');
            
            if (documents.length === 0) {
                container.innerHTML = `
                    <div class="text-center py-5">
                        <i class="fas fa-file-pdf text-muted" style="font-size: 3rem;"></i>
                        <h5 class="mt-3 text-muted">Nessun documento FIR trovato</h5>
                        <p class="text-muted">Non ci sono documenti FIR che corrispondono ai criteri di ricerca.</p>
                    </div>
                `;
                return;
            }
            
            const documentsHtml = documents.map(doc => `
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="fir-card">
                        <div class="fir-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-0">FIR ${doc.numero_fir}</h6>
                                    <small>${doc.data_fir}</small>
                                </div>
                                <span class="fir-badge ${doc.tipo_fir}">
                                    ${doc.tipo_fir === 'iniziale' ? 'Iniziale' : 'Finale'}
                                </span>
                            </div>
                        </div>
                        <div class="fir-body">
                            <div class="mb-2">
                                <strong>Movimento:</strong> ${doc.movimento_info || 'N/A'}
                            </div>
                            <div class="mb-2">
                                <strong>Operatore:</strong> ${doc.operatore_nome}
                            </div>
                            <div class="mb-2">
                                <strong>File:</strong> ${doc.file_name}
                            </div>
                            <div class="mb-2">
                                <strong>Dimensione:</strong> ${formatFileSize(doc.file_size)}
                            </div>
                            <div class="fir-actions">
                                <button class="btn-fir btn-view" onclick="viewFirDocument(${doc.id})">
                                    <i class="fas fa-eye me-1"></i>
                                    Visualizza
                                </button>
                                <a href="../uploads/documenti/fir/${doc.file_path}" class="btn-fir btn-download" download>
                                    <i class="fas fa-download me-1"></i>
                                    Scarica
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            `).join('');
            
            container.innerHTML = `
                <div class="row">
                    ${documentsHtml}
                </div>
            `;
        }
        
        function viewFirDocument(docId) {
            const modal = new bootstrap.Modal(document.getElementById('firViewModal'));
            const content = document.getElementById('firViewContent');
            const downloadBtn = document.getElementById('downloadFirBtn');
            
            content.innerHTML = `
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Caricamento...</span>
                    </div>
                </div>
            `;
            
            fetch('documenti_fir_ajax.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=getFirDocument&id=${docId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const doc = data.document;
                    const fileUrl = `../uploads/documenti/fir/${doc.file_path}`;
                    
                    if (doc.file_type.startsWith('image/')) {
                        content.innerHTML = `
                            <div class="text-center">
                                <img src="${fileUrl}" class="img-fluid" alt="Documento FIR">
                            </div>
                        `;
                    } else {
                        content.innerHTML = `
                            <iframe src="${fileUrl}" width="100%" height="600px" frameborder="0"></iframe>
                        `;
                    }
                    
                    downloadBtn.href = fileUrl;
                    downloadBtn.download = doc.file_name;
                } else {
                    content.innerHTML = `
                        <div class="text-center py-5">
                            <i class="fas fa-exclamation-triangle text-warning" style="font-size: 3rem;"></i>
                            <h5 class="mt-3 text-warning">Errore</h5>
                            <p class="text-muted">${data.message}</p>
                        </div>
                    `;
                }
            })
            .catch(error => {
                console.error('Errore:', error);
                content.innerHTML = `
                    <div class="text-center py-5">
                        <i class="fas fa-exclamation-triangle text-danger" style="font-size: 3rem;"></i>
                        <h5 class="mt-3 text-danger">Errore</h5>
                        <p class="text-muted">Errore durante il caricamento del documento.</p>
                    </div>
                `;
            });
            
            modal.show();
        }
        
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
        
        function showError(message) {
            const container = document.getElementById('firDocumentsContainer');
            container.innerHTML = `
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    ${message}
                </div>
            `;
        }
    </script>
</body>
</html> 