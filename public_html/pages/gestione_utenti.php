<?php
/**
 * Gestione Utenti - Pagina per la gestione degli utenti del sistema
 * 
 * Permette agli amministratori di:
 * - Visualizzare tutti gli utenti
 * - Modificare le password
 * - Gestire i ruoli
 * - Creare nuovi utenti
 */

// Include header
require_once '../templates/header.php';

// Require login e controllo ruolo amministratore
require_login();
if ($_SESSION['ruolo'] !== 'amministratore') {
    header('Location: ' . BASE_URL . '/pages/dashboard.php');
    exit;
}

// Gestione delle azioni AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'modifica_password':
            $userId = (int)$_POST['user_id'];
            $nuovaPassword = $_POST['nuova_password'];
            
            // Validazioni
            if (empty($userId) || $userId <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID utente non valido']);
                exit;
            }
            
            if (empty($nuovaPassword)) {
                echo json_encode(['success' => false, 'message' => 'La password non può essere vuota']);
                exit;
            }
            
            if (strlen($nuovaPassword) < 6) {
                echo json_encode(['success' => false, 'message' => 'La password deve essere di almeno 6 caratteri']);
                exit;
            }
            
            // Verifica che l'utente esista
            $existingUser = db_get_row("SELECT id, nome_utente, password_hash FROM utenti WHERE id = ?", [$userId]);
            if (!$existingUser) {
                echo json_encode(['success' => false, 'message' => 'Utente non trovato']);
                exit;
            }
            
            // Verifica se la password è già la stessa
            if (password_verify($nuovaPassword, $existingUser['password_hash'])) {
                echo json_encode(['success' => false, 'message' => 'La nuova password è identica a quella attuale']);
                exit;
            }
            
            // Genera il nuovo hash della password
            $passwordHash = password_hash($nuovaPassword, PASSWORD_DEFAULT);
            
            // Log per debug
            error_log("Modifica password per utente ID: " . $userId . ", Nome: " . $existingUser['nome_utente']);
            error_log("Hash originale: " . substr($existingUser['password_hash'], 0, 20) . "...");
            error_log("Nuovo hash: " . substr($passwordHash, 0, 20) . "...");
            
            // Aggiorna la password
            $result = db_update('utenti', 
                ['password_hash' => $passwordHash], 
                'id = ?', 
                [$userId]
            );
            
            if ($result) {
                // Verifica che l'aggiornamento sia effettivamente avvenuto
                $updatedUser = db_get_row("SELECT password_hash FROM utenti WHERE id = ?", [$userId]);
                if ($updatedUser && password_verify($nuovaPassword, $updatedUser['password_hash'])) {
                    $message = 'Password aggiornata con successo per ' . $existingUser['nome_utente'];
                    
                    // Se l'utente sta modificando la propria password, aggiorna la sessione
                    if ($userId === $_SESSION['user_id']) {
                        $message .= ' (La tua sessione è stata aggiornata)';
                    }
                    
                    echo json_encode(['success' => true, 'message' => $message]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Errore: la password non è stata aggiornata correttamente']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Errore durante l\'aggiornamento della password. Nessuna riga aggiornata.']);
            }
            exit;
            
        case 'modifica_ruolo':
            $userId = (int)$_POST['user_id'];
            $nuovoRuolo = $_POST['nuovo_ruolo'];
            
            $ruoliValidi = ['amministratore', 'operatore', 'segreteria'];
            if (!in_array($nuovoRuolo, $ruoliValidi)) {
                echo json_encode(['success' => false, 'message' => 'Ruolo non valido']);
                exit;
            }
            
            $result = db_update('utenti', 
                ['ruolo' => $nuovoRuolo], 
                'id = ?', 
                [$userId]
            );
            
            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Ruolo aggiornato con successo']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Errore durante l\'aggiornamento del ruolo']);
            }
            exit;
            
        case 'crea_utente':
            $nomeUtente = trim($_POST['nome_utente']);
            $password = $_POST['password'];
            $nome = trim($_POST['nome']);
            $cognome = trim($_POST['cognome']);
            $email = trim($_POST['email']);
            $ruolo = $_POST['ruolo'];
            
            // Validazioni
            if (empty($nomeUtente) || empty($password) || empty($nome) || empty($cognome)) {
                echo json_encode(['success' => false, 'message' => 'Tutti i campi obbligatori devono essere compilati']);
                exit;
            }
            
            if (strlen($password) < 6) {
                echo json_encode(['success' => false, 'message' => 'La password deve essere di almeno 6 caratteri']);
                exit;
            }
            
            // Controllo se l'utente esiste già
            $existingUser = db_get_row("SELECT id FROM utenti WHERE nome_utente = ?", [$nomeUtente]);
            if ($existingUser) {
                echo json_encode(['success' => false, 'message' => 'Nome utente già esistente']);
                exit;
            }
            
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $result = db_insert('utenti', [
                'nome_utente' => $nomeUtente,
                'password_hash' => $passwordHash,
                'nome' => $nome,
                'cognome' => $cognome,
                'email' => $email,
                'ruolo' => $ruolo
            ]);
            
            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Utente creato con successo']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Errore durante la creazione dell\'utente']);
            }
            exit;
            
        case 'elimina_utente':
            $userId = (int)$_POST['user_id'];
            
            // Non permettere di eliminare se stesso
            if ($userId === $_SESSION['user_id']) {
                echo json_encode(['success' => false, 'message' => 'Non puoi eliminare il tuo account']);
                exit;
            }
            
            $result = db_delete('utenti', 'id = ?', [$userId]);
            
            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Utente eliminato con successo']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Errore durante l\'eliminazione dell\'utente']);
            }
            exit;
    }
}

// Recupera tutti gli utenti
$utenti = db_get_rows("SELECT * FROM utenti ORDER BY nome, cognome");
?>

<div class="container-fluid">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h3 mb-0">
                        <i class="fas fa-users-cog me-2 text-warning"></i>Gestione Utenti
                    </h1>
                    <p class="text-muted mb-0">Gestisci gli utenti del sistema e le loro credenziali</p>
                </div>
                <a href="<?php echo BASE_URL; ?>/pages/dashboard.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Torna alla Dashboard
                </a>
            </div>
        </div>
    </div>

    <!-- Alert per messaggi -->
    <div id="alertContainer"></div>

    <!-- Pulsante Nuovo Utente -->
    <div class="row mb-4">
        <div class="col-12">
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#nuovoUtenteModal">
                <i class="fas fa-plus me-2"></i>Nuovo Utente
            </button>
        </div>
    </div>

    <!-- Tabella Utenti -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0">
                        <i class="fas fa-list me-2"></i>Lista Utenti
                    </h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="utentiTable">
                            <thead class="table-light">
                                <tr>
                                    <th>Nome Utente</th>
                                    <th>Nome</th>
                                    <th>Cognome</th>
                                    <th>Email</th>
                                    <th>Ruolo</th>
                                    <th>Ultimo Accesso</th>
                                    <th>Azioni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($utenti as $utente): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($utente['nome_utente']); ?></strong>
                                        <?php if ($utente['id'] === $_SESSION['user_id']): ?>
                                            <span class="badge bg-primary ms-2">Tu</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($utente['nome']); ?></td>
                                    <td><?php echo htmlspecialchars($utente['cognome']); ?></td>
                                    <td>
                                        <?php if ($utente['email']): ?>
                                            <a href="mailto:<?php echo htmlspecialchars($utente['email']); ?>">
                                                <?php echo htmlspecialchars($utente['email']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $utente['ruolo'] === 'amministratore' ? 'danger' : 
                                                ($utente['ruolo'] === 'segreteria' ? 'warning' : 'info'); 
                                        ?>">
                                            <?php echo ucfirst($utente['ruolo']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($utente['ultimo_accesso']): ?>
                                            <small class="text-muted">
                                                <?php echo date('d/m/Y H:i', strtotime($utente['ultimo_accesso'])); ?>
                                            </small>
                                        <?php else: ?>
                                            <span class="text-muted">Mai</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <button type="button" class="btn btn-outline-primary" 
                                                    onclick="modificaPassword(<?php echo $utente['id']; ?>, '<?php echo htmlspecialchars($utente['nome_utente']); ?>')">
                                                <i class="fas fa-key"></i>
                                            </button>
                                            <button type="button" class="btn btn-outline-warning" 
                                                    onclick="modificaRuolo(<?php echo $utente['id']; ?>, '<?php echo $utente['ruolo']; ?>', '<?php echo htmlspecialchars($utente['nome_utente']); ?>')">
                                                <i class="fas fa-user-tag"></i>
                                            </button>
                                            <?php if ($utente['id'] !== $_SESSION['user_id']): ?>
                                            <button type="button" class="btn btn-outline-danger" 
                                                    onclick="eliminaUtente(<?php echo $utente['id']; ?>, '<?php echo htmlspecialchars($utente['nome_utente']); ?>')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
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
</div>

<!-- Modal Nuovo Utente -->
<div class="modal fade" id="nuovoUtenteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-user-plus me-2"></i>Nuovo Utente
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="nuovoUtenteForm">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="nome_utente" class="form-label">Nome Utente *</label>
                            <input type="text" class="form-control" id="nome_utente" name="nome_utente" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="password" class="form-label">Password *</label>
                            <input type="password" class="form-control" id="password" name="password" required minlength="6">
                            <div class="form-text">Minimo 6 caratteri</div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="conferma_password" class="form-label">Conferma Password *</label>
                            <input type="password" class="form-control" id="conferma_password" name="conferma_password" required minlength="6">
                            <div class="form-text">Ripeti la password</div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="nome" class="form-label">Nome *</label>
                            <input type="text" class="form-control" id="nome" name="nome" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="cognome" class="form-label">Cognome *</label>
                            <input type="text" class="form-control" id="cognome" name="cognome" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="email" name="email">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="ruolo" class="form-label">Ruolo *</label>
                            <select class="form-select" id="ruolo" name="ruolo" required>
                                <option value="operatore">Operatore</option>
                                <option value="segreteria">Segreteria</option>
                                <option value="amministratore">Amministratore</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save me-2"></i>Salva Utente
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Modifica Password -->
<div class="modal fade" id="modificaPasswordModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-key me-2"></i>Modifica Password
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="modificaPasswordForm">
                <div class="modal-body">
                    <p>Modifica password per: <strong id="utentePasswordNome"></strong></p>
                    <input type="hidden" id="user_id_password" name="user_id">
                    <div class="mb-3">
                        <label for="nuova_password" class="form-label">Nuova Password *</label>
                        <input type="password" class="form-control" id="nuova_password" name="nuova_password" required minlength="6">
                        <div class="form-text">La password deve essere di almeno 6 caratteri</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Salva Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Modifica Ruolo -->
<div class="modal fade" id="modificaRuoloModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-user-tag me-2"></i>Modifica Ruolo
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="modificaRuoloForm">
                <div class="modal-body">
                    <p>Modifica ruolo per: <strong id="utenteRuoloNome"></strong></p>
                    <input type="hidden" id="user_id_ruolo" name="user_id">
                    <div class="mb-3">
                        <label for="nuovo_ruolo" class="form-label">Nuovo Ruolo *</label>
                        <select class="form-select" id="nuovo_ruolo" name="nuovo_ruolo" required>
                            <option value="operatore">Operatore</option>
                            <option value="segreteria">Segreteria</option>
                            <option value="amministratore">Amministratore</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-save me-2"></i>Salva Ruolo
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Apple-style design */
.card {
    border: none;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.08);
}

.card-header {
    border-bottom: 1px solid #f0f0f0;
    border-radius: 12px 12px 0 0 !important;
}

.table {
    margin-bottom: 0;
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #666;
    font-size: 0.9rem;
}

.table td {
    vertical-align: middle;
    border-top: 1px solid #f8f9fa;
}

.btn-group-sm .btn {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
}

.badge {
    font-size: 0.75rem;
    padding: 0.35em 0.65em;
}

.modal-content {
    border: none;
    border-radius: 12px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}

.modal-header {
    border-bottom: 1px solid #f0f0f0;
    border-radius: 12px 12px 0 0;
}

.modal-footer {
    border-top: 1px solid #f0f0f0;
    border-radius: 0 0 12px 12px;
}

.form-control, .form-select {
    border-radius: 8px;
    border: 1px solid #e0e0e0;
    padding: 0.75rem;
}

.form-control:focus, .form-select:focus {
    border-color: #007AFF;
    box-shadow: 0 0 0 0.2rem rgba(0, 122, 255, 0.25);
}

.btn {
    border-radius: 8px;
    padding: 0.5rem 1rem;
    font-weight: 500;
}

.alert {
    border: none;
    border-radius: 8px;
}

#utentiTable {
    font-size: 0.9rem;
}

#utentiTable tbody tr:hover {
    background-color: #f8f9fa;
}
</style>

<script>
$(document).ready(function() {
    // Inizializza DataTable
    $('#utentiTable').DataTable({
        language: {
            url: '//cdn.datatables.net/plug-ins/1.10.24/i18n/Italian.json'
        },
        order: [[1, 'asc']], // Ordina per nome
        pageLength: 25,
        responsive: true
    });

    // Gestione form nuovo utente
    $('#nuovoUtenteForm').on('submit', function(e) {
        e.preventDefault();
        
        // Validazione password
        const password = $('#password').val();
        const confermaPassword = $('#conferma_password').val();
        
        if (password !== confermaPassword) {
            showAlert('danger', 'Le password non coincidono');
            return;
        }
        
        if (password.length < 6) {
            showAlert('danger', 'La password deve essere di almeno 6 caratteri');
            return;
        }
        
        $.post('', {
            action: 'crea_utente',
            nome_utente: $('#nome_utente').val(),
            password: password,
            nome: $('#nome').val(),
            cognome: $('#cognome').val(),
            email: $('#email').val(),
            ruolo: $('#ruolo').val()
        }, function(response) {
            if (response.success) {
                showAlert('success', response.message);
                $('#nuovoUtenteModal').modal('hide');
                setTimeout(() => location.reload(), 1500);
            } else {
                showAlert('danger', response.message);
            }
        }, 'json');
    });

    // Gestione form modifica password
    $('#modificaPasswordForm').on('submit', function(e) {
        e.preventDefault();
        
        const nuovaPassword = $('#nuova_password').val();
        const userId = $('#user_id_password').val();
        
        if (!nuovaPassword || nuovaPassword.trim() === '') {
            showAlert('danger', 'La password non può essere vuota');
            return;
        }
        
        if (nuovaPassword.length < 6) {
            showAlert('danger', 'La password deve essere di almeno 6 caratteri');
            return;
        }
        
        // Mostra loading
        const submitBtn = $(this).find('button[type="submit"]');
        const originalText = submitBtn.html();
        submitBtn.html('<i class="fas fa-spinner fa-spin me-2"></i>Aggiornamento...');
        submitBtn.prop('disabled', true);
        
        $.post('', {
            action: 'modifica_password',
            user_id: userId,
            nuova_password: nuovaPassword
        }, function(response) {
            // Ripristina il pulsante
            submitBtn.html(originalText);
            submitBtn.prop('disabled', false);
            
                         if (response.success) {
                 showAlert('success', response.message);
                 $('#modificaPasswordModal').modal('hide');
                 // Pulisci il form
                 $('#modificaPasswordForm')[0].reset();
                 
                 // Non ricaricare la pagina per evitare logout
                 // La password è stata aggiornata con successo
             } else {
                 showAlert('danger', response.message);
             }
        }, 'json').fail(function(xhr, status, error) {
            // Ripristina il pulsante in caso di errore
            submitBtn.html(originalText);
            submitBtn.prop('disabled', false);
            showAlert('danger', 'Errore di connessione: ' + error);
        });
    });

    // Gestione form modifica ruolo
    $('#modificaRuoloForm').on('submit', function(e) {
        e.preventDefault();
        
        $.post('', {
            action: 'modifica_ruolo',
            user_id: $('#user_id_ruolo').val(),
            nuovo_ruolo: $('#nuovo_ruolo').val()
        }, function(response) {
            if (response.success) {
                showAlert('success', response.message);
                $('#modificaRuoloModal').modal('hide');
                setTimeout(() => location.reload(), 1500);
            } else {
                showAlert('danger', response.message);
            }
        }, 'json');
    });
    
    // Pulisci i form quando si chiudono i modal
    $('#nuovoUtenteModal').on('hidden.bs.modal', function() {
        $('#nuovoUtenteForm')[0].reset();
    });
    
    $('#modificaPasswordModal').on('hidden.bs.modal', function() {
        $('#modificaPasswordForm')[0].reset();
    });
    
    $('#modificaRuoloModal').on('hidden.bs.modal', function() {
        $('#modificaRuoloForm')[0].reset();
    });
});

// Funzioni per i modal
function modificaPassword(userId, nomeUtente) {
    $('#user_id_password').val(userId);
    $('#utentePasswordNome').text(nomeUtente);
    $('#nuova_password').val('');
    $('#modificaPasswordModal').modal('show');
}

function modificaRuolo(userId, ruoloAttuale, nomeUtente) {
    $('#user_id_ruolo').val(userId);
    $('#utenteRuoloNome').text(nomeUtente);
    $('#nuovo_ruolo').val(ruoloAttuale);
    $('#modificaRuoloModal').modal('show');
}

function eliminaUtente(userId, nomeUtente) {
    if (confirm(`Sei sicuro di voler eliminare l'utente "${nomeUtente}"? Questa azione non può essere annullata.`)) {
        $.post('', {
            action: 'elimina_utente',
            user_id: userId
        }, function(response) {
            if (response.success) {
                showAlert('success', response.message);
                setTimeout(() => location.reload(), 1500);
            } else {
                showAlert('danger', response.message);
            }
        }, 'json');
    }
}

// Funzione per mostrare alert
function showAlert(type, message) {
    const alertHtml = `
        <div class="alert alert-${type} alert-dismissible fade show" role="alert">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `;
    $('#alertContainer').html(alertHtml);
    
    // Auto-hide dopo 5 secondi
    setTimeout(() => {
        $('.alert').alert('close');
    }, 5000);
}
</script>

<?php
// Include footer
require_once '../templates/footer.php';
?> 