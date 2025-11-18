<?php
/**
 * Lista Certificati di Demolizione
 * Vista per mostrare tutti i certificati caricati quando non è specificato un veicolo_id
 */

// Verifica login e ruolo segreteria
if (!is_logged_in()) {
    redirect('pages/login.php');
    exit;
}

// Verifica ruolo segreteria
if ($_SESSION['ruolo'] !== 'segreteria' && $_SESSION['ruolo'] !== 'amministratore') {
    redirect('pages/dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificati di Demolizione - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/workflow-nav.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --secondary-color: #8b5cf6;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --info-color: #3b82f6;
            --light-bg: #f8fafc;
            --white: #ffffff;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1e293b;
            --shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: var(--light-bg);
            color: var(--gray-800);
            line-height: 1.6;
        }

        /* Header personalizzato per segreteria */
        .segreteria-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 1rem 2rem;
            box-shadow: var(--shadow);
            position: relative;
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 1400px;
            margin: 0 auto;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 700;
            font-size: 1.5rem;
            color: var(--primary-color);
        }

        .logo i {
            background: var(--primary-color);
            color: var(--white);
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
        }

        .page-title {
            color: var(--gray-700);
            font-size: 1.1rem;
            font-weight: 500;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        /* Menu a tendina utente */
        .user-dropdown {
            position: relative;
        }

        .user-trigger {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            cursor: pointer;
            padding: 0.75rem 1rem;
            border-radius: 10px;
            transition: all 0.2s;
            background: var(--gray-100);
            border: 1px solid var(--gray-200);
        }

        .user-trigger:hover {
            background: var(--gray-200);
            transform: translateY(-1px);
        }

        .user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
            font-size: 0.9rem;
        }

        .user-info {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .user-name {
            font-weight: 600;
            color: var(--gray-800);
            font-size: 0.9rem;
        }

        .user-role {
            color: var(--gray-600);
            font-size: 0.8rem;
            text-transform: capitalize;
        }

        .dropdown-arrow {
            color: var(--gray-600);
            transition: transform 0.2s;
        }

        .user-dropdown.active .dropdown-arrow {
            transform: rotate(180deg);
        }

        .dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 10px;
            box-shadow: var(--shadow-lg);
            min-width: 200px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.2s;
            z-index: 1000;
            margin-top: 0.5rem;
        }

        .user-dropdown.active .dropdown-menu {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: var(--gray-700);
            text-decoration: none;
            transition: background 0.2s;
            border-bottom: 1px solid var(--gray-100);
        }

        .dropdown-item:last-child {
            border-bottom: none;
        }

        .dropdown-item:hover {
            background: var(--gray-100);
            color: var(--primary-color);
        }

        .dropdown-item.logout {
            color: var(--danger-color);
        }

        .dropdown-item.logout:hover {
            background: #fef2f2;
            color: var(--danger-color);
        }

        /* Main Content */
        .main-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .dashboard-header {
            margin-bottom: 2rem;
        }

        .dashboard-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .gradient-name {
            background: linear-gradient(135deg, #8b5cf6, #3b82f6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-weight: 800;
        }

        .dashboard-title i {
            color: #f59e0b;
            font-size: 1.5rem;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.1); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }

        /* Cards personalizzate */
        .card {
            border: none;
            border-radius: 16px;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            background: var(--white);
        }

        .card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            border-radius: 16px 16px 0 0 !important;
            padding: 1.5rem;
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Tabella certificati */
        .certificato-card {
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            background: var(--white);
            transition: all 0.3s ease;
        }

        .certificato-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-color);
        }

        .certificato-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .certificato-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .certificato-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--success-color), #059669);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }

        .certificato-details h5 {
            margin: 0;
            color: var(--gray-800);
            font-weight: 600;
        }

        .certificato-details p {
            margin: 0;
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        .certificato-actions {
            display: flex;
            gap: 0.5rem;
        }

        .btn-preview {
            background: var(--info-color);
            border: none;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .btn-preview:hover {
            background: #2563eb;
            color: white;
            transform: translateY(-1px);
        }

        .btn-download {
            background: var(--success-color);
            border: none;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .btn-download:hover {
            background: #059669;
            color: white;
            transform: translateY(-1px);
        }

        .btn-documents {
            background: var(--primary-color);
            border: none;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .btn-documents:hover {
            background: var(--primary-dark);
            color: white;
            transform: translateY(-1px);
        }

        .certificato-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--gray-200);
        }

        .meta-item {
            display: flex;
            flex-direction: column;
        }

        .meta-label {
            font-size: 0.8rem;
            color: var(--gray-600);
            font-weight: 500;
            margin-bottom: 0.25rem;
        }

        .meta-value {
            font-size: 0.9rem;
            color: var(--gray-800);
            font-weight: 600;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .certificato-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .certificato-actions {
                width: 100%;
                justify-content: flex-start;
            }

            .certificato-meta {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Header personalizzato per segreteria -->
    <header class="segreteria-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-car-crash"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Certificati di Demolizione</div>
            </div>
            
            <div class="header-right">
                <!-- Menu a tendina utente -->
                <div class="user-dropdown" id="userDropdown">
                    <div class="user-trigger" onclick="toggleUserDropdown()">
                        <div class="user-avatar">
                            <?= strtoupper(substr($_SESSION['nome'] ?? 'U', 0, 1)) ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name"><?= $_SESSION['nome'] ?? 'Utente' ?></div>
                            <div class="user-role"><?= ucfirst($_SESSION['ruolo'] ?? 'operatore') ?></div>
                        </div>
                        <i class="fas fa-chevron-down dropdown-arrow"></i>
                    </div>
                    
                    <div class="dropdown-menu">
                        <a href="profilo.php" class="dropdown-item">
                            <i class="fas fa-user"></i>
                            <span>Profilo</span>
                        </a>
                        <a href="impostazioni.php" class="dropdown-item">
                            <i class="fas fa-cog"></i>
                            <span>Impostazioni</span>
                        </a>
                        <div style="border-top: 1px solid var(--gray-200); margin: 0.5rem 0;"></div>
                        <a href="../logout.php" class="dropdown-item logout">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Logout</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="main-content">
        <?php
        // Include il template del menu workflow
        require_once '../templates/workflow_nav.php';
        renderWorkflowNav('certificato');
        ?>

        <div class="dashboard-header">
            <h1 class="dashboard-title">
                Buongiorno, <span class="gradient-name"><?= $_SESSION['nome'] ?? 'Utente' ?></span>
                <i class="fas fa-file-pdf"></i>
            </h1>
            <p class="dashboard-subtitle">Gestione certificati di demolizione caricati</p>
        </div>

        <!-- Statistiche -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="me-3">
                                <i class="fas fa-file-pdf fa-2x text-success"></i>
                            </div>
                            <div>
                                <h3 class="mb-1 fw-bold text-success"><?= count($certificati_caricati) ?></h3>
                                <p class="mb-0 text-muted">Certificati Caricati</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="me-3">
                                <i class="fas fa-calendar fa-2x text-info"></i>
                            </div>
                            <div>
                                <h3 class="mb-1 fw-bold text-info"><?= date('d/m/Y') ?></h3>
                                <p class="mb-0 text-muted">Data Odierna</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="me-3">
                                <i class="fas fa-upload fa-2x text-primary"></i>
                            </div>
                            <div>
                                <h3 class="mb-1 fw-bold text-primary">Gestione</h3>
                                <p class="mb-0 text-muted">Preview e Download</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lista Certificati -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>Certificati di Demolizione Caricati
                        </h5>
                        <small class="text-muted">Visualizza, scarica e gestisci tutti i certificati</small>
                    </div>
                    <div class="card-body">
                        <?php if ($certificati_caricati && count($certificati_caricati) > 0): ?>
                            <?php foreach ($certificati_caricati as $certificato): ?>
                                <div class="certificato-card">
                                    <div class="certificato-header">
                                        <div class="certificato-info">
                                            <div class="certificato-icon">
                                                <i class="fas fa-file-pdf"></i>
                                            </div>
                                            <div class="certificato-details">
                                                <h5>
                                                    <i class="fas fa-car me-2"></i>
                                                    <?= htmlspecialchars($certificato['targa']) ?> - 
                                                    <?= htmlspecialchars($certificato['marca'] . ' ' . $certificato['modello']) ?>
                                                </h5>
                                                <p>
                                                    <i class="fas fa-user me-1"></i>
                                                    <?= htmlspecialchars($certificato['proprietario']) ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="certificato-actions">
                                            <a href="../uploads/documenti/certificati/<?= $certificato['file_path'] ?>" 
                                               class="btn-preview" target="_blank" title="Anteprima">
                                                <i class="fas fa-eye me-1"></i>Anteprima
                                            </a>
                                            <a href="../uploads/documenti/certificati/<?= $certificato['file_path'] ?>" 
                                               class="btn-download" download title="Scarica">
                                                <i class="fas fa-download me-1"></i>Scarica
                                            </a>
                                            <a href="certificato_rottamazione.php?veicolo_id=<?= $certificato['id'] ?>" 
                                               class="btn-documents" title="Tutti i documenti">
                                                <i class="fas fa-folder me-1"></i>Documenti
                                            </a>
                                        </div>
                                    </div>
                                    <div class="certificato-meta">
                                        <div class="meta-item">
                                            <div class="meta-label">Telaio</div>
                                            <div class="meta-value"><?= htmlspecialchars($certificato['telaio']) ?></div>
                                        </div>
                                        <div class="meta-item">
                                            <div class="meta-label">Data Caricamento</div>
                                            <div class="meta-value"><?= date('d/m/Y H:i', strtotime($certificato['data_caricamento'])) ?></div>
                                        </div>
                                        <div class="meta-item">
                                            <div class="meta-label">Note Documento</div>
                                            <div class="meta-value"><?= htmlspecialchars($certificato['documento_note']) ?></div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">Nessun certificato caricato</h5>
                                <p class="text-muted">I certificati di demolizione caricati appariranno qui</p>
                                <a href="radiazione.php" class="btn btn-primary">
                                    <i class="fas fa-arrow-left me-2"></i>Torna al Controllo Radiazione
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <script>
        // Funzione per toggle del menu a tendina utente
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('active');
        }

        // Chiudi il dropdown quando si clicca fuori
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('userDropdown');
            const trigger = dropdown.querySelector('.user-trigger');
            
            if (!dropdown.contains(event.target)) {
                dropdown.classList.remove('active');
            }
        });
    </script>
</body>
</html> 