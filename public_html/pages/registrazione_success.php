<?php
/**
 * Pagina di successo per la registrazione veicolo
 */

// Include header pubblico
require_once '../templates/header_public.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow">
                <div class="card-body text-center py-5">
                    <div class="mb-4">
                        <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
                    </div>
                    <h3 class="mb-4">Registrazione Completata con Successo!</h3>
                    <p class="lead mb-4">
                        La tua richiesta di visura è stata inviata correttamente.<br>
                        Riceverai una email con gli aggiornamenti sullo stato della pratica.
                    </p>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Numero di pratica: <strong><?php echo isset($_GET['id']) ? htmlspecialchars($_GET['id']) : 'N/A'; ?></strong>
                    </div>
                    <p class="text-muted mb-4">
                        Puoi utilizzare questo numero per seguire lo stato della tua pratica.
                    </p>
                    <div class="d-grid gap-2 d-md-flex justify-content-md-center">
                        <a href="<?php echo BASE_URL; ?>/pages/registrazione_pubblica.php" class="btn btn-primary">
                            <i class="fas fa-plus-circle me-2"></i>Nuova Registrazione
                        </a>
                        <a href="<?php echo BASE_URL; ?>" class="btn btn-outline-secondary">
                            <i class="fas fa-home me-2"></i>Torna alla Home
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// Include footer pubblico
require_once '../templates/footer_public.php';
?> 