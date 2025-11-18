<?php
/**
 * Save Bonifica Details page
 */

require_once '../templates/header.php';

// Initialize variables
$vehicleId = $_GET['veicolo_id'] ?? null;
$vehicle = null;
$bonifica = null;
$formData = [];
$errors = [];
$successMessage = '';

if (!$vehicleId) {
    $_SESSION['flash_message'] = ['type' => 'danger', 'message' => 'ID Veicolo mancante.'];
    header('Location: ' . BASE_URL . '/pages/bonifica.php');
    exit;
}

$vehicleId = (int)$vehicleId;
$vehicle = db_get_row("SELECT * FROM veicoli WHERE id = ?", [$vehicleId], 'i');

if (!$vehicle) {
    $_SESSION['flash_message'] = ['type' => 'danger', 'message' => 'Veicolo non trovato.'];
    header('Location: ' . BASE_URL . '/pages/bonifica.php');
    exit;
}

// Fetch existing bonifica data for this vehicle
$bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');

if (!$bonifica) {
    // This case should ideally not happen if bonifica.php always creates a record.
    // However, handle it gracefully, perhaps by initializing default values or redirecting.
    // For now, let's assume bonifica.php created the record.
    // If it didn't, we might need to create a new one here or show an error.
    // For simplicity, we'll assume $bonifica record exists from the previous step.
    // If not, some fields might be empty or default.
    $_SESSION['flash_message'] = ['type' => 'warning', 'message' => 'Dati di bonifica preliminari non trovati. Potrebbe essere necessario tornare alla pagina precedente.'];
    // Initialize $formData with defaults if $bonifica is null
    $formData = [
        'data_bonifica' => date('Y-m-d'),
        'note_aggiuntive' => '',
        'stato_bonifica' => 'Da Iniziare', // Default status
        // other fields from bonifiche table if needed for display or default
    ];
} else {
    $formData = [
        'data_bonifica' => $bonifica['data_bonifica'] ?? date('Y-m-d'),
        'note_aggiuntive' => $bonifica['note_aggiuntive'] ?? '',
        'stato_bonifica' => $bonifica['stato_bonifica'] ?? 'Da Iniziare',
        'verbale_path' => $bonifica['verbale_path'] ?? null,
    ];
}

// Define possible statuses for bonifica
$statiBonifica = [
    'Da Iniziare' => 'Da Iniziare',
    'In Corso' => 'In Corso',
    'Completata' => 'Completata',
    'Sospesa' => 'Sospesa',
    'Annullata' => 'Annullata'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salva_dettagli_bonifica'])) {
    // Verify CSRF token
    if (!verify_csrf_token($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $errors[] = 'Errore di sicurezza. Token CSRF non valido.';
    } else {
        $bonificaId = $_POST['bonifica_id'] ?? null; // From hidden input, if record exists
        $submittedVehicleId = (int)($_POST['veicolo_id'] ?? 0);

        if ($submittedVehicleId !== $vehicleId) {
            $errors[] = 'ID Veicolo non corrispondente.';
        } else {
            // Sanitize and prepare data from form
            $formData['data_bonifica'] = trim($_POST['data_bonifica'] ?? date('Y-m-d'));
            $formData['stato_bonifica'] = trim($_POST['stato_bonifica'] ?? 'Da Iniziare');
            $formData['note_aggiuntive'] = trim($_POST['note_aggiuntive'] ?? '');
            
            // Validate date
            if (empty($formData['data_bonifica'])) {
                $errors[] = 'La data di bonifica è obbligatoria.';
            } else {
                // Basic date format validation (YYYY-MM-DD)
                $d = DateTime::createFromFormat('Y-m-d', $formData['data_bonifica']);
                if (!($d && $d->format('Y-m-d') === $formData['data_bonifica'])) {
                    $errors[] = 'Formato data non valido. Usare YYYY-MM-DD.';
                }
            }

            // Validate status
            if (empty($formData['stato_bonifica']) || !array_key_exists($formData['stato_bonifica'], $statiBonifica)) {
                $errors[] = 'Lo stato di bonifica selezionato non è valido.';
            }

            // File upload handling for 'verbale'
            $currentVerbalePath = $bonifica['verbale_path'] ?? null;
            $newVerbalePath = $currentVerbalePath; // Assume current path unless new file uploaded

            if (isset($_FILES['verbale']) && $_FILES['verbale']['error'] == UPLOAD_ERR_OK) {
                $uploadDir = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/uploads/verbali/';
                if (!is_dir($uploadDir)) {
                    if (!mkdir($uploadDir, 0775, true)) {
                        $errors[] = 'Impossibile creare la cartella di destinazione per il verbale.';
                    }
                }

                if (empty($errors)) { // Proceed only if directory creation was successful or not needed
                    $originalFileName = basename($_FILES['verbale']['name']);
                    $fileExtension = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));
                    $safeFileName = uniqid('verbale_', true) . '.' . $fileExtension;
                    $targetFilePath = $uploadDir . $safeFileName;
                    
                    $allowedMimeTypes = ['application/pdf', 'image/jpeg', 'image/png'];
                    $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];
                    $maxFileSize = 5 * 1024 * 1024; // 5MB

                    if (in_array($_FILES['verbale']['type'], $allowedMimeTypes) && 
                        in_array($fileExtension, $allowedExtensions) && 
                        $_FILES['verbale']['size'] <= $maxFileSize) {
                        
                        if (move_uploaded_file($_FILES['verbale']['tmp_name'], $targetFilePath)) {
                            // Successfully uploaded new file, delete old one if it exists
                            if ($currentVerbalePath && file_exists($_SERVER['DOCUMENT_ROOT'] . '/' . $currentVerbalePath)) {
                                unlink($_SERVER['DOCUMENT_ROOT'] . '/' . $currentVerbalePath);
                            }
                            $newVerbalePath = 'uploads/verbali/' . $safeFileName; // Relative path for DB
                        } else {
                            $errors[] = 'Errore durante il caricamento del file verbale.';
                        }
                    } else {
                        $errors[] = 'File verbale non valido: tipo non consentito (solo PDF, JPG, PNG), estensione non valida, o file troppo grande (max 5MB).';
                    }
                }
            } elseif (isset($_FILES['verbale']) && $_FILES['verbale']['error'] != UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Errore nel caricamento del file verbale. Codice errore: ' . $_FILES['verbale']['error'];
            }

            if (empty($errors)) {
                $dbData = [
                    'data_bonifica' => $formData['data_bonifica'],
                    'stato_bonifica' => $formData['stato_bonifica'],
                    'note_aggiuntive' => $formData['note_aggiuntive'],
                    'verbale_path' => $newVerbalePath,
                    'operatore_id' => $_SESSION['user_id'] ?? 1, // Ensure user_id is in session
                    'data_modifica' => date('Y-m-d H:i:s')
                ];

                $result = false;
                if ($bonifica && isset($bonifica['id'])) {
                    // Update existing bonifica record
                    $result = db_update('bonifiche', $dbData, 'id = ? AND veicolo_id = ?', [$bonifica['id'], $vehicleId]);
                } else {
                    // This case implies no existing bonifica record, which might be an error in flow
                    // or a new bonifica entry if bonifica.php didn't create one.
                    // For now, we assume bonifica.php creates the initial record.
                    // If we needed to insert: 
                    // $dbData['veicolo_id'] = $vehicleId;
                    // $dbData['creato_da'] = $_SESSION['user_id'] ?? 1; // or use 'modificato_da'
                    // $dbData['data_creazione'] = date('Y-m-d H:i:s');
                    // $result = db_insert('bonifiche', $dbData);
                    // $bonificaId = $result; // Get new ID if insert returns it
                    $errors[] = 'Record di bonifica non trovato per l\'aggiornamento. Contattare supporto.';
                }

                if ($result) {
                    $summary = '<h4>Riepilogo Aggiornamenti Eseguiti:</h4><ul>';
                    $summary .= '<li><strong>Data Bonifica:</strong> ' . htmlspecialchars($dbData['data_bonifica']) . '</li>';
                    $summary .= '<li><strong>Stato Bonifica:</strong> ' . htmlspecialchars($dbData['stato_bonifica']) . '</li>';
                    if (!empty($dbData['note_aggiuntive'])) {
                        $summary .= '<li><strong>Note Aggiuntive:</strong> ' . nl2br(htmlspecialchars($dbData['note_aggiuntive'])) . '</li>';
                    }
                    if ($newVerbalePath !== $currentVerbalePath) {
                        if (!empty($newVerbalePath)) {
                            $summary .= '<li><strong>Verbale di Bonifica:</strong> Nuovo file caricato (' . basename($newVerbalePath) . ')</li>';
                        } else {
                            $summary .= '<li><strong>Verbale di Bonifica:</strong> File rimosso.</li>';
                        }
                    }
                    $summary .= '</ul>';

                    $_SESSION['flash_message'] = ['type' => 'success', 'message' => 'Dettagli bonifica salvati con successo.' . $summary];

                    // Redirect to prevent form resubmission and display flash message
                    redirect('pages/salva_bonifica.php?veicolo_id=' . $vehicleId);
                } else {
                    if (empty($errors)) { // If $result is false but no specific errors were added by file upload or validation
                         $errors[] = 'Errore durante il salvataggio dei dettagli della bonifica nel database.';
                    }
                }
            }
        }
    }

    if (!empty($errors)) {
        $_SESSION['flash_message'] = ['type' => 'danger', 'message' => implode('<br>', array_map('htmlspecialchars', $errors))];
    }
    // No redirect, stay on page to show messages and form with current (possibly updated) data.
}

?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <div class="card border-success mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-save me-2"></i>Salva Dettagli Bonifica</h5>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p><strong>Targa:</strong> <?php echo htmlspecialchars($vehicle['targa']); ?></p>
                            <p><strong>Telaio:</strong> <?php echo htmlspecialchars($vehicle['telaio']); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Marca:</strong> <?php echo htmlspecialchars($vehicle['marca']); ?></p>
                            <p><strong>Modello:</strong> <?php echo htmlspecialchars($vehicle['modello']); ?></p>
                        </div>
                    </div>

                    <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?veicolo_id=' . $vehicleId; ?>" enctype="multipart/form-data">
                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo get_csrf_token(); ?>">
                        <input type="hidden" name="veicolo_id" value="<?php echo $vehicleId; ?>">
                        <?php if ($bonifica && isset($bonifica['id'])): ?>
                            <input type="hidden" name="bonifica_id" value="<?php echo $bonifica['id']; ?>">
                        <?php endif; ?>

                        <div class="row">
                            <!-- Data Bonifica -->
                            <div class="col-md-6 mb-3">
                                <label for="data_bonifica" class="form-label"><strong>Data Bonifica</strong></label>
                                <input type="date" class="form-control form-control-lg" id="data_bonifica" name="data_bonifica" value="<?php echo htmlspecialchars($formData['data_bonifica']); ?>" required>
                            </div>

                            <!-- Stato Bonifica -->
                            <div class="col-md-6 mb-3">
                                <label for="stato_bonifica" class="form-label"><strong>Stato Bonifica</strong></label>
                                <select class="form-select form-select-lg" id="stato_bonifica" name="stato_bonifica" required>
                                    <?php foreach ($statiBonifica as $value => $label): ?>
                                        <option value="<?php echo $value; ?>" <?php echo ($formData['stato_bonifica'] == $value) ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Verbale Bonifica -->
                        <div class="mb-3">
                            <label for="verbale" class="form-label"><strong>Verbale di Bonifica</strong> (PDF, JPG, PNG)</label>
                            <input type="file" class="form-control form-control-lg" id="verbale" name="verbale" accept=".pdf,.jpg,.jpeg,.png">
                            <?php if (!empty($formData['verbale_path'])): ?>
                                <small class="form-text text-muted">
                                    File attuale: <a href="<?php echo BASE_URL . '/' . htmlspecialchars($formData['verbale_path']); ?>" target="_blank"><?php echo basename($formData['verbale_path']); ?></a>
                                </small>
                            <?php endif; ?>
                        </div>

                        <!-- Note Aggiuntive -->
                        <div class="mb-3">
                            <label for="note_aggiuntive" class="form-label"><strong>Note Aggiuntive</strong></label>
                            <textarea class="form-control form-control-lg" id="note_aggiuntive" name="note_aggiuntive" rows="4" placeholder="Inserisci eventuali note aggiuntive sulla bonifica..."><?php echo htmlspecialchars($formData['note_aggiuntive']); ?></textarea>
                        </div>

                        <hr class="my-4">

                        <div class="d-flex justify-content-between align-items-center">
                            <a href="<?php echo BASE_URL . '/pages/bonifica.php?id=' . $vehicleId; ?>" class="btn btn-outline-secondary btn-lg">
                                <i class="fas fa-arrow-left me-1"></i>Torna ai Materiali
                            </a>
                            <div>
                                <button type="submit" name="salva_dettagli_bonifica" class="btn btn-success btn-lg">
                                    <i class="fas fa-save me-1"></i>Salva Dettagli
                                </button>
                                <a href="<?php echo BASE_URL . '/pages/dashboard.php'; ?>" class="btn btn-primary btn-lg ms-2">
                                    <i class="fas fa-tasks me-1"></i>Torna al Flusso di Lavoro
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once '../templates/footer.php';
?>
