<?php
require_once '../includes/db.php';
require_once '../templates/header.php';
require_login();

// Query: veicoli che hanno completato la registrazione o sono radiati
$veicoli = db_get_rows("SELECT *, DATE_FORMAT(data_creazione, '%d/%m/%Y %H:%i') as data_formatted FROM veicoli WHERE stato IN ('registrato', 'radiato') ORDER BY data_creazione DESC");

?>
<div class="row mb-3">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <h2 class="h4 mb-0"><i class="fas fa-file-pdf me-2"></i>Certificati di Rottamazione</h2>
        <a href="../index.php" class="btn btn-outline-primary"><i class="fas fa-home me-1"></i>Dashboard principale</a>
    </div>
</div>
<div class="row mb-3">
    <div class="col-12">
        <div class="card">
            <div class="card-body py-3">
                <label for="searchCertificati" class="form-label mb-1">
                    <i class="fas fa-search me-1"></i>Ricerca veicolo
                </label>
                <div class="input-group input-group-lg">
                    <span class="input-group-text bg-primary text-white"><i class="fas fa-search"></i></span>
                    <input type="text" class="form-control" id="searchCertificati" placeholder="Targa, telaio, nome, modello, ecc...">
                </div>
                <small class="text-muted"><i class="fas fa-info-circle me-1"></i>La ricerca è istantanea su tutti i campi.</small>
            </div>
        </div>
    </div>
</div>
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>Veicoli registrati</h5>
                <div class="text-muted small" id="tableInfo">
                    Totale: <?php echo count($veicoli); ?> veicoli
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover table-bordered align-middle shadow-sm rounded" id="certificatiTable" style="background: #fff;">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center">Targa</th>
                                <th class="text-center">Telaio</th>
                                <th>Marca/Modello</th>
                                <th>Proprietario</th>
                                <th class="text-center">Registrato il</th>
                                <th class="text-center">Scarica Certificato</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($veicoli as $v): ?>
                            <tr>
                                <td class="text-center"><?php echo htmlspecialchars($v['targa']); ?></td>
                                <td class="text-center"><?php echo htmlspecialchars($v['telaio']); ?></td>
                                <td><?php echo htmlspecialchars($v['marca'] . ' ' . $v['modello']); ?></td>
                                <td><?php echo htmlspecialchars($v['nome'] . ' ' . $v['cognome']); ?></td>
                                <td class="text-center"><?php echo $v['data_formatted']; ?></td>
                                <td class="text-center">
                                    <a href="certificato_rottamazione.php?targa=<?php echo urlencode($v['targa']); ?>&veicolo_id=<?php echo urlencode($v['id']); ?>&pdf=1" class="btn btn-danger btn-sm" target="_blank">
                                        <i class="fas fa-file-pdf"></i> Scarica
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
// Ricerca istantanea su tutti i campi della tabella
const searchInput = document.getElementById('searchCertificati');
const table = document.getElementById('certificatiTable');
searchInput.addEventListener('input', function() {
    const value = this.value.toLowerCase();
    let rows = table.querySelectorAll('tbody tr');
    let visible = 0;
    rows.forEach(row => {
        let text = row.textContent.toLowerCase();
        if (text.includes(value)) {
            row.style.display = '';
            visible++;
        } else {
            row.style.display = 'none';
        }
    });
    document.getElementById('tableInfo').textContent = 'Trovati: ' + visible + ' veicoli';
});
</script>
<?php require_once '../templates/footer.php'; ?> 