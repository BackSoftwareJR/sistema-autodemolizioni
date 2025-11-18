<?php
/**
 * Dashboard Operatore - Interfaccia semplificata per operatori
 * Focus su operazioni quotidiane: Bonifica, Serbatoi, Todo List, Smontaggio
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Verifica che l'utente sia un operatore
if (!isset($_SESSION['ruolo']) || $_SESSION['ruolo'] !== 'operatore') {
    set_flash_message('danger', 'Accesso non autorizzato. Solo gli operatori possono accedere a questa dashboard.');
    redirect('dashboard.php');
}

// Ottieni statistiche rapide per l'operatore
$stats = [
    'bonifiche_pending' => db_get_value("SELECT COUNT(*) FROM bonifiche WHERE stato_bonifica = 'In Corso'"),
    'serbatoi_warning' => db_get_value("SELECT COUNT(*) FROM serbatoi WHERE livello_attuale > soglia_allarme"),
    'smontaggi_pending' => db_get_value("SELECT COUNT(*) FROM smontaggi WHERE completato = 0"),
    'todo_items' => db_get_value("SELECT COUNT(*) FROM todo_list WHERE completato = 0 AND operatore_id = ?", [$_SESSION['user_id']]) ?: 0
];

// Ottieni ultimi movimenti serbatoi
$ultimi_movimenti_serbatoi = db_get_rows("
    SELECT ms.*, s.nome as nome_serbatoio, s.tipo_fluido
    FROM movimenti_serbatoi ms
    JOIN serbatoi s ON ms.serbatoio_id = s.id
    ORDER BY ms.data_movimento DESC
    LIMIT 3
");

// Ottieni ultime bonifiche
$ultime_bonifiche = db_get_rows("
    SELECT b.*, v.targa
    FROM bonifiche b
    JOIN veicoli v ON b.veicolo_id = v.id
    ORDER BY b.data_creazione DESC
    LIMIT 3
");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Operatore - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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



        /* Mobile Responsive - Nascondi testo logo su mobile */
        @media (max-width: 768px) {
            .logo span {
                display: none;
            }
            
            .header-content {
                padding: 0 1rem;
            }
            
            .segreteria-header {
                padding: 1rem;
            }
            
            .page-title {
                font-size: 1rem;
            }
            
            .user-trigger {
                padding: 0.5rem 0.75rem;
            }
            
            .user-info {
                display: none;
            }
            
            .user-avatar {
                width: 32px;
                height: 32px;
                font-size: 0.8rem;
            }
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

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }

        /* Main Action Cards */
        .main-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .action-card {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .action-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .action-card.bonifica {
            border-left: 6px solid var(--success-color);
            background: linear-gradient(135deg, var(--white) 0%, #f0fdf4 100%);
        }

        .action-card.serbatoi {
            border-left: 6px solid var(--danger-color);
            background: linear-gradient(135deg, var(--white) 0%, #fef2f2 100%);
        }

        .action-card.todo {
            border-left: 6px solid var(--warning-color);
            background: linear-gradient(135deg, var(--white) 0%, #fffbeb 100%);
        }

        .action-card.smontaggio {
            border-left: 6px solid var(--info-color);
            background: linear-gradient(135deg, var(--white) 0%, #eff6ff 100%);
        }

        .action-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: block;
        }

        .action-card.bonifica .action-icon {
            color: var(--success-color);
        }

        .action-card.serbatoi .action-icon {
            color: var(--danger-color);
        }

        .action-card.todo .action-icon {
            color: var(--warning-color);
        }

        .action-card.smontaggio .action-icon {
            color: var(--info-color);
        }

        .action-content h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.75rem;
        }

        .action-content p {
            font-size: 1rem;
            color: var(--gray-600);
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }

        .action-stats {
            background: var(--gray-100);
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            display: block;
        }

        .stat-label {
            font-size: 0.9rem;
            color: var(--gray-600);
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--primary-color);
            color: var(--white);
            text-decoration: none;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-size: 1rem;
        }

        .btn-action:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
            color: var(--white);
            text-decoration: none;
        }

        .btn-action.bonifica {
            background: var(--success-color);
        }

        .btn-action.bonifica:hover {
            background: #059669;
        }

        .btn-action.serbatoi {
            background: var(--danger-color);
        }

        .btn-action.serbatoi:hover {
            background: #dc2626;
        }

        .btn-action.todo {
            background: var(--warning-color);
        }

        .btn-action.todo:hover {
            background: #d97706;
        }

        .btn-action.smontaggio {
            background: var(--info-color);
        }

        .btn-action.smontaggio:hover {
            background: #2563eb;
        }

        /* Recent Activity */
        .recent-activity {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .activity-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
        }

        .activity-header h3 {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid var(--gray-100);
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            color: var(--white);
        }

        .activity-icon.bonifica {
            background: var(--success-color);
        }

        .activity-icon.serbatoi {
            background: var(--danger-color);
        }

        .activity-icon.smontaggio {
            background: var(--info-color);
        }

        .activity-content {
            flex: 1;
        }

        .activity-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .activity-time {
            font-size: 0.9rem;
            color: var(--gray-600);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-actions {
                grid-template-columns: 1fr;
            }
            
            .action-card {
                padding: 1.5rem;
            }
            
            .dashboard-title {
                font-size: 1.5rem;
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
                    <i class="fas fa-tools"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Dashboard Operatore</div>
            </div>
            
            <div class="header-right">
                <!-- Menu a tendina utente -->
                <div class="user-dropdown" id="userDropdown">
                    <div class="user-trigger" onclick="toggleUserDropdown()">
                        <div class="user-avatar">
                            <?= strtoupper(substr($_SESSION['nome'] ?? 'O', 0, 1)) ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name"><?= $_SESSION['nome'] ?? 'Operatore' ?></div>
                            <div class="user-role"><?= ucfirst($_SESSION['ruolo'] ?? 'operatore') ?></div>
                        </div>
                        <i class="fas fa-chevron-down dropdown-arrow"></i>
                    </div>
                    
                    <div class="dropdown-menu">
                        <a href="dashboard.php" class="dropdown-item">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard Principale</span>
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
        <div class="dashboard-header">
            <h1 class="dashboard-title">
                Dashboard Operatore
                <i class="fas fa-tools"></i>
            </h1>
            <p class="dashboard-subtitle">Gestione operazioni quotidiane e monitoraggio attività</p>
        </div>

        <!-- Main Action Cards -->
        <div class="main-actions">
            <!-- Bonifica -->
            <div class="action-card bonifica">
                <div class="action-icon">
                    <i class="fas fa-recycle"></i>
                </div>
                <div class="action-content">
                    <h3>Bonifica CER</h3>
                    <p>Gestisci la bonifica dei veicoli con codici CER e registro rifiuti automatico</p>
                    
                    <div class="action-stats">
                        <span class="stat-number"><?= $stats['bonifiche_pending'] ?></span>
                        <span class="stat-label">Bonifiche in Corso</span>
                    </div>
                    
                    <a href="bonifica_cer.php" class="btn-action bonifica">
                        <i class="fas fa-play"></i>
                        <span>Inizia Bonifica</span>
                    </a>
                </div>
            </div>

            <!-- Serbatoi -->
            <div class="action-card serbatoi">
                <div class="action-icon">
                    <i class="fas fa-gas-pump"></i>
                </div>
                <div class="action-content">
                    <h3>Gestione Serbatoi</h3>
                    <p>Monitora livelli serbatoi, registra movimenti e gestisci operazioni</p>
                    
                    <div class="action-stats">
                        <span class="stat-number"><?= $stats['serbatoi_warning'] ?></span>
                        <span class="stat-label">Serbatoi in Allerta</span>
                    </div>
                    
                    <a href="serbatoi.php" class="btn-action serbatoi">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Monitora Serbatoi</span>
                    </a>
                </div>
            </div>

            <!-- Todo List -->
            <div class="action-card todo">
                <div class="action-icon">
                    <i class="fas fa-tasks"></i>
                </div>
                <div class="action-content">
                    <h3>Todo List</h3>
                    <p>Gestisci attività quotidiane, priorità e completamento operazioni</p>
                    
                    <div class="action-stats">
                        <span class="stat-number"><?= $stats['todo_items'] ?></span>
                        <span class="stat-label">Attività da Completare</span>
                    </div>
                    
                    <a href="todo_list.php" class="btn-action todo">
                        <i class="fas fa-list-check"></i>
                        <span>Visualizza Todo</span>
                    </a>
                </div>
            </div>

            <!-- Smontaggio -->
            <div class="action-card smontaggio">
                <div class="action-icon">
                    <i class="fas fa-wrench"></i>
                </div>
                <div class="action-content">
                    <h3>Smontaggio</h3>
                    <p>Gestisci lo smontaggio dei veicoli e la separazione dei componenti</p>
                    
                    <div class="action-stats">
                        <span class="stat-number"><?= $stats['smontaggi_pending'] ?></span>
                        <span class="stat-label">Smontaggi in Corso</span>
                    </div>
                    
                    <a href="smontaggio.php" class="btn-action smontaggio">
                        <i class="fas fa-cogs"></i>
                        <span>Gestisci Smontaggio</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="recent-activity">
            <div class="activity-header">
                <i class="fas fa-clock"></i>
                <h3>Attività Recenti</h3>
            </div>
            
            <?php if (!empty($ultimi_movimenti_serbatoi) || !empty($ultime_bonifiche)): ?>
                <?php foreach ($ultimi_movimenti_serbatoi as $movimento): ?>
                <div class="activity-item">
                    <div class="activity-icon serbatoi">
                        <i class="fas fa-gas-pump"></i>
                    </div>
                    <div class="activity-content">
                        <div class="activity-title">
                            Movimento Serbatoio: <?= htmlspecialchars($movimento['nome_serbatoio']) ?>
                        </div>
                        <div class="activity-time">
                            <?= ucfirst($movimento['tipo_movimento']) ?> - <?= date('d/m/Y H:i', strtotime($movimento['data_movimento'])) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                
                <?php foreach ($ultime_bonifiche as $bonifica): ?>
                <div class="activity-item">
                    <div class="activity-icon bonifica">
                        <i class="fas fa-recycle"></i>
                    </div>
                    <div class="activity-content">
                        <div class="activity-title">
                            Bonifica Veicolo: <?= htmlspecialchars($bonifica['targa']) ?>
                        </div>
                        <div class="activity-time">
                            <?= ucfirst($bonifica['stato_bonifica'] ?? 'Da Iniziare') ?> - <?= date('d/m/Y H:i', strtotime($bonifica['data_creazione'])) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="activity-item">
                    <div class="activity-content">
                        <div class="activity-title">Nessuna attività recente</div>
                        <div class="activity-time">Inizia con le operazioni quotidiane</div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Funzione per toggle del menu a tendina utente
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('active');
        }

        // Chiudi il dropdown quando si clicca fuori
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('userDropdown');
            if (dropdown && !dropdown.contains(event.target)) {
                dropdown.classList.remove('active');
            }
        });

        // Hover effects per action cards
        document.addEventListener('DOMContentLoaded', function() {
            const actionCards = document.querySelectorAll('.action-card');
            actionCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html> 