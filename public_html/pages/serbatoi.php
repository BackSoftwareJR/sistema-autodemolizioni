<?php
/**
 * Gestione Serbatoi - Monitoraggio Live e Operazioni
 * Sistema completo per la gestione dei serbatoi con operazioni manuali
 */

// Include solo le funzioni necessarie, non l'header completo
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Se non c'è user_id, usa un ID di default per compatibilità
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
    $_SESSION['ruolo'] = 'amministratore';
}

// Get all tanks with real-time data
$serbatoi = db_get_rows("
    SELECT s.*,
           COUNT(ms.id) as totale_movimenti,
           COALESCE(MAX(ms.data_movimento), s.data_ultima_misurazione) as ultimo_aggiornamento
    FROM serbatoi s
    LEFT JOIN movimenti_serbatoi ms ON s.id = ms.serbatoio_id
    GROUP BY s.id, s.nome, s.tipo_fluido, s.capacita_totale, s.livello_attuale, s.unita_misura, s.soglia_allarme, s.codice_cer, s.data_ultima_misurazione, s.operatore_id, s.note, s.data_creazione, s.data_modifica
    ORDER BY s.nome ASC
");

// Ensure we have an array
if (!$serbatoi) {
    $serbatoi = [];
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestione Serbatoi - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/serbatoi.css?v=<?= time() ?>" rel="stylesheet">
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

        /* Tasto Torna alla Dashboard */
        .back-to-dashboard {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 1rem 2rem;
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
        }

        .back-button {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1.5rem;
            background: var(--gray-100);
            color: var(--gray-700);
            text-decoration: none;
            border-radius: 12px;
            border: 1px solid var(--gray-200);
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: var(--shadow);
        }

        .back-button:hover {
            background: var(--primary-color);
            color: var(--white);
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
            text-decoration: none;
        }

        .back-button i {
            font-size: 1rem;
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-3px);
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
        .back-button span {
            font-size: 1rem;
            font-weight: 600;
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

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }

        /* Live Status Indicator */
        .live-status {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .status-indicator {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--success-color);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }

        .status-text {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .btn-modern {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border: 1px solid var(--gray-300);
            background: var(--white);
            color: var(--gray-700);
            border-radius: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .btn-modern:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
            text-decoration: none;
        }

        .btn-modern.btn-success {
            background: var(--success-color);
            color: var(--white);
            border-color: var(--success-color);
        }

        .btn-modern.btn-success:hover {
            background: #059669;
            border-color: #059669;
        }

        /* Summary Cards */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .summary-card {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
        }

        .summary-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .summary-card.green {
            border-left: 4px solid var(--success-color);
        }

        .summary-card.orange {
            border-left: 4px solid var(--warning-color);
        }

        .summary-card.blue {
            border-left: 4px solid var(--info-color);
        }

        .summary-card.purple {
            border-left: 4px solid var(--primary-color);
        }

        .summary-content {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .summary-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .summary-card.green .summary-icon {
            background: var(--success-color);
            color: var(--white);
        }

        .summary-card.orange .summary-icon {
            background: var(--warning-color);
            color: var(--white);
        }

        .summary-card.blue .summary-icon {
            background: var(--info-color);
            color: var(--white);
        }

        .summary-card.purple .summary-icon {
            background: var(--primary-color);
            color: var(--white);
        }

        .summary-info h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .summary-info p {
            color: var(--gray-600);
            font-size: 0.9rem;
            margin: 0;
        }

        /* Tanks Grid */
        .tanks-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 1.5rem;
        }

        .tank-card {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
        }

        .tank-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .tank-card.warning {
            border-left: 4px solid var(--warning-color);
        }

        .tank-card.danger {
            border-left: 4px solid var(--danger-color);
        }

        .tank-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .tank-info h5 {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .tank-details {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .tank-type, .tank-cer {
            background: var(--gray-100);
            color: var(--gray-700);
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .tank-actions {
            display: flex;
            gap: 0.5rem;
        }

        .btn-action {
            width: 32px;
            height: 32px;
            border: 1px solid var(--gray-300);
            background: var(--white);
            color: var(--gray-600);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-action:hover {
            background: var(--primary-color);
            color: var(--white);
            border-color: var(--primary-color);
        }

        /* Tank Visual */
        .tank-visual {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .tank-container {
            width: 60px;
            height: 120px;
            border: 2px solid var(--gray-300);
            border-radius: 8px;
            position: relative;
            background: var(--gray-50);
        }

        .tank-level {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--primary-color);
            border-radius: 0 0 6px 6px;
            transition: height 0.3s ease;
        }

        .tank-level.warning {
            background: var(--warning-color);
        }

        .tank-level.danger {
            background: var(--danger-color);
        }

        .alarm-line {
            position: absolute;
            left: 0;
            right: 0;
            height: 2px;
            background: var(--danger-color);
            border-radius: 1px;
        }

        .tank-percentage {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
        }

        /* Tank Stats */
        .tank-stats {
            margin-bottom: 1rem;
        }

        .stat-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0;
            border-bottom: 1px solid var(--gray-100);
        }

        .stat-row:last-child {
            border-bottom: none;
        }

        .stat-row .label {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        .stat-row .value {
            color: var(--gray-800);
            font-weight: 500;
        }

        .stat-row .value.warning {
            color: var(--warning-color);
        }

        .cer-code {
            background: var(--primary-color);
            color: var(--white);
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        /* Quick Actions */
        .tank-quick-actions {
            display: flex;
            gap: 0.5rem;
        }

        .quick-btn {
            flex: 1;
            padding: 0.5rem;
            border: 1px solid var(--gray-300);
            background: var(--white);
            color: var(--gray-700);
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.25rem;
        }

        .quick-btn:hover {
            background: var(--gray-100);
            border-color: var(--gray-400);
        }

        .quick-btn.riempimento:hover {
            background: var(--success-color);
            color: var(--white);
            border-color: var(--success-color);
        }

        .quick-btn.svuotamento:hover {
            background: var(--warning-color);
            color: var(--white);
            border-color: var(--warning-color);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            background: var(--white);
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .empty-state i {
            font-size: 3rem;
            color: var(--gray-400);
            margin-bottom: 1rem;
        }

        .empty-state h4 {
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            color: var(--gray-600);
            margin-bottom: 2rem;
        }

        /* Modal Styles */
        .modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease-in-out, visibility 0.3s ease-in-out;
        }

        .modal.active {
            opacity: 1;
            visibility: visible;
        }

        .modal-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: -1;
        }

        .modal-content {
            background: var(--white);
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            width: 90%;
            max-width: 600px;
            max-height: 90%;
            display: flex;
            flex-direction: column;
            z-index: 1001;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--gray-200);
        }

        .modal-header h3 {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--gray-800);
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 2rem;
            color: var(--gray-600);
            cursor: pointer;
            transition: color 0.2s;
        }

        .modal-close:hover {
            color: var(--gray-800);
        }

        .modal-body {
            padding: 2rem;
            overflow-y: auto;
            flex-grow: 1;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            font-size: 0.9rem;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--gray-300);
            border-radius: 10px;
            font-size: 1rem;
            color: var(--gray-800);
            background: var(--gray-100);
            transition: border-color 0.2s;
        }

        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
            background: var(--white);
        }

        .form-row {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .form-actions button {
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .form-actions button.btn-modern {
            background: var(--gray-100);
            color: var(--gray-700);
            border: 1px solid var(--gray-200);
        }

        .form-actions button.btn-modern:hover {
            background: var(--primary-color);
            color: var(--white);
            border-color: var(--primary-color);
        }

        .form-actions button.btn-success {
            background: var(--success-color);
            color: var(--white);
            border-color: var(--success-color);
        }

        .form-actions button.btn-success:hover {
            background: #059669;
            border-color: #059669;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .tanks-grid {
                grid-template-columns: 1fr;
            }
            
            .summary-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .tank-header {
                flex-direction: column;
                gap: 1rem;
            }
            
            .tank-actions {
                align-self: flex-end;
            }
        }

        /* Modern Modal Styles */
        .modern-modal {
            border-radius: 24px;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .modern-header {
            background: var(--primary-color);
            color: var(--white);
            padding: 1.5rem 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            border-bottom: 1px solid var(--gray-200);
        }

        .modern-header .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modern-header .header-icon {
            background: var(--white);
            border-radius: 12px;
            padding: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--primary-color);
        }

        .modern-header .header-text {
            display: flex;
            flex-direction: column;
        }

        .modern-header .modal-title {
            font-size: 1.5rem;
            font-weight: 700;
        }

        .modern-header .modal-subtitle {
            font-size: 0.9rem;
            color: var(--white);
            opacity: 0.9;
        }

        .modern-header .modern-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--white);
            cursor: pointer;
            transition: color 0.2s;
        }

        .modern-header .modern-close:hover {
            color: var(--gray-200);
        }

        .modern-body {
            padding: 2rem;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .info-card {
            background: var(--gray-50);
            border: 1px solid var(--gray-200);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
        }

        .info-card.primary-card {
            border-left: 4px solid var(--primary-color);
        }

        .info-card.secondary-card {
            border-left: 4px solid var(--info-color);
        }

        .info-card.note-card {
            border-left: 4px solid var(--warning-color);
        }

        .card-header-modern {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid var(--gray-100);
        }

        .card-header-modern .card-icon {
            background: var(--primary-color);
            color: var(--white);
            border-radius: 10px;
            padding: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }

        .card-header-modern .card-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .card-header-modern .card-subtitle {
            font-size: 0.8rem;
            color: var(--gray-600);
        }

        .card-body-modern {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .form-row-modern {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .form-group-modern {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .form-group-modern.required .form-label-modern {
            color: var(--danger-color);
        }

        .form-group-modern .form-label-modern {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            color: var(--gray-700);
            font-weight: 500;
            margin-bottom: 0.5rem;
        }

        .form-group-modern .form-label-modern i {
            font-size: 0.9rem;
            color: var(--primary-color);
        }

        .form-group-modern .form-control-modern {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--gray-300);
            border-radius: 12px;
            font-size: 1rem;
            color: var(--gray-800);
            background: var(--white);
            transition: border-color 0.2s;
        }

        .form-group-modern .form-control-modern:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
            background: var(--white);
        }

        .form-group-modern .input-group-modern {
            display: flex;
            align-items: center;
            border: 1px solid var(--gray-300);
            border-radius: 12px;
            overflow: hidden;
        }

        .form-group-modern .input-group-modern .form-control-modern {
            flex: 1;
            padding-left: 1rem;
        }

        .form-group-modern .input-group-modern .input-suffix {
            padding: 0.75rem 1rem;
            background: var(--gray-100);
            color: var(--gray-600);
            font-size: 0.9rem;
            font-weight: 500;
            border-left: 1px solid var(--gray-200);
        }

        .form-group-modern .form-help {
            font-size: 0.8rem;
            color: var(--gray-600);
            margin-top: 0.25rem;
        }
        
        /* Checkbox Modern Style */
        .checkbox-modern {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem;
            background: var(--gray-50);
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .checkbox-modern:hover {
            border-color: var(--primary-color);
            background: var(--primary-50);
        }
        
        .checkbox-modern input[type="checkbox"] {
            width: 20px;
            height: 20px;
            accent-color: var(--primary-color);
            cursor: pointer;
        }
        
        .checkbox-label-modern {
            font-weight: 500;
            color: var(--gray-700);
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .checkbox-modern input[type="checkbox"]:checked + .checkbox-label-modern {
            color: var(--primary-color);
        }
        
        /* File Upload Style */
        .form-control-modern[type="file"] {
            padding: 0.75rem;
            border: 2px dashed var(--gray-300);
            background: var(--gray-50);
            transition: all 0.3s ease;
        }
        
        .form-control-modern[type="file"]:hover {
            border-color: var(--primary-color);
            background: var(--primary-50);
        }
        
        .form-control-modern[type="file"]:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .form-group-modern.full-width .form-label-modern {
            margin-bottom: 0.5rem;
        }

        .form-group-modern.full-width .form-control-modern {
            width: 100%;
        }

        .form-group-modern.full-width .form-control-modern:focus {
            width: 100%;
        }

        .modern-footer {
            background: var(--gray-50);
            padding: 1.5rem 2rem;
            border-top: 1px solid var(--gray-100);
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
        }

        .modern-footer .footer-content {
            display: flex;
            gap: 1rem;
        }

        .modern-footer .btn-modern {
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .modern-footer .btn-modern i {
            margin-right: 0.5rem;
        }

        .modern-footer .btn-secondary-modern {
            background: var(--gray-200);
            color: var(--gray-700);
            border: 1px solid var(--gray-300);
        }

        .modern-footer .btn-secondary-modern:hover {
            background: var(--gray-300);
            color: var(--gray-800);
            border-color: var(--gray-400);
        }

        .modern-footer .btn-primary-modern {
            background: var(--primary-color);
            color: var(--white);
            border: 1px solid var(--primary-color);
        }

        .modern-footer .btn-primary-modern:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
        }
    </style>
</head>
<body>
    <!-- Header personalizzato per segreteria -->
    <header class="segreteria-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-gas-pump"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Gestione Serbatoi</div>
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
                        <a href="<?php echo ($_SESSION['ruolo'] ?? '') === 'operatore' ? 'dashboard_operatore.php' : 'dashboard_segreteria.php'; ?>" class="dropdown-item">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard</span>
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

    <!-- Tasto Torna alla Dashboard -->
    <div class="back-to-dashboard">
        <a href="<?php echo ($_SESSION['ruolo'] ?? '') === 'operatore' ? 'dashboard_operatore.php' : 'dashboard_segreteria.php'; ?>" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Torna alla Dashboard</span>
        </a>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="dashboard-header">
            <h1 class="dashboard-title">
                Gestione Serbatoi
                <i class="fas fa-gas-pump"></i>
            </h1>
            <p class="dashboard-subtitle">Monitoraggio live e gestione operazioni dei serbatoi</p>
        </div>

        <!-- Live Status -->
        <div class="live-status">
            <div class="status-indicator"></div>
            <div class="status-text">
                Sistema Live • Ultimo aggiornamento: <span id="last-update"><?php echo date('H:i:s'); ?></span>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <button class="btn-modern btn-success" onclick="showAddTankModal()">
                <i class="fas fa-plus"></i>
                <span>Nuovo Serbatoio</span>
            </button>
            <button class="btn-modern" onclick="refreshTankData()">
                <i class="fas fa-arrows-rotate"></i>
                <span>Aggiorna</span>
            </button>
        </div>

        <!-- Summary Cards -->
        <div class="summary-grid">
            <div class="summary-card green">
                <div class="summary-content">
                    <div class="summary-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="summary-info">
                        <h3 id="tanks-ok"><?php echo count(array_filter($serbatoi, function($s) { return $s['livello_attuale'] <= ($s['soglia_allarme'] ?? $s['capacita_totale']); })); ?></h3>
                        <p>Serbatoi OK</p>
                    </div>
                </div>
            </div>
            <div class="summary-card orange">
                <div class="summary-content">
                    <div class="summary-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="summary-info">
                        <h3 id="tanks-warning"><?php echo count(array_filter($serbatoi, function($s) { return isset($s['soglia_allarme']) && $s['livello_attuale'] > $s['soglia_allarme']; })); ?></h3>
                        <p>Allerta</p>
                    </div>
                </div>
            </div>
            <div class="summary-card blue">
                <div class="summary-content">
                    <div class="summary-icon">
                        <i class="fas fa-tachometer-alt"></i>
                    </div>
                    <div class="summary-info">
                        <h3 id="total-capacity"><?php echo number_format(array_sum(array_column($serbatoi, 'capacita_totale')), 0); ?></h3>
                        <p>Capacità Totale</p>
                    </div>
                </div>
            </div>
            <div class="summary-card purple">
                <div class="summary-content">
                    <div class="summary-icon">
                        <i class="fas fa-fill-drip"></i>
                    </div>
                    <div class="summary-info">
                        <h3 id="total-current"><?php echo number_format(array_sum(array_column($serbatoi, 'livello_attuale')), 0); ?></h3>
                        <p>Livello Attuale</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tanks Grid -->
        <div class="tanks-grid" id="tanks-grid">
            <?php if (empty($serbatoi)): ?>
            <div class="empty-state">
                <i class="fas fa-gas-pump"></i>
                <h4>Nessun serbatoio configurato</h4>
                <p>Inizializza il sistema per creare i serbatoi predefiniti o aggiungi manualmente i tuoi serbatoi.</p>
                <div class="action-buttons">
                    <a href="<?php echo BASE_URL; ?>/init_serbatoi.php" class="btn-modern btn-success">
                        <i class="fas fa-download"></i>
                        <span>Inizializza Sistema</span>
                    </a>
                    <button class="btn-modern" onclick="showAddTankModal()">
                        <i class="fas fa-plus"></i>
                        <span>Aggiungi Serbatoio</span>
                    </button>
                </div>
            </div>
            <?php else: ?>
            <?php foreach ($serbatoi as $serbatoio): 
                $percentage = $serbatoio['capacita_totale'] > 0 ? ($serbatoio['livello_attuale'] / $serbatoio['capacita_totale']) * 100 : 0;
                $isWarning = isset($serbatoio['soglia_allarme']) && $serbatoio['livello_attuale'] > $serbatoio['soglia_allarme'];
                $statusClass = $isWarning ? 'warning' : ($percentage > 90 ? 'danger' : ($percentage > 70 ? 'caution' : 'normal'));
            ?>
            <div class="tank-card <?php echo $statusClass; ?>" data-tank-id="<?php echo $serbatoio['id']; ?>">
                <!-- Tank Header -->
                <div class="tank-header">
                    <div class="tank-info">
                        <h5 class="tank-name"><?php echo htmlspecialchars($serbatoio['nome']); ?></h5>
                        <div class="tank-details">
                            <span class="tank-type"><?php echo ucfirst(str_replace('_', ' ', $serbatoio['tipo_fluido'])); ?></span>
                            <?php if (!empty($serbatoio['codice_cer'])): ?>
                            <span class="tank-cer">CER <?php echo htmlspecialchars($serbatoio['codice_cer']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="tank-actions">
                        <button class="btn-action" onclick="showTankOperations(<?php echo $serbatoio['id']; ?>)" title="Operazioni">
                            <i class="fas fa-cog"></i>
                        </button>
                        <button class="btn-action" onclick="showMovementHistory(<?php echo $serbatoio['id']; ?>)" title="Cronologia">
                            <i class="fas fa-history"></i>
                        </button>
                    </div>
                </div>

                <!-- Tank Level Visual -->
                <div class="tank-visual">
                    <div class="tank-container">
                        <div class="tank-level <?php echo $statusClass; ?>" style="height: <?php echo min($percentage, 100); ?>%"></div>
                        <?php if (isset($serbatoio['soglia_allarme'])): 
                            $alarmPercentage = ($serbatoio['soglia_allarme'] / $serbatoio['capacita_totale']) * 100;
                        ?>
                        <div class="alarm-line" style="bottom: <?php echo $alarmPercentage; ?>%"></div>
                        <?php endif; ?>
                    </div>
                    <div class="tank-percentage"><?php echo number_format($percentage, 1); ?>%</div>
                </div>

                <!-- Tank Stats -->
                <div class="tank-stats">
                    <div class="stat-row">
                        <span class="label">Livello Attuale:</span>
                        <span class="value"><?php echo number_format($serbatoio['livello_attuale'], 1); ?> <?php echo $serbatoio['unita_misura']; ?></span>
                    </div>
                    <div class="stat-row">
                        <span class="label">Capacità Totale:</span>
                        <span class="value"><?php echo number_format($serbatoio['capacita_totale'], 1); ?> <?php echo $serbatoio['unita_misura']; ?></span>
                    </div>
                    <?php if (isset($serbatoio['soglia_allarme'])): ?>
                    <div class="stat-row">
                        <span class="label">Soglia Allarme:</span>
                        <span class="value warning"><?php echo number_format($serbatoio['soglia_allarme'], 1); ?> <?php echo $serbatoio['unita_misura']; ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="stat-row">
                        <span class="label">Ultimo Aggiornamento:</span>
                        <span class="value"><?php echo $serbatoio['ultimo_aggiornamento'] ? date('d/m/Y H:i', strtotime($serbatoio['ultimo_aggiornamento'])) : 'Mai'; ?></span>
                    </div>
                    <?php if (!empty($serbatoio['codice_cer'])): ?>
                    <div class="stat-row">
                        <span class="label">Codice CER:</span>
                        <span class="value cer-code"><?php echo htmlspecialchars($serbatoio['codice_cer']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Quick Actions -->
                <div class="tank-quick-actions">
                    <button class="quick-btn riempimento" onclick="quickMovement(<?php echo $serbatoio['id']; ?>, 'riempimento')">
                        <i class="fas fa-plus"></i> Riempi
                    </button>
                    <button class="quick-btn svuotamento" onclick="quickMovement(<?php echo $serbatoio['id']; ?>, 'svuotamento')">
                        <i class="fas fa-minus"></i> Svuota
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal: Nuovo Serbatoio -->
    <div class="modal fade" id="addTankModal" tabindex="-1" aria-labelledby="addTankModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addTankModalLabel">
                        <i class="fas fa-plus-circle me-2"></i>
                        Nuovo Serbatoio
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <form id="addTankForm">
                    <div class="modal-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="tank-name" class="form-label">Nome Serbatoio *</label>
                                <input type="text" class="form-control" id="tank-name" name="nome" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="tank-fluid" class="form-label">Tipo Fluido *</label>
                                <select class="form-select" id="tank-fluid" name="tipo_fluido" required>
                                    <option value="">Seleziona tipo...</option>
                                    <option value="Olio Motore">Olio Motore</option>
                                    <option value="Olio Cambio">Olio Cambio</option>
                                    <option value="Liquido Raffreddamento">Liquido Raffreddamento</option>
                                    <option value="Liquido Freni">Liquido Freni</option>
                                    <option value="Carburante">Carburante</option>
                                    <option value="Altro">Altro</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="tank-capacity" class="form-label">Capacità Totale *</label>
                                <input type="number" class="form-control" id="tank-capacity" name="capacita_totale" step="0.1" min="1" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="tank-unit" class="form-label">Unità di Misura *</label>
                                <select class="form-select" id="tank-unit" name="unita_misura" required>
                                    <option value="lt">Litri</option>
                                    <option value="kg">Chilogrammi</option>
                                    <option value="pz">Pezzi</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="tank-level" class="form-label">Livello Iniziale</label>
                                <input type="number" class="form-control" id="tank-level" name="livello_attuale" step="0.1" min="0" value="0">
                            </div>
                            
                            <div class="col-md-6">
                                <label for="tank-alarm" class="form-label">Soglia Allarme (opzionale)</label>
                                <input type="number" class="form-control" id="tank-alarm" name="soglia_allarme" step="0.1" min="0">
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="tank-cer" class="form-label">Codice CER (opzionale)</label>
                                <input type="text" class="form-control" id="tank-cer" name="codice_cer" placeholder="Es: 16.01.06">
                            </div>
                            
                            <div class="col-md-6">
                                <label for="tank-notes" class="form-label">Note</label>
                                <textarea class="form-control" id="tank-notes" name="note" rows="1" placeholder="Note aggiuntive..."></textarea>
                            </div>
                        </div>
                        

                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i>
                            Annulla
                        </button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-plus me-1"></i>
                            Crea Serbatoio
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Movimento Rapido -->
    <div class="modal fade" id="quickMovementModal" tabindex="-1" aria-labelledby="quick-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-modal-title">Movimento Rapido</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="quickMovementForm">
                    <div class="modal-body">
                        <input type="hidden" id="quick-tank-id" name="serbatoio_id">
                        <input type="hidden" id="quick-movement-type" name="tipo_movimento">
                        
                        <div class="mb-3">
                            <label for="quick-quantita" class="form-label">Quantità *</label>
                            <input type="number" class="form-control" id="quick-quantita" name="quantita" step="0.1" min="0.1" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="quick-veicolo-targa" class="form-label">Targa Veicolo (opzionale)</label>
                            <input type="text" class="form-control" id="quick-veicolo-targa" name="veicolo_targa" placeholder="Es: AB123CD">
                        </div>
                        
                        <div class="mb-3">
                            <label for="quick-data-movimento" class="form-label">Data Movimento</label>
                            <input type="date" class="form-control" id="quick-data-movimento" name="data_movimento" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label for="quick-note" class="form-label">Note</label>
                            <textarea class="form-control" id="quick-note" name="note" rows="3" placeholder="Note aggiuntive..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
                        <button type="submit" class="btn btn-success" id="quick-submit-btn">Conferma</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Svuotamento Normativo - Design Moderno -->
    <div class="modal fade" id="svuotamentoNormativoModal" tabindex="-1" aria-labelledby="svuotamento-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content modern-modal">
                <div class="modal-header modern-header">
                    <div class="header-content">
                        <div class="header-icon">
                            <i class="fas fa-truck-loading"></i>
                        </div>
                        <div class="header-text">
                            <h5 class="modal-title" id="svuotamento-modal-title">Svuotamento Normativo</h5>
                            <p class="modal-subtitle">Registrazione svuotamento serbatoio conforme normative</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close modern-close" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <form id="svuotamentoNormativoForm" class="modern-form">
                    <div class="modal-body modern-body">
                        <input type="hidden" id="svuotamento-tank-id" name="serbatoio_id">
                        <input type="hidden" name="tipo_movimento" value="svuotamento">
                        
                        <!-- Informazioni Serbatoio - Card Principale -->
                        <div class="info-card primary-card">
                            <div class="card-header-modern">
                                <div class="card-icon">
                                    <i class="fas fa-info-circle"></i>
                                </div>
                                <h6 class="card-title">Informazioni Serbatoio</h6>
                            </div>
                            <div class="card-body-modern">
                                <div class="info-grid">
                                    <div class="info-item">
                                        <div class="info-label">
                                            <i class="fas fa-tank"></i>
                                            Serbatoio
                                        </div>
                                        <div class="info-value" id="svuotamento-tank-name">-</div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">
                                            <i class="fas fa-tachometer-alt"></i>
                                            Livello Attuale
                                        </div>
                                        <div class="info-value" id="svuotamento-current-level">-</div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">
                                            <i class="fas fa-ruler"></i>
                                            Unità di Misura
                                        </div>
                                        <div class="info-value" id="svuotamento-unita-misura">-</div>
                                    </div>
                                    <div class="info-item highlight">
                                        <div class="info-label">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            Quantità Massima
                                        </div>
                                        <div class="info-value" id="svuotamento-max-quantita">-</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Dettagli Operazione - Card Principale -->
                        <div class="info-card">
                            <div class="card-header-modern">
                                <div class="card-icon">
                                    <i class="fas fa-clipboard-list"></i>
                                </div>
                                <h6 class="card-title">Dettagli Operazione</h6>
                            </div>
                            <div class="card-body-modern">
                                <div class="form-row-modern">
                                    <div class="form-group-modern required">
                                        <label for="svuotamento-quantita" class="form-label-modern">
                                            <i class="fas fa-weight-hanging"></i>
                                            Quantità da Svuotare
                                        </label>
                                        <div class="input-group-modern">
                                            <input type="number" class="form-control-modern" id="svuotamento-quantita" name="quantita" step="0.1" min="0.1" required>
                                            <div class="input-suffix" id="quantita-suffix">-</div>
                                        </div>
                                        <div class="form-help">Inserisci la quantità da svuotare</div>
                                    </div>
                                    
                                    <div class="form-group-modern required">
                                        <label for="svuotamento-ente" class="form-label-modern">
                                            <i class="fas fa-building"></i>
                                            Ente Svuotamento
                                        </label>
                                        <select class="form-control-modern" id="svuotamento-ente" name="ente_svuotamento" required>
                                            <option value="">Seleziona ente...</option>
                                            <option value="altro">Altro</option>
                                        </select>
                                        <div class="form-help">Seleziona l'ente che effettua lo svuotamento</div>
                                    </div>
                                </div>
                                
                                <!-- NUOVA SEZIONE: Gestione Peso Presunto/Effettivo -->
                                <div class="form-row-modern">
                                    <div class="form-group-modern">
                                        <div class="checkbox-modern">
                                            <input type="checkbox" id="svuotamento-peso-da-verificare" name="peso_da_verificare" value="1">
                                            <label for="svuotamento-peso-da-verificare" class="checkbox-label-modern">
                                                <i class="fas fa-balance-scale"></i>
                                                Peso da verificarsi a destino
                                            </label>
                                        </div>
                                        <div class="form-help">Spunta se il peso deve essere verificato a destino</div>
                                    </div>
                                    
                                    <div class="form-group-modern" id="peso-presunto-group" style="display: none;">
                                        <label for="svuotamento-peso-presunto" class="form-label-modern">
                                            <i class="fas fa-weight"></i>
                                            Peso Presunto (kg)
                                        </label>
                                        <input type="number" class="form-control-modern" id="svuotamento-peso-presunto" name="peso_presunto_kg" step="0.1" min="0.1" placeholder="Peso presunto in kg">
                                        <div class="form-help">Peso presunto in chilogrammi</div>
                                    </div>
                                </div>
                                
                                <div class="form-row-modern" id="fir-iniziale-group" style="display: none;">
                                    <div class="form-group-modern">
                                        <label for="svuotamento-fir-iniziale" class="form-label-modern">
                                            <i class="fas fa-file-upload"></i>
                                            FIR Iniziale (PDF/Immagine)
                                        </label>
                                        <input type="file" class="form-control-modern" id="svuotamento-fir-iniziale" name="file_fir_iniziale" accept=".pdf,.jpg,.jpeg,.png">
                                        <div class="form-help">Carica il FIR iniziale (opzionale ma consigliato)</div>
                                    </div>
                                </div>
                                
                                <div class="form-row-modern">
                                    <div class="form-group-modern">
                                        <label for="svuotamento-data-movimento" class="form-label-modern">
                                            <i class="fas fa-calendar-alt"></i>
                                            Data Movimento
                                        </label>
                                        <input type="date" class="form-control-modern" id="svuotamento-data-movimento" name="data_movimento" value="<?php echo date('Y-m-d'); ?>">
                                        <div class="form-help">Data in cui viene effettuato lo svuotamento</div>
                                    </div>
                                    
                                    <div class="form-group-modern">
                                        <label for="svuotamento-veicolo-targa" class="form-label-modern">
                                            <i class="fas fa-car"></i>
                                            Targa Veicolo
                                        </label>
                                        <input type="text" class="form-control-modern" id="svuotamento-veicolo-targa" name="veicolo_targa" placeholder="Es: AB123CD">
                                        <div class="form-help">Targa del veicolo (opzionale)</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Dettagli Trasporto - Card Secondaria -->
                        <div class="info-card secondary-card">
                            <div class="card-header-modern">
                                <div class="card-icon">
                                    <i class="fas fa-truck"></i>
                                </div>
                                <h6 class="card-title">Dettagli Trasporto</h6>
                                <div class="card-subtitle">Informazioni sul trasporto e destinazione</div>
                            </div>
                            <div class="card-body-modern">
                                <div class="form-row-modern">
                                    <div class="form-group-modern">
                                        <label for="svuotamento-numero-trasportatore" class="form-label-modern">
                                            <i class="fas fa-id-card"></i>
                                            Numero Trasportatore
                                        </label>
                                        <input type="text" class="form-control-modern" id="svuotamento-numero-trasportatore" name="numero_trasportatore" placeholder="Numero autorizzazione">
                                        <div class="form-help">Numero di autorizzazione del trasportatore</div>
                                    </div>
                                    
                                    <div class="form-group-modern">
                                        <label for="svuotamento-targa-mezzo" class="form-label-modern">
                                            <i class="fas fa-truck-moving"></i>
                                            Targa Mezzo Trasporto
                                        </label>
                                        <input type="text" class="form-control-modern" id="svuotamento-targa-mezzo" name="targa_mezzo" placeholder="Targa del mezzo">
                                        <div class="form-help">Targa del mezzo di trasporto</div>
                                    </div>
                                </div>
                                
                                <div class="form-row-modern">
                                    <div class="form-group-modern">
                                        <label for="svuotamento-destinazione" class="form-label-modern">
                                            <i class="fas fa-industry"></i>
                                            Destinazione Finale
                                        </label>
                                        <input type="text" class="form-control-modern" id="svuotamento-destinazione" name="destinazione_finale" placeholder="Impianto di destinazione">
                                        <div class="form-help">Impianto di destinazione finale</div>
                                    </div>
                                    
                                    <div class="form-group-modern">
                                        <label for="svuotamento-data-trasporto" class="form-label-modern">
                                            <i class="fas fa-calendar-check"></i>
                                            Data Trasporto
                                        </label>
                                        <input type="date" class="form-control-modern" id="svuotamento-data-trasporto" name="data_trasporto" value="<?php echo date('Y-m-d'); ?>">
                                        <div class="form-help">Data del trasporto</div>
                                    </div>
                                </div>
                                
                                <div class="form-row-modern">
                                    <div class="form-group-modern">
                                        <label for="svuotamento-numero-formulario" class="form-label-modern">
                                            <i class="fas fa-file-alt"></i>
                                            Numero Formulario
                                        </label>
                                        <input type="text" class="form-control-modern" id="svuotamento-numero-formulario" name="numero_formulario" placeholder="Numero formulario di trasporto">
                                        <div class="form-help">Numero del formulario di trasporto</div>
                                    </div>
                                    
                                    <div class="form-group-modern">
                                        <label for="svuotamento-certificato" class="form-label-modern">
                                            <i class="fas fa-certificate"></i>
                                            Certificato Trasportatore
                                        </label>
                                        <input type="text" class="form-control-modern" id="svuotamento-certificato" name="certificato_trasportatore" placeholder="Numero certificato">
                                        <div class="form-help">Numero del certificato del trasportatore</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Note - Card Finale -->
                        <div class="info-card note-card">
                            <div class="card-header-modern">
                                <div class="card-icon">
                                    <i class="fas fa-sticky-note"></i>
                                </div>
                                <h6 class="card-title">Note e Commenti</h6>
                                <div class="card-subtitle">Informazioni aggiuntive e note</div>
                            </div>
                            <div class="card-body-modern">
                                <div class="form-row-modern">
                                    <div class="form-group-modern full-width">
                                        <label for="svuotamento-note" class="form-label-modern">
                                            <i class="fas fa-comment"></i>
                                            Note Generali
                                        </label>
                                        <textarea class="form-control-modern" id="svuotamento-note" name="note" rows="3" placeholder="Note aggiuntive sull'operazione..."></textarea>
                                        <div class="form-help">Note generali sull'operazione di svuotamento</div>
                                    </div>
                                </div>
                                
                                <div class="form-row-modern">
                                    <div class="form-group-modern full-width">
                                        <label for="svuotamento-note-svuotamento" class="form-label-modern">
                                            <i class="fas fa-clipboard-check"></i>
                                            Note Svuotamento
                                        </label>
                                        <textarea class="form-control-modern" id="svuotamento-note-svuotamento" name="note_svuotamento" rows="2" placeholder="Note specifiche per lo svuotamento..."></textarea>
                                        <div class="form-help">Note specifiche relative allo svuotamento</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer modern-footer">
                        <div class="footer-content">
                            <button type="button" class="btn-modern btn-secondary-modern" data-bs-dismiss="modal">
                                <i class="fas fa-times"></i>
                                Annulla
                            </button>
                            <button type="submit" class="btn-modern btn-primary-modern" id="svuotamento-submit-btn">
                                <i class="fas fa-save"></i>
                                Registra Svuotamento
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Debug script per verificare il caricamento di Bootstrap
        document.addEventListener('DOMContentLoaded', function() {
            console.log('DOM loaded');
            console.log('Bootstrap available:', typeof bootstrap !== 'undefined');
            
            if (typeof bootstrap !== 'undefined') {
                console.log('Bootstrap version:', bootstrap.VERSION);
            }
            
            // Verifica che il modal esista
            const modalElement = document.getElementById('addTankModal');
            console.log('Modal element found:', !!modalElement);
            
            if (modalElement) {
                console.log('Modal classes:', modalElement.className);
            }
        });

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

        // Funzioni esistenti per la gestione serbatoi
        function showAddTankModal() {
            // Verifica che Bootstrap sia disponibile
            if (typeof bootstrap !== 'undefined') {
                const modalElement = document.getElementById('addTankModal');
                if (modalElement) {
                    console.log('Opening modal with Bootstrap');
                    const modal = new bootstrap.Modal(modalElement);
                    modal.show();
                } else {
                    console.error('Modal element not found');
                }
            } else {
                console.error('Bootstrap not available, using fallback');
                // Fallback per modal personalizzato
                document.getElementById('addTankModal').classList.add('active');
            }
        }

        function closeModal(modalId) {
            // Verifica che Bootstrap sia disponibile
            if (typeof bootstrap !== 'undefined') {
                const modalElement = document.getElementById(modalId);
                if (modalElement) {
                    const modal = bootstrap.Modal.getInstance(modalElement);
                    if (modal) {
                        modal.hide();
                    }
                }
            } else {
                // Fallback per modal personalizzato
                document.getElementById(modalId).classList.remove('active');
            }
            
            // Pulisci il form se è il modal per aggiungere serbatoio
            if (modalId === 'addTankModal') {
                const form = document.getElementById('addTankForm');
                if (form) {
                    form.reset();
                }
            }
        }

        // Rimuovi l'event listener duplicato - sarà gestito dal SerbatoiManager
        // document.getElementById('addTankForm').addEventListener('submit', function(event) {
        //     event.preventDefault();
        //     const formData = new FormData(this);
        //     formData.append('action', 'add_tank'); // Aggiungi l'azione per il file AJAX

        //     fetch('serbatoi_ajax.php', {
        //         method: 'POST',
        //         body: formData
        //     })
        //     .then(response => response.json())
        //     .then(data => {
        //         if (data.success) {
        //             alert('Serbatoio aggiunto con successo!');
        //             location.reload(); // Ricarica la pagina per aggiornare la griglia
        //             closeModal('addTankModal');
        //         } else {
        //             alert('Errore durante l\'aggiunta del serbatoio: ' + data.message);
        //         }
        //     })
        //     .catch(error => {
        //         console.error('Errore di rete:', error);
        //         alert('Si è verificato un errore durante l\'aggiunta del serbatoio.');
        //     });
        // });

        function refreshTankData() {
            // Implementazione per aggiornare dati serbatoi
            location.reload();
        }

        function showTankOperations(tankId) {
            // Implementazione per mostrare operazioni serbatoio
            alert('Operazioni serbatoio ' + tankId);
        }
        
        // Gestione checkbox peso da verificare
        document.addEventListener('DOMContentLoaded', function() {
            const pesoCheckbox = document.getElementById('svuotamento-peso-da-verificare');
            const pesoPresuntoGroup = document.getElementById('peso-presunto-group');
            const firInizialeGroup = document.getElementById('fir-iniziale-group');
            
            if (pesoCheckbox) {
                pesoCheckbox.addEventListener('change', function() {
                    if (this.checked) {
                        pesoPresuntoGroup.style.display = 'block';
                        firInizialeGroup.style.display = 'block';
                        
                        // Aggiungi animazione
                        pesoPresuntoGroup.style.opacity = '0';
                        firInizialeGroup.style.opacity = '0';
                        
                        setTimeout(() => {
                            pesoPresuntoGroup.style.transition = 'opacity 0.3s ease';
                            firInizialeGroup.style.transition = 'opacity 0.3s ease';
                            pesoPresuntoGroup.style.opacity = '1';
                            firInizialeGroup.style.opacity = '1';
                        }, 10);
                    } else {
                        pesoPresuntoGroup.style.display = 'none';
                        firInizialeGroup.style.display = 'none';
                    }
                });
            }
        });

        function showMovementHistory(tankId) {
            // Implementazione per mostrare cronologia movimenti
            alert('Cronologia serbatoio ' + tankId);
        }

        // La funzione quickMovement è ora definita in assets/js/serbatoi.js

        // Aggiorna timestamp ogni secondo
        setInterval(function() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('it-IT');
            document.getElementById('last-update').textContent = timeString;
        }, 1000);


    </script>

    <!-- Bootstrap JS - DEVE essere caricato PRIMA del nostro script -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Serbatoi JS - caricato DOPO Bootstrap -->
    <script src="../assets/js/serbatoi.js?v=<?= time() ?>"></script>

</body>
</html> 