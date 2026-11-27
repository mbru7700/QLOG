<?php
// mini_dashboard_plan_audits.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

// Récupérer les statistiques simplifiées
$stats = [];

// 1. Total des plans
$stats['total'] = $pdo->query("SELECT COUNT(*) as count FROM plan_audit_interne_smq")->fetch(PDO::FETCH_ASSOC)['count'];

// 2. Plans réalisés (programmes terminés)
$stats['realises'] = $pdo->query("SELECT COUNT(*) as count 
    FROM plan_audit_interne_smq pa 
    JOIN programme_audit_smq pr ON pr.idprogramme_audit = pa.idprogramme_audit 
    WHERE pr.statut = 'Réalisé'
")->fetch(PDO::FETCH_ASSOC)['count'];

// 3. Plans en cours (programmes non réalisés)
$stats['en_cours'] = $pdo->query("SELECT COUNT(*) as count 
    FROM plan_audit_interne_smq pa 
    JOIN programme_audit_smq pr ON pr.idprogramme_audit = pa.idprogramme_audit 
    WHERE pr.statut != 'Réalisé'
")->fetch(PDO::FETCH_ASSOC)['count'];

// 4. Plans du mois courant (notifications du mois courant)
$stats['ce_mois'] = $pdo->query("SELECT COUNT(*) as count  
    FROM notification_audit_smq na
    LEFT JOIN plan_audit_interne_smq pa ON pa.idnotification_audit = na.idnotification_audit
    WHERE MONTH(na.date_notif) = MONTH(CURDATE()) 
    AND YEAR(na.date_notif) = YEAR(CURDATE())
    AND pa.idplan_audit_interne IS NOT NULL
")->fetch(PDO::FETCH_ASSOC)['count'];

// 5. Plans par type d'audit
$types_audit = $pdo->query("SELECT 
    COALESCE(na.type_audits, 'Non spécifié') as type_audit,
    COUNT(pa.idplan_audit_interne) as nombre
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    GROUP BY na.type_audits
    ORDER BY nombre DESC
")->fetchAll(PDO::FETCH_ASSOC);

// 6. Prochains audits (dans les 30 jours)
$prochains_audits = $pdo->query("SELECT 
    pa.idplan_audit_interne,
    na.numero_notif,
    na.annee_notif,
    na.date_periode_debut,
    DATEDIFF(na.date_periode_debut, CURDATE()) as jours_restants
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    WHERE na.date_periode_debut >= CURDATE() 
    AND na.date_periode_debut <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ORDER BY na.date_periode_debut ASC
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);

// Taux de réalisation
$taux_realisation = $stats['total'] > 0 ? round(($stats['realises'] / $stats['total']) * 100, 1) : 0;
?>

<style>
    .stat-card {
        background: white;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        border-left: 4px solid #03224c;
        transition: transform 0.3s;
        height: 100%;
    }
    
    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 6px 12px rgba(0,0,0,0.15);
    }
    
    .stat-number {
        font-size: 2.5rem;
        font-weight: bold;
        color: #03224c;
        margin: 10px 0;
    }
    
    .stat-label {
        font-size: 1rem;
        color: #6c757d;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .stat-icon {
        font-size: 1.5rem;
        color: #03224c;
    }
    
    .progress-stat {
        height: 8px;
        border-radius: 4px;
        background-color: #e9ecef;
        margin-top: 10px;
        overflow: hidden;
    }
    
    .progress-fill {
        height: 100%;
        border-radius: 4px;
        transition: width 1s ease-in-out;
    }
    
    .type-badge {
        display: inline-block;
        padding: 4px 12px;
        margin: 2px;
        background-color: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 20px;
        font-size: 0.85rem;
    }
    
    .upcoming-audit-card {
        background: linear-gradient(135deg, #03224c, #1e4a8e);
        color: white;
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 10px;
    }
    
    .upcoming-title {
        font-size: 0.9rem;
        opacity: 0.9;
    }
    
    .upcoming-number {
        font-size: 1.2rem;
        font-weight: bold;
        margin: 5px 0;
    }
    
    .days-badge {
        display: inline-block;
        padding: 3px 10px;
        background: rgba(255,255,255,0.2);
        border-radius: 15px;
        font-size: 0.8rem;
        margin-top: 5px;
    }
    
    .card-header-custom {
        background: linear-gradient(135deg, #03224c, #1e4a8e);
        color: white;
        border-radius: 8px 8px 0 0 !important;
    }
</style>

<div class="container-fluid">
    <div class="row mb-4">
        <!-- Statistiques principales -->
        <div class="col-md-3 col-sm-6">
            <div class="stat-card">
                <div class="stat-label">
                    <i class="fas fa-clipboard-list stat-icon"></i>
                    <span>Total des Plans</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['total']); ?></div>
                <div class="progress-stat">
                    <div class="progress-fill bg-primary" style="width: 100%"></div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 col-sm-6">
            <div class="stat-card">
                <div class="stat-label">
                    <i class="fas fa-check-circle stat-icon text-success"></i>
                    <span>Plans Réalisés</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['realises']); ?></div>
                <div class="progress-stat">
                    <div class="progress-fill bg-success" style="width: <?php echo $taux_realisation; ?>%"></div>
                </div>
                <small class="text-muted"><?php echo $taux_realisation; ?>% de réalisation</small>
            </div>
        </div>
        
        <div class="col-md-3 col-sm-6">
            <div class="stat-card">
                <div class="stat-label">
                    <i class="fas fa-spinner stat-icon text-warning"></i>
                    <span>Plans en Cours</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['en_cours']); ?></div>
                <div class="progress-stat">
                    <div class="progress-fill bg-warning" style="width: <?php echo $stats['total'] > 0 ? round(($stats['en_cours'] / $stats['total']) * 100, 1) : 0; ?>%"></div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3 col-sm-6">
            <div class="stat-card">
                <div class="stat-label">
                    <i class="fas fa-calendar-alt stat-icon text-info"></i>
                    <span>Ce Mois</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['ce_mois']); ?></div>
                <div class="progress-stat">
                    <div class="progress-fill bg-info" style="width: 100%"></div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Types d'audit -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header card-header-custom">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-chart-pie mr-2"></i>Répartition par Type d'Audit
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($types_audit)): ?>
                        <div class="row">
                            <?php foreach ($types_audit as $type): ?>
                                <div class="col-12 mb-2">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="type-badge"><?php echo htmlspecialchars($type['type_audit']); ?></span>
                                        <span class="badge bg-primary"><?php echo $type['nombre']; ?></span>
                                    </div>
                                    <?php 
                                    $pourcentage = $stats['total'] > 0 ? round(($type['nombre'] / $stats['total']) * 100, 1) : 0;
                                    ?>
                                    <div class="progress-stat mt-1">
                                        <div class="progress-fill bg-primary" style="width: <?php echo $pourcentage; ?>%"></div>
                                    </div>
                                    <small class="text-muted"><?php echo $pourcentage; ?>%</small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-muted">Aucun type d'audit disponible</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Prochains audits -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header card-header-custom">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-calendar-check mr-2"></i>Prochains Audits (30 jours)
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($prochains_audits)): ?>
                        <?php foreach ($prochains_audits as $audit): ?>
                            <div class="upcoming-audit-card">
                                <div class="upcoming-title">
                                    <i class="fas fa-file-alt mr-1"></i>
                                    <?php echo htmlspecialchars($audit['numero_notif'] . ' ' . $audit['annee_notif']); ?>
                                </div>
                                <div class="upcoming-number">
                                    <?php echo date('d/m/Y', strtotime($audit['date_periode_debut'])); ?>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="days-badge">
                                        <?php if ($audit['jours_restants'] == 0): ?>
                                            Aujourd'hui
                                        <?php elseif ($audit['jours_restants'] == 1): ?>
                                            Demain
                                        <?php else: ?>
                                            Dans <?php echo $audit['jours_restants']; ?> jours
                                        <?php endif; ?>
                                    </span>
                                    <a href="imprimer_plan_audit.php?idplan_audit_interne=<?php echo $audit['idplan_audit_interne']; ?>" 
                                       target="_blank" class="text-white">
                                        <i class="fas fa-print"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-center text-muted">Aucun audit prévu dans les 30 prochains jours</p>
                    <?php endif; ?>
                    
                    <!-- Statistique supplémentaire -->
                    <div class="mt-3 p-3 bg-light rounded">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <i class="fas fa-chart-line text-primary mr-2"></i>
                                <span>Activité moyenne</span>
                            </div>
                            <div>
                                <?php 
                                $moyenne_mois = $pdo->query("SELECT 
                                    ROUND(COUNT(*) / COUNT(DISTINCT DATE_FORMAT(datesaizi, '%Y-%m')), 1) as moyenne
                                    FROM plan_audit_interne_smq
                                    WHERE datesaizi >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                                ")->fetch(PDO::FETCH_ASSOC)['moyenne'];
                                ?>
                                <span class="badge bg-primary"><?php echo $moyenne_mois ?: '0'; ?> plans/mois</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Animation des barres de progression
    $('.progress-fill').each(function() {
        var width = $(this).css('width');
        $(this).css('width', '0');
        setTimeout(() => {
            $(this).css('width', width);
        }, 500);
    });
});
</script>