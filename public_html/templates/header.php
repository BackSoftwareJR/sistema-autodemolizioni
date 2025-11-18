<?php
// ATTENZIONE: NON mettere nulla (neanche spazi) prima di questo tag

// Avvia l’output buffering per evitare invii accidentali di output
ob_start();

// Includi funzioni e connessione DB
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';

// Inizializza app (ad es. sessioni, controllo login, redirect se necessario)
init_app();

// Nome del file in esecuzione (per evidenziare menu attivo)
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?></title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">

    <!-- Page specific CSS -->
    <?php
    $css_file = __DIR__ . '/../assets/css/' . pathinfo($current_page, PATHINFO_FILENAME) . '.css';
    if (file_exists($css_file)):
    ?>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/<?php echo pathinfo($current_page, PATHINFO_FILENAME); ?>.css">
    <?php endif; ?>
</head>
<body>
<?php 
// Permetti accesso libero alla pagina serbatoi anche senza login
$allow_access = is_logged_in() || $current_page === 'serbatoi.php';
if ($allow_access && $current_page !== 'login.php'): 
?>
<header>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="<?php echo BASE_URL; ?>/pages/dashboard.php">
                <i class="fas fa-car-crash me-1"></i><span class="d-none d-sm-inline"><?php echo APP_NAME; ?></span><span class="d-inline d-sm-none">Gestionale</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                    data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false"
                    aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <!-- Dashboard -->
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($current_page === 'dashboard.php') ? 'active' : ''; ?>"
                           href="<?php echo BASE_URL; ?>/pages/dashboard.php">
                            <i class="fas fa-tachometer-alt me-1"></i> <span>Dashboard</span>
                        </a>
                    </li>
                    <!-- Servizi dropdown -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button"
                           data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-tools me-1"></i> <span>Servizi</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                            <?php
                            $services = [
                                'verifica.php'     => ['icon' => 'fa-search',      'label' => 'Verifica Veicolo'],
                                'registrazione.php'=> ['icon' => 'fa-clipboard-list','label' => 'Registrazione Veicolo'],
                                'bonifica.php'     => ['icon' => 'fa-recycle',     'label' => 'Bonifica'],
                                'smontaggio.php'   => ['icon' => 'fa-wrench',      'label' => 'Smontaggio'],
                                'stock.php'        => ['icon' => 'fa-boxes',       'label' => 'Stock Materiali'],
                                'uscita.php'       => ['icon' => 'fa-truck-loading','label' => 'Uscita Materiali'],
                                'reportistica.php' => ['icon' => 'fa-chart-bar',   'label' => 'Reportistica'],
                                'documenti.php'    => ['icon' => 'fa-file-alt',    'label' => 'Documenti'],
                                'pesocamion.php'   => ['icon' => 'fa-weight',      'label' => 'Peso Camion'],
                                'serbatoi.php'     => ['icon' => 'fa-gas-pump',    'label' => 'Serbatoi'],
                            ];
                            foreach ($services as $file => $info):
                            ?>
                                <li>
                                    <a class="dropdown-item <?php echo ($current_page === $file) ? 'active' : ''; ?>"
                                       href="<?php echo BASE_URL; ?>/pages/<?php echo $file; ?>">
                                        <i class="fas <?php echo $info['icon']; ?> me-1"></i>
                                        <?php echo $info['label']; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                </ul>
                <!-- Logout -->
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo BASE_URL; ?>/logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i> <span>Logout</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</header>
<?php endif; ?>

<main class="container mt-3 mt-md-4">
    <?php display_flash_message(); ?>
