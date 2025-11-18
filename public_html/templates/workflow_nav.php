<?php
/**
 * Template per il menu di navigazione del workflow
 * 
 * @param string $current_page - La pagina corrente per evidenziare lo step attivo
 */
function renderWorkflowNav($current_page = 'registrazione') {
    $steps = [
        'registrazione' => [
            'number' => 1,
            'title' => 'Richiedi Radiazione',
            'subtitle' => 'Registra nel Portale',
            'url' => 'registrazione.php'
        ],
        'radiazione' => [
            'number' => 2,
            'title' => 'Radiazione in Attesa',
            'subtitle' => 'Monitora stato',
            'url' => 'radiazione.php'
        ],
        'certificato' => [
            'number' => 3,
            'title' => 'Certificato Demolizione',
            'subtitle' => 'Emissione documento',
            'url' => 'certificato_rottamazione.php'
        ],
        'targhe' => [
            'number' => 4,
            'title' => 'Gestione Targhe',
            'subtitle' => 'Restituzione PRA',
            'url' => 'targhe.php'
        ]
    ];
    ?>
    <!-- Menu Workflow Navigation -->
    <div class="workflow-nav-container mb-4">
        <div class="workflow-nav">
            <div class="workflow-steps">
                <?php foreach ($steps as $key => $step): ?>
                <a href="<?= $step['url'] ?>" class="workflow-step <?= $current_page === $key ? 'active' : '' ?>">
                    <div class="step-number"><?= $step['number'] ?></div>
                    <div class="step-info">
                        <div class="step-title"><?= $step['title'] ?></div>
                        <div class="step-subtitle"><?= $step['subtitle'] ?></div>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
            <div class="workflow-home">
                <a href="dashboard_segreteria.php" class="home-btn">
                    <i class="fas fa-home"></i>
                    <span>Dashboard</span>
                </a>
            </div>
        </div>
    </div>
    <?php
}
?> 