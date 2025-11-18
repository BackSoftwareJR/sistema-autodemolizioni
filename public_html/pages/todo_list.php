<?php
/**
 * Todo List - Gestione attività quotidiane per operatori
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Verifica che l'utente sia un operatore
if (!isset($_SESSION['ruolo']) || $_SESSION['ruolo'] !== 'operatore') {
    set_flash_message('danger', 'Accesso non autorizzato. Solo gli operatori possono accedere a questa pagina.');
    redirect('dashboard.php');
}

// Gestione azioni AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'add_todo':
            $titolo = trim($_POST['titolo'] ?? '');
            $descrizione = trim($_POST['descrizione'] ?? '');
            $priorita = $_POST['priorita'] ?? 'media';
            
            if (empty($titolo)) {
                echo json_encode(['success' => false, 'message' => 'Titolo richiesto']);
                exit;
            }
            
            $data = [
                'titolo' => $titolo,
                'descrizione' => $descrizione,
                'priorita' => $priorita,
                'completato' => 0,
                'operatore_id' => $_SESSION['user_id'],
                'data_creazione' => date('Y-m-d H:i:s'),
                'data_scadenza' => $_POST['data_scadenza'] ?? null
            ];
            
            $todoId = db_insert('todo_list', $data);
            
            if ($todoId) {
                echo json_encode(['success' => true, 'message' => 'Attività aggiunta con successo']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Errore durante l\'aggiunta']);
            }
            exit;
            
        case 'toggle_todo':
            $todoId = (int)($_POST['todo_id'] ?? 0);
            $completato = (int)($_POST['completato'] ?? 0);
            
            if ($todoId) {
                $result = db_update('todo_list', ['completato' => $completato], ['id' => $todoId]);
                echo json_encode(['success' => $result, 'message' => $result ? 'Stato aggiornato' : 'Errore']);
            } else {
                echo json_encode(['success' => false, 'message' => 'ID non valido']);
            }
            exit;
            
        case 'delete_todo':
            $todoId = (int)($_POST['todo_id'] ?? 0);
            
            if ($todoId) {
                $result = db_query("DELETE FROM todo_list WHERE id = ?", [$todoId]);
                echo json_encode(['success' => $result, 'message' => $result ? 'Attività eliminata' : 'Errore']);
            } else {
                echo json_encode(['success' => false, 'message' => 'ID non valido']);
            }
            exit;
    }
}

// Ottieni todo list dell'operatore
$todo_items = db_get_rows("
    SELECT * FROM todo_list 
    WHERE operatore_id = ? 
    ORDER BY priorita DESC, data_creazione DESC
", [$_SESSION['user_id']]);

// Statistiche
$stats = [
    'totali' => count($todo_items),
    'completati' => count(array_filter($todo_items, function($item) { return $item['completato']; })),
    'in_corso' => count(array_filter($todo_items, function($item) { return !$item['completato']; })),
    'alta_priorita' => count(array_filter($todo_items, function($item) { return $item['priorita'] === 'alta' && !$item['completato']; }))
];
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Todo List - <?= APP_NAME ?></title>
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

        .back-button span {
            font-size: 1rem;
            font-weight: 600;
        }

        /* Main Content */
        .main-content {
            padding: 2rem;
            max-width: 1200px;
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

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            text-align: center;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        /* Todo Form */
        .todo-form {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            font-size: 0.9rem;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--gray-300);
            border-radius: 8px;
            font-size: 1rem;
            color: var(--gray-800);
            background: var(--gray-100);
            transition: border-color 0.2s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
            background: var(--white);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        .btn-primary {
            background: var(--primary-color);
            color: var(--white);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        /* Todo List */
        .todo-list {
            background: var(--white);
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            overflow: hidden;
        }

        .todo-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.5rem;
            border-bottom: 1px solid var(--gray-100);
            transition: background 0.2s;
        }

        .todo-item:last-child {
            border-bottom: none;
        }

        .todo-item:hover {
            background: var(--gray-50);
        }

        .todo-item.completed {
            opacity: 0.6;
            background: var(--gray-50);
        }

        .todo-checkbox {
            width: 20px;
            height: 20px;
            border: 2px solid var(--gray-300);
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
        }

        .todo-checkbox.checked {
            background: var(--success-color);
            border-color: var(--success-color);
        }

        .todo-content {
            flex: 1;
        }

        .todo-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .todo-description {
            color: var(--gray-600);
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .todo-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.8rem;
            color: var(--gray-500);
        }

        .priority-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .priority-alta {
            background: var(--danger-color);
            color: var(--white);
        }

        .priority-media {
            background: var(--warning-color);
            color: var(--white);
        }

        .priority-bassa {
            background: var(--success-color);
            color: var(--white);
        }

        .todo-actions {
            display: flex;
            gap: 0.5rem;
        }

        .btn-icon {
            width: 32px;
            height: 32px;
            border: 1px solid var(--gray-300);
            background: var(--white);
            color: var(--gray-600);
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-icon:hover {
            background: var(--danger-color);
            color: var(--white);
            border-color: var(--danger-color);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .todo-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .todo-actions {
                align-self: flex-end;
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
                    <i class="fas fa-tasks"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Todo List</div>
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
                        <a href="dashboard_operatore.php" class="dropdown-item">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard Operatore</span>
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
        <a href="dashboard_operatore.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Torna alla Dashboard</span>
        </a>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="dashboard-header">
            <h1 class="dashboard-title">
                Todo List
                <i class="fas fa-tasks"></i>
            </h1>
            <p class="dashboard-subtitle">Gestisci le tue attività quotidiane e priorità</p>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?= $stats['totali'] ?></div>
                <div class="stat-label">Attività Totali</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['in_corso'] ?></div>
                <div class="stat-label">In Corso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['completati'] ?></div>
                <div class="stat-label">Completate</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['alta_priorita'] ?></div>
                <div class="stat-label">Alta Priorità</div>
            </div>
        </div>

        <!-- Add Todo Form -->
        <div class="todo-form">
            <h3 style="margin-bottom: 1.5rem;">Aggiungi Nuova Attività</h3>
            <form id="addTodoForm">
                <div class="form-row">
                    <div class="form-group">
                        <label for="titolo">Titolo *</label>
                        <input type="text" id="titolo" name="titolo" required>
                    </div>
                    <div class="form-group">
                        <label for="priorita">Priorità</label>
                        <select id="priorita" name="priorita">
                            <option value="bassa">Bassa</option>
                            <option value="media" selected>Media</option>
                            <option value="alta">Alta</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="descrizione">Descrizione</label>
                        <textarea id="descrizione" name="descrizione" rows="3"></textarea>
                    </div>
                    <div class="form-group">
                        <label for="data_scadenza">Data Scadenza</label>
                        <input type="date" id="data_scadenza" name="data_scadenza">
                    </div>
                </div>
                <button type="submit" class="btn-primary">
                    <i class="fas fa-plus"></i>
                    Aggiungi Attività
                </button>
            </form>
        </div>

        <!-- Todo List -->
        <div class="todo-list">
            <?php if (empty($todo_items)): ?>
            <div style="padding: 3rem; text-align: center; color: var(--gray-600);">
                <i class="fas fa-clipboard-list" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                <h3>Nessuna attività</h3>
                <p>Aggiungi la tua prima attività per iniziare</p>
            </div>
            <?php else: ?>
            <?php foreach ($todo_items as $todo): ?>
            <div class="todo-item <?= $todo['completato'] ? 'completed' : '' ?>" data-id="<?= $todo['id'] ?>">
                <div class="todo-checkbox <?= $todo['completato'] ? 'checked' : '' ?>" onclick="toggleTodo(<?= $todo['id'] ?>, <?= $todo['completato'] ? 0 : 1 ?>)">
                    <?php if ($todo['completato']): ?>
                    <i class="fas fa-check"></i>
                    <?php endif; ?>
                </div>
                <div class="todo-content">
                    <div class="todo-title"><?= htmlspecialchars($todo['titolo']) ?></div>
                    <?php if (!empty($todo['descrizione'])): ?>
                    <div class="todo-description"><?= htmlspecialchars($todo['descrizione']) ?></div>
                    <?php endif; ?>
                    <div class="todo-meta">
                        <span class="priority-badge priority-<?= $todo['priorita'] ?>">
                            <?= ucfirst($todo['priorita']) ?>
                        </span>
                        <span>Creata: <?= date('d/m/Y H:i', strtotime($todo['data_creazione'])) ?></span>
                        <?php if ($todo['data_scadenza']): ?>
                        <span>Scadenza: <?= date('d/m/Y', strtotime($todo['data_scadenza'])) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="todo-actions">
                    <button class="btn-icon" onclick="deleteTodo(<?= $todo['id'] ?>)" title="Elimina">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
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

        // Gestione form aggiunta todo
        document.getElementById('addTodoForm').addEventListener('submit', function(event) {
            event.preventDefault();
            
            const formData = new FormData(this);
            formData.append('action', 'add_todo');
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Errore: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Errore:', error);
                alert('Si è verificato un errore');
            });
        });

        // Toggle completamento todo
        function toggleTodo(todoId, completato) {
            const formData = new FormData();
            formData.append('action', 'toggle_todo');
            formData.append('todo_id', todoId);
            formData.append('completato', completato);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Errore: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Errore:', error);
                alert('Si è verificato un errore');
            });
        }

        // Elimina todo
        function deleteTodo(todoId) {
            if (!confirm('Sei sicuro di voler eliminare questa attività?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete_todo');
            formData.append('todo_id', todoId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Errore: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Errore:', error);
                alert('Si è verificato un errore');
            });
        }
    </script>
</body>
</html> 