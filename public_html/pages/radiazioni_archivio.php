<?php
// Debug session info
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize app to ensure session is started
init_app();

// Check login status without redirecting
if (!is_logged_in()) {
    // If not logged in, show login form
    require_once '../templates/header.php';
    ?>
    <div class="container mt-4">
        <div class="card">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0">Accesso Richiesto</h5>
            </div>
            <div class="card-body">
                <p>È necessario effettuare l'accesso per visualizzare questa pagina.</p>
                <a href="login.php" class="btn btn-primary">Vai al Login</a>
            </div>
        </div>
    </div>
    <?php
    require_once '../templates/footer.php';
    exit;
}

// Gestione filtri e ricerca
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$date_from = isset($_GET['date_from']) ? sanitize($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? sanitize($_GET['date_to']) : '';

// Paginazione
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Costruisci la query
$whereClause = "r.stato = 'radiato'";
$params = [];

if (!empty($search)) {
    $whereClause .= " AND (v.targa LIKE ? OR v.telaio LIKE ? OR v.proprietario LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($date_from)) {
    $date_from_formatted = date('Y-m-d', strtotime($date_from));
    $whereClause .= " AND DATE(r.data_conferma) >= ?";
    $params[] = $date_from_formatted;
}

if (!empty($date_to)) {
    $date_to_formatted = date('Y-m-d', strtotime($date_to));
    $whereClause .= " AND DATE(r.data_conferma) <= ?";
    $params[] = $date_to_formatted;
}

// Conta il totale dei record
$count_query = "SELECT COUNT(*) as total FROM radiazioni r JOIN veicoli v ON r.veicolo_id = v.id WHERE $whereClause";
$count_result = db_get_row($count_query, $params);
$total_records = $count_result ? $count_result['total'] : 0;

// Calcola la paginazione
$total_pages = ceil($total_records / $per_page);
$page = min($page, max(1, $total_pages));

// Recupera i dati paginati
$query = "SELECT r.*, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.data_creazione,
          g.stato_targhe, g.file_prova
          FROM radiazioni r 
          JOIN veicoli v ON r.veicolo_id = v.id 
          LEFT JOIN gestione_targhe g ON v.id = g.veicolo_id
          WHERE $whereClause 
          ORDER BY r.data_conferma DESC
          LIMIT $per_page OFFSET $offset";

$radiazioni = db_get_rows($query, $params);

require_once '../templates/header.php';
?>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="h4 mb-0"><i class="fas fa-archive me-2"></i>Archivio Radiazioni</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="radiazione.php">Radiazioni</a></li>
                <li class="breadcrumb-item active" aria-current="page">Archivio</li>
            </ol>
        </nav>
    </div>
    
    <div class="card mb-4">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filtri di ricerca</h5>
        </div>
        <div class="card-body">
            <form method="get" class="row g-3">
                <div class="col-md-4">
                    <label for="search" class="form-label">Ricerca</label>
                    <input type="text" class="form-control" id="search" name="search" placeholder="Targa, telaio o proprietario..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-3">
                    <label for="date_from" class="form-label">Data da</label>
                    <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>">
                </div>
                <div class="col-md-3">
                    <label for="date_to" class="form-label">Data a</label>
                    <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <div class="d-grid gap-2 w-100">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search me-1"></i> Filtra
                        </button>
                        <?php if (!empty($search) || !empty($date_from) || !empty($date_to)): ?>
                        <a href="radiazioni_archivio.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times me-1"></i> Reset
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card mb-4">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-check-circle me-2"></i>Veicoli Radiati</h5>
            <span class="badge bg-light text-dark">Totale: <?php echo $total_records; ?></span>
        </div>
        <div class="card-body">
            <?php if ($radiazioni && count($radiazioni) > 0): ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Targa</th>
                            <th>Marca/Modello</th>
                            <th>Proprietario</th>
                            <th>Data radiazione</th>
                            <th>Stato targhe</th>
                            <th>Documenti</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($radiazioni as $r): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($r['targa']); ?></strong></td>
                            <td><?php echo htmlspecialchars($r['marca'] . ' ' . $r['modello']); ?></td>
                            <td><?php echo htmlspecialchars($r['proprietario']); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($r['data_conferma'])); ?></td>
                            <td>
                                <?php if ($r['stato_targhe']): ?>
                                    <span class="badge bg-success"><?php echo ucfirst($r['stato_targhe']); ?></span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">In attesa</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <?php if ($r['file_conferma']): ?>
                                    <a href="<?php echo BASE_URL; ?>/uploads/<?php echo $r['file_conferma']; ?>" target="_blank" class="btn btn-outline-primary" data-bs-toggle="tooltip" title="Documento PRA">
                                        <i class="fas fa-file-alt"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($r['file_prova']): ?>
                                    <a href="<?php echo BASE_URL; ?>/uploads/<?php echo $r['file_prova']; ?>" target="_blank" class="btn btn-outline-success" data-bs-toggle="tooltip" title="Prova targhe">
                                        <i class="fas fa-car-side"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <a href="targhe.php?veicolo_id=<?php echo $r['veicolo_id']; ?>" class="btn btn-outline-info" data-bs-toggle="tooltip" title="Gestisci targhe">
                                        <i class="fas fa-cog"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Paginazione" class="mt-4">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>" aria-label="Precedente">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>
                    
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?page=1&search=' . urlencode($search) . '&date_from=' . urlencode($date_from) . '&date_to=' . urlencode($date_to) . '">1</a></li>';
                        if ($start_page > 2) {
                            echo '<li class="page-item disabled"><a class="page-link" href="#">...</a></li>';
                        }
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++) {
                        echo '<li class="page-item ' . ($page == $i ? 'active' : '') . '"><a class="page-link" href="?page=' . $i . '&search=' . urlencode($search) . '&date_from=' . urlencode($date_from) . '&date_to=' . urlencode($date_to) . '">' . $i . '</a></li>';
                    }
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<li class="page-item disabled"><a class="page-link" href="#">...</a></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '&search=' . urlencode($search) . '&date_from=' . urlencode($date_from) . '&date_to=' . urlencode($date_to) . '">' . $total_pages . '</a></li>';
                    }
                    ?>
                    
                    <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>" aria-label="Successivo">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
            
            <?php else: ?>
            <div class="text-center py-5">
                <i class="fas fa-search fa-3x text-muted mb-3"></i>
                <p class="lead text-muted">Nessun veicolo radiato trovato con i criteri di ricerca specificati.</p>
                <?php if (!empty($search) || !empty($date_from) || !empty($date_to)): ?>
                <a href="radiazioni_archivio.php" class="btn btn-outline-primary">
                    <i class="fas fa-redo me-1"></i> Mostra tutti i veicoli radiati
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="text-center mb-4">
        <a href="radiazione.php" class="btn btn-primary">
            <i class="fas fa-arrow-left me-1"></i> Torna alla gestione radiazioni
        </a>
        <a href="dashboard.php" class="btn btn-secondary ms-2">
            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
        </a>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Inizializza i tooltip
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });
});
</script>
<?php require_once '../templates/footer.php'; ?> 