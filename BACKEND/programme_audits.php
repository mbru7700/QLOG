<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Vérifier et créer le dossier GEDQLOG si nécessaire
$uploadDir = __DIR__ . '/GEDQLOG/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filtrage dynamique
$filterAnneeDebut = isset($_GET['filterAnneeDebut']) ? $_GET['filterAnneeDebut'] : '';
$filterAnneeFin = isset($_GET['filterAnneeFin']) ? $_GET['filterAnneeFin'] : '';
$filterTypeAudit = isset($_GET['filterTypeAudit']) ? $_GET['filterTypeAudit'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';

// Requête SQL avec pagination et filtrage
$sql = "SELECT
        pa.idprogramme_audit, pa.annee, pa.type_audit, pa.systeme_concerne,
        pa.criteres_audit, pa.processus_concerne, pa.auditeurs, pa.frequence,
        pa.periode, pa.statut, pa.observations, pa.date_creation,
        pa.daterealise_audit_debut, pa.daterealise_audit_fin,
        pa.rapport_audit
    FROM programme_audit_smq pa
    WHERE 1=1
";

// Application des filtres
if (!empty($filterAnneeDebut) && !empty($filterAnneeFin)) {
    $sql .= " AND pa.annee BETWEEN :filterAnneeDebut AND :filterAnneeFin";
} elseif (!empty($filterAnneeDebut)) {
    $sql .= " AND pa.annee >= :filterAnneeDebut";
} elseif (!empty($filterAnneeFin)) {
    $sql .= " AND pa.annee <= :filterAnneeFin";
}

if (!empty($filterTypeAudit)) {
    $sql .= " AND pa.type_audit = :filterTypeAudit";
}
if (!empty($filterStatut)) {
    $sql .= " AND pa.statut = :filterStatut";
}

$sql .= " ORDER BY pa.idprogramme_audit DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

// Liaison des paramètres
if (!empty($filterAnneeDebut) && !empty($filterAnneeFin)) {
    $stmt->bindValue(':filterAnneeDebut', $filterAnneeDebut, PDO::PARAM_STR);
    $stmt->bindValue(':filterAnneeFin', $filterAnneeFin, PDO::PARAM_STR);
} elseif (!empty($filterAnneeDebut)) {
    $stmt->bindValue(':filterAnneeDebut', $filterAnneeDebut, PDO::PARAM_STR);
} elseif (!empty($filterAnneeFin)) {
    $stmt->bindValue(':filterAnneeFin', $filterAnneeFin, PDO::PARAM_STR);
}

if (!empty($filterTypeAudit)) {
    $stmt->bindValue(':filterTypeAudit', $filterTypeAudit, PDO::PARAM_STR);
}
if (!empty($filterStatut)) {
    $stmt->bindValue(':filterStatut', $filterStatut, PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$programmes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "SELECT COUNT(*) FROM programme_audit_smq pa WHERE 1=1";

if (!empty($filterAnneeDebut) && !empty($filterAnneeFin)) {
    $countSql .= " AND pa.annee BETWEEN :filterAnneeDebut AND :filterAnneeFin";
} elseif (!empty($filterAnneeDebut)) {
    $countSql .= " AND pa.annee >= :filterAnneeDebut";
} elseif (!empty($filterAnneeFin)) {
    $countSql .= " AND pa.annee <= :filterAnneeFin";
}

if (!empty($filterTypeAudit)) {
    $countSql .= " AND pa.type_audit = :filterTypeAudit";
}
if (!empty($filterStatut)) {
    $countSql .= " AND pa.statut = :filterStatut";
}

$countStmt = $pdo->prepare($countSql);

// Liaison des paramètres pour le comptage
if (!empty($filterAnneeDebut) && !empty($filterAnneeFin)) {
    $countStmt->bindValue(':filterAnneeDebut', $filterAnneeDebut, PDO::PARAM_STR);
    $countStmt->bindValue(':filterAnneeFin', $filterAnneeFin, PDO::PARAM_STR);
} elseif (!empty($filterAnneeDebut)) {
    $countStmt->bindValue(':filterAnneeDebut', $filterAnneeDebut, PDO::PARAM_STR);
} elseif (!empty($filterAnneeFin)) {
    $countStmt->bindValue(':filterAnneeFin', $filterAnneeFin, PDO::PARAM_STR);
}

if (!empty($filterTypeAudit)) {
    $countStmt->bindValue(':filterTypeAudit', $filterTypeAudit, PDO::PARAM_STR);
}
if (!empty($filterStatut)) {
    $countStmt->bindValue(':filterStatut', $filterStatut, PDO::PARAM_STR);
}

$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Récupérer les listes pour les filtres et les formulaires
$anneesList = $pdo->query("SELECT DISTINCT annee FROM programme_audit_smq ORDER BY annee DESC")->fetchAll(PDO::FETCH_ASSOC);
$processusList = $pdo->query("SELECT idprocessus, CONCAT(codeprocessus) AS processus_concerne FROM processus_smq ORDER BY codeprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper -->
<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>GESTION DES PROGRAMMES D'AUDIT</b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header d-flex justify-content-between align-items-center" style="background-color:#03224c;color:white">
                    <?php if ($isAdmin): ?>
                        <button type="button" class="btn btn-success" data-toggle="modal" data-target="#addModal">
                            <i class="fas fa-plus"></i> Ajouter un programme d'audit
                        </button>
                    <?php endif; ?>

                    <!-- Extraction Excel -->
                    <a target="_blank"
                       title="Extraction du programme d'audit"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire ce programme au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_programme_audit.php">
                        <img src="login-form/images/logoexcle.png" alt="Excel" style="height: 20px; width: auto; margin-right: 5px;">
                        EXTRACTION EXCEL
                    </a>
                </div>
                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="programme_audits.php">
                        <div class="row">
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Année début:</label>
                                    <select name="filterAnneeDebut" class="form-control select2">
                                        <option value="">Toutes</option>
                                        <?php foreach ($anneesList as $annee): ?>
                                            <option value="<?php echo htmlspecialchars($annee['annee']); ?>" <?php echo ($filterAnneeDebut == $annee['annee']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($annee['annee']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Année fin:</label>
                                    <select name="filterAnneeFin" class="form-control select2">
                                        <option value="">Toutes</option>
                                        <?php foreach ($anneesList as $annee): ?>
                                            <option value="<?php echo htmlspecialchars($annee['annee']); ?>" <?php echo ($filterAnneeFin == $annee['annee']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($annee['annee']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Type d'audit:</label>
                                    <select name="filterTypeAudit" class="form-control select2">
                                        <option value="">Tous</option>
                                        <option value="Audit Interne" <?php echo ($filterTypeAudit == 'Audit Interne') ? 'selected' : ''; ?>>Audit Interne</option>
                                        <option value="Audit de certification / renouvellement" <?php echo ($filterTypeAudit == 'Audit de certification / renouvellement') ? 'selected' : ''; ?>>Audit de certification / renouvellement</option>
                                        <option value="Audit de suivi" <?php echo ($filterTypeAudit == 'Audit de suivi') ? 'selected' : ''; ?>>Audit de suivi</option>
                                        <option value="Audit Interne | Indépendant" <?php echo ($filterTypeAudit == 'Audit Interne | Indépendant') ? 'selected' : ''; ?>>Audit Interne | Indépendant</option>
                                        <option value="Audit service" <?php echo ($filterTypeAudit == 'Audit service') ? 'selected' : ''; ?>>Audit service</option>
                                        <option value="Audit processus" <?php echo ($filterTypeAudit == 'Audit processus') ? 'selected' : ''; ?>>Audit processus</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Statut:</label>
                                    <select name="filterStatut" class="form-control select2">
                                        <option value="">Tous</option>
                                        <option value="Réalisé" <?php echo ($filterStatut == 'Réalisé') ? 'selected' : ''; ?>>Réalisé</option>
                                        <option value="Non réalisé" <?php echo ($filterStatut == 'Non réalisé') ? 'selected' : ''; ?>>Non réalisé</option>
                                        <option value="Planifié" <?php echo ($filterStatut == 'Planifié') ? 'selected' : ''; ?>>Planifié</option>
                                        <option value="Non Planifié" <?php echo ($filterStatut == 'Non Planifié') ? 'selected' : ''; ?>>Non Planifié</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Rechercher
                                    </button>
                                    <button type="button" onclick="imprimerProgramme()" class="btn btn-info">
                                        <i class="fas fa-print"></i> Imprimer
                                    </button>
                                    <a href="programme_audits.php" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Nombre total de programmes -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total de programmes d'audit :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>

                    <!-- Tableau des programmes -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>N°#ID</th>
                                    <th>Date Opération</th>
                                    <th>Année</th>
                                    <th>Type d'audit</th>
                                    <th>Système concerné</th>
                                    <th>Critères d'audit</th>
                                    <th>Processus concernés</th>
                                    <th>Auditeurs</th>
                                    <th>Fréquence</th>
                                    <th>Période</th>
                                    <th>Statut</th>
                                    <th>Observations</th>
                                    <th>Rapport</th>

                                    <?php if ($isAdmin): ?>
                                        <th>Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($programmes)): ?>
                                    <tr>
                                        <td colspan="14" class="text-center text-muted py-4">
                                            <i class="fas fa-calendar-alt fa-2x mb-2"></i><br>
                                            Aucun programme d'audit trouvé.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($programmes as $index => $pa): ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td><?php echo htmlspecialchars($pa['date_creation']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['annee']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['type_audit']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['systeme_concerne']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['criteres_audit']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['processus_concerne']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['auditeurs']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['frequence']); ?></td>
                                            <td><?php echo htmlspecialchars($pa['periode']); ?></td>
                                            

                                            
                                               <td class="text-center align-middle">
    <?php
        $statut = htmlspecialchars($pa['statut']);

        $dateDebutBrute = $pa['daterealise_audit_debut'];
        $dateFinBrute   = $pa['daterealise_audit_fin'];

        // Styles des statuts
        $styles = [
            'Réalisé'       => 'background-color:#28a745;color:#fff;padding:6px 12px;border-radius:20px;font-weight:bold;text-transform:uppercase;display:inline-block;',
            'Non réalisé'   => 'background-color:#dc3545;color:#fff;padding:6px 12px;border-radius:20px;font-weight:bold;text-transform:uppercase;display:inline-block;',
            'Planifié'      => 'background-color:#17a2b8;color:#fff;padding:6px 12px;border-radius:20px;font-weight:bold;text-transform:uppercase;display:inline-block;',
            'Non Planifié'  => 'background-color:#6c757d;color:#fff;padding:6px 12px;border-radius:20px;font-weight:bold;text-transform:uppercase;display:inline-block;',
        ];

        $style = $styles[$statut] ?? '';
        $statutText = $statut;

        // Formatage des dates UNIQUEMENT si elles sont valides
        $dateDebut = (!empty($dateDebutBrute) && $dateDebutBrute !== '0000-00-00')
            ? date('d/m/Y', strtotime($dateDebutBrute))
            : '';

        $dateFin = (!empty($dateFinBrute) && $dateFinBrute !== '0000-00-00')
            ? date('d/m/Y', strtotime($dateFinBrute))
            : '';

        // Affichage des dates seulement pour le statut Réalisé
        if ($statut === 'Réalisé' && ($dateDebut || $dateFin)) {
            $statutText .= "<br>
                <small style='font-weight:normal;text-transform:none;'>
                    du $dateDebut au $dateFin
                </small>";
        }

        echo "<span style=\"$style\">$statutText</span>";
    ?>
</td>

                                            <td><?php echo htmlspecialchars($pa['observations']); ?></td>
                                            <td class="text-center">
                                                <?php if (!empty($pa['rapport_audit'])): ?>
                                                    <?php
                                                        // Afficher le nom original du fichier
                                                        $fileName = $pa['rapport_audit'];
                                                        // Si le nom contient un underscore, prendre la partie après le dernier underscore
                                                        if (strpos($fileName, '_') !== false) {
                                                            $parts = explode('_', $fileName);
                                                            $displayName = end($parts);
                                                        } else {
                                                            $displayName = $fileName;
                                                        }
                                                    ?>
                                                    <button type="button" class="btn btn-info btn-sm" onclick="voirRapport(<?php echo $pa['idprogramme_audit']; ?>, '<?php echo htmlspecialchars($fileName); ?>')">
                                                        <i class="fas fa-eye"></i> Voir
                                                    </button>
                                                    <br>
                                                    <small><?php echo htmlspecialchars($displayName); ?></small>
                                                <?php else: ?>
                                                    <span class="badge badge-secondary">Aucun rapport</span>
                                                <?php endif; ?>
                                            </td>

                                            <?php if ($isAdmin): ?>
                                                <td>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $pa['idprogramme_audit']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $pa['idprogramme_audit']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">Modifier le programme d'audit</h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <form id="editForm<?php echo $pa['idprogramme_audit']; ?>" method="POST" action="update_programme_audit.php" enctype="multipart/form-data">
                                                            <input type="hidden" name="idprogramme_audit" value="<?php echo $pa['idprogramme_audit']; ?>">
                                                            <input type="hidden" name="current_rapport" value="<?php echo htmlspecialchars($pa['rapport_audit'] ?? ''); ?>">
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Année:</label>
                                                                        <input type="text" name="annee" class="form-control" value="<?php echo htmlspecialchars($pa['annee']); ?>" required>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Type d'audit:</label>
                                                                        <select name="type_audit" class="form-control select2" required>
                                                                            <option value="Audit Interne" <?php echo ($pa['type_audit'] == 'Audit Interne') ? 'selected' : ''; ?>>Audit Interne</option>
                                                                            <option value="Audit de certification / renouvellement" <?php echo ($pa['type_audit'] == 'Audit de certification / renouvellement') ? 'selected' : ''; ?>>Audit de certification / renouvellement</option>
                                                                            <option value="Audit de suivi" <?php echo ($pa['type_audit'] == 'Audit de suivi') ? 'selected' : ''; ?>>Audit de suivi</option>
                                                                            <option value="Audit Interne | Indépendant" <?php echo ($pa['type_audit'] == 'Audit Interne | Indépendant') ? 'selected' : ''; ?>>Audit Interne | Indépendant</option>
                                                                            <option value="Audit service" <?php echo ($pa['type_audit'] == 'Audit service') ? 'selected' : ''; ?>>Audit service</option>
                                                                            <option value="Audit processus" <?php echo ($pa['type_audit'] == 'Audit processus') ? 'selected' : ''; ?>>Audit processus</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Système concerné:</label>
                                                                        <div class="form-check">
                                                                            <input class="form-check-input" type="radio" name="systeme_concerne" value="SMQ" <?php echo ($pa['systeme_concerne'] == 'SMQ') ? 'checked' : ''; ?>>
                                                                            <label class="form-check-label">SMQ</label>
                                                                        </div>
                                                                        <div class="form-check">
                                                                            <input class="form-check-input" type="radio" name="systeme_concerne" value="Système de sécurité de l'aviation civile" <?php echo ($pa['systeme_concerne'] == 'Système de sécurité de l\'aviation civile') ? 'checked' : ''; ?>>
                                                                            <label class="form-check-label">Système de sécurité de l'aviation civile</label>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Critères d'audit:</label>
                                                                        <textarea name="criteres_audit" class="form-control" rows="3"><?php echo htmlspecialchars($pa['criteres_audit']); ?></textarea>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <div class="form-group">
                                                                        <label>Processus concernés:</label>
                                                                        <select name="processus_concerne[]" class="form-control select2-multiple" multiple="multiple">
                                                                            <option value="Tous les processus" <?php echo (strpos($pa['processus_concerne'], 'Tous les processus') !== false) ? 'selected' : ''; ?>>Tous les processus</option>
                                                                            <?php foreach ($processusList as $processus): ?>
                                                                                <option value="<?php echo htmlspecialchars($processus['processus_concerne']); ?>" <?php echo (strpos($pa['processus_concerne'], $processus['processus_concerne']) !== false) ? 'selected' : ''; ?>>
                                                                                    <?php echo htmlspecialchars($processus['processus_concerne']); ?>
                                                                                </option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Auditeurs:</label>
                                                                        <select name="auditeurs" class="form-control select2">
                                                                            <option value="ANAC" <?php echo ($pa['auditeurs'] == 'ANAC') ? 'selected' : ''; ?>>ANAC</option>
                                                                            <option value="Bureau Veritas" <?php echo ($pa['auditeurs'] == 'Bureau Veritas') ? 'selected' : ''; ?>>Bureau Veritas</option>
                                                                            <option value="EasyManagement" <?php echo ($pa['auditeurs'] == 'EasyManagement') ? 'selected' : ''; ?>>EasyManagement</option>
                                                                            <option value="AUTRES" <?php echo ($pa['auditeurs'] == 'AUTRES') ? 'selected' : ''; ?>>AUTRES</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Fréquence:</label>
                                                                        <div class="form-check">
                                                                            <input class="form-check-input" type="radio" name="frequence" value="Annuelle" <?php echo ($pa['frequence'] == 'Annuelle') ? 'checked' : ''; ?>>
                                                                            <label class="form-check-label">Annuelle</label>
                                                                        </div>
                                                                        <div class="form-check">
                                                                            <input class="form-check-input" type="radio" name="frequence" value="Ponctuelle" <?php echo ($pa['frequence'] == 'Ponctuelle') ? 'checked' : ''; ?>>
                                                                            <label class="form-check-label">Ponctuelle</label>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Période:</label>
                                                                        <select name="periode" class="form-control select2">
                                                                            <option value="1er trimestre" <?php echo ($pa['periode'] == '1er trimestre') ? 'selected' : ''; ?>>1er trimestre</option>
                                                                            <option value="2nd Trimestre" <?php echo ($pa['periode'] == '2nd Trimestre') ? 'selected' : ''; ?>>2nd Trimestre</option>
                                                                            <option value="3ème trimestre" <?php echo ($pa['periode'] == '3ème trimestre') ? 'selected' : ''; ?>>3ème trimestre</option>
                                                                            <option value="4ème Trimestre" <?php echo ($pa['periode'] == '4ème Trimestre') ? 'selected' : ''; ?>>4ème Trimestre</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Statut:</label>
                                                                        <select name="statut" class="form-control select2" id="statutSelect<?php echo $pa['idprogramme_audit']; ?>" onchange="toggleRapportField(<?php echo $pa['idprogramme_audit']; ?>)">
                                                                            <option value="Réalisé" <?php echo ($pa['statut'] == 'Réalisé') ? 'selected' : ''; ?>>Réalisé</option>
                                                                            <option value="Non réalisé" <?php echo ($pa['statut'] == 'Non réalisé') ? 'selected' : ''; ?>>Non réalisé</option>
                                                                            <option value="Planifié" <?php echo ($pa['statut'] == 'Planifié') ? 'selected' : ''; ?>>Planifié</option>
                                                                            <option value="Non Planifié" <?php echo ($pa['statut'] == 'Non Planifié') ? 'selected' : ''; ?>>Non Planifié</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            
                                                            <!-- Champ rapport d'audit (conditionnel) -->
                                                            <div class="row" id="rapportRow<?php echo $pa['idprogramme_audit']; ?>" style="display: <?php echo ($pa['statut'] == 'Réalisé') ? 'block' : 'none'; ?>;">
                                                                <div class="col-md-12">
                                                                    <div class="form-group">
                                                                        <label>Rapport d'audit:</label>
                                                                        <input type="file" name="rapport_audit" class="form-control-file" id="fileInput<?php echo $pa['idprogramme_audit']; ?>" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx" <?php echo ($pa['statut'] == 'Réalisé' && empty($pa['rapport_audit'])) ? 'required' : ''; ?>>
                                                                        <small class="form-text text-muted">
                                                                            Formats acceptés : PDF, Word, Excel, PowerPoint (max 10MB)
                                                                        </small>
                                                                        <?php if (!empty($pa['rapport_audit'])): ?>
                                                                            <div class="mt-2">
                                                                                <small>Rapport actuel :</small>
                                                                                <br>
                                                                                <?php
                                                                                    $fileName = $pa['rapport_audit'];
                                                                                    if (strpos($fileName, '_') !== false) {
                                                                                        $parts = explode('_', $fileName);
                                                                                        $displayName = end($parts);
                                                                                    } else {
                                                                                        $displayName = $fileName;
                                                                                    }
                                                                                ?>
                                                                                <a href="GEDQLOG/<?php echo htmlspecialchars($fileName); ?>" target="_blank" class="btn btn-sm btn-outline-info">
                                                                                    <i class="fas fa-download"></i> <?php echo htmlspecialchars($displayName); ?>
                                                                                </a>
                                                                                <button type="button" class="btn btn-sm btn-danger" onclick="supprimerRapport(<?php echo $pa['idprogramme_audit']; ?>)">
                                                                                    <i class="fas fa-trash"></i> Supprimer
                                                                                </button>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <div class="form-group">
                                                                        <label>Observations:</label>
                                                                        <textarea name="observations" class="form-control" rows="3"><?php echo htmlspecialchars($pa['observations']); ?></textarea>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                                                                <button type="submit" class="btn btn-primary">
                                                                    <i class="fas fa-save"></i> Enregistrer
                                                                </button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterAnneeDebut=<?php echo urlencode($filterAnneeDebut); ?>&filterAnneeFin=<?php echo urlencode($filterAnneeFin); ?>&filterTypeAudit=<?php echo urlencode($filterTypeAudit); ?>&filterStatut=<?php echo urlencode($filterStatut); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterAnneeDebut=<?php echo urlencode($filterAnneeDebut); ?>&filterAnneeFin=<?php echo urlencode($filterAnneeFin); ?>&filterTypeAudit=<?php echo urlencode($filterTypeAudit); ?>&filterStatut=<?php echo urlencode($filterStatut); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterAnneeDebut=<?php echo urlencode($filterAnneeDebut); ?>&filterAnneeFin=<?php echo urlencode($filterAnneeFin); ?>&filterTypeAudit=<?php echo urlencode($filterTypeAudit); ?>&filterStatut=<?php echo urlencode($filterStatut); ?>">
                                            <span>Suivant &raquo;</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1" role="dialog" aria-labelledby="addModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title" id="addModalLabel">
                    <i class="fas fa-calendar-alt"></i> Ajouter un nouveau programme d'audit
                </h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="addForm" method="POST" action="create_programme_audit.php">
                    <input type="hidden" name="date_creation" value="<?php echo date('d-m-Y H:i:s'); ?>">

                    <!-- Section 1: Informations générales -->
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8faf8;">
                            <h6 class="mb-0"><i class="fas fa-info-circle"></i> Informations générales</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Année <span class="text-danger">*</span></label>
                                        <input type="text" name="annee" class="form-control" placeholder="Ex: 2025" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Type d'audit <span class="text-danger">*</span></label>
                                        <select name="type_audit" class="form-control select2" required>
                                            <option value="">Sélectionnez...</option>
                                            <option value="Audit Interne">Audit Interne</option>
                                            <option value="Audit de certification / renouvellement">Audit de certification / renouvellement</option>
                                            <option value="Audit de suivi">Audit de suivi</option>
                                            <option value="Audit Interne | Indépendant">Audit Interne | Indépendant</option>
                                            <option value="Audit service">Audit service</option>
                                            <option value="Audit processus">Audit processus</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Système concerné <span class="text-danger">*</span></label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="systeme_concerne" value="SMQ" checked>
                                            <label class="form-check-label">SMQ</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="systeme_concerne" value="Système de sécurité de l'aviation civile">
                                            <label class="form-check-label">Système de sécurité de l'aviation civile</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Critères et processus -->
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-tasks"></i> Critères et processus</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Critères d'audit</label>
                                        <textarea name="criteres_audit" class="form-control" rows="3" placeholder="Décrivez les critères d'audit..."></textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Processus concernés <span class="text-danger">*</span></label>
                                        <select name="processus_concerne[]" class="form-control select2-multiple" multiple="multiple" required>
                                            <option value="Tous les processus" selected>Tous les processus</option>
                                            <?php foreach ($processusList as $processus): ?>
                                                <option value="<?php echo htmlspecialchars($processus['processus_concerne']); ?>">
                                                    <?php echo htmlspecialchars($processus['processus_concerne']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text text-muted">
                                            Maintenez la touche <kbd>Ctrl</kbd> (ou <kbd>Cmd</kbd> sur Mac) enfoncée pour sélectionner plusieurs processus.
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Détails supplémentaires -->
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-cogs"></i> Détails supplémentaires</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Auditeurs <span class="text-danger">*</span></label>
                                        <select name="auditeurs" class="form-control select2" required>
                                            <option value="">Sélectionnez...</option>
                                            <option value="ANAC">ANAC</option>
                                            <option value="EasyManagement">EasyManagement</option>
                                            <option value="Bureau Veritas">Bureau Veritas</option>
                                            <option value="AUTRES">AUTRES</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Fréquence <span class="text-danger">*</span></label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="frequence" value="Annuelle" checked>
                                            <label class="form-check-label">Annuelle</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="frequence" value="Ponctuelle">
                                            <label class="form-check-label">Ponctuelle</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Période <span class="text-danger">*</span></label>
                                        <select name="periode" class="form-control select2" required>
                                            <option value="">Sélectionnez...</option>
                                            <option value="1er trimestre">1er trimestre</option>
                                            <option value="2nd Trimestre">2nd Trimestre</option>
                                            <option value="3ème trimestre">3ème trimestre</option>
                                            <option value="4ème Trimestre">4ème Trimestre</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Statut <span class="text-danger">*</span></label>
                                        <select name="statut" class="form-control select2" required id="addStatutSelect">
                                            <option value="">Sélectionnez...</option>
                                            <option value="Réalisé">Réalisé</option>
                                            <option value="Non réalisé">Non réalisé</option>
                                            <option value="Planifié">Planifié</option>
                                            <option value="Non Planifié">Non Planifié</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Observations</label>
                                        <textarea name="observations" class="form-control" rows="2" placeholder="Ajoutez des observations si nécessaire..."></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Fermer
                </button>
                <button type="button" class="btn btn-primary" onclick="submitAddForm()">
                    <i class="fas fa-save"></i> Enregistrer
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal pour visualiser le rapport -->
<div class="modal fade" id="rapportModal" tabindex="-1" role="dialog" aria-labelledby="rapportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title" id="rapportModalLabel">
                    <i class="fas fa-file-alt"></i> Rapport d'Audit
                </h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="rapportContent">
                    <!-- Le contenu du rapport sera chargé ici dynamiquement -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Fermer
                </button>
                <button type="button" class="btn btn-primary" onclick="imprimerRapport()">
                    <i class="fas fa-print"></i> Imprimer
                </button>
                <a id="downloadLink" href="#" class="btn btn-success" download>
                    <i class="fas fa-download"></i> Télécharger
                </a>
            </div>
        </div>
    </div>
</div>

<?php include("pied.php"); ?>

<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- Select2 -->
<script src="plugins/select2/js/select2.full.min.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$(document).ready(function() {
    // Initialiser Select2 pour les listes déroulantes classiques
    $('.select2').select2({
        width: '100%',
        placeholder: "Sélectionnez...",
        allowClear: true
    });

    // Initialiser Select2 pour la liste multiple avec cases à cocher
    $('.select2-multiple').select2({
        width: '100%',
        placeholder: "Sélectionnez les processus concernés",
        allowClear: true,
        closeOnSelect: false
    });

    // Désélectionner "Tous les processus" si un autre processus est sélectionné
    $('.select2-multiple').on('select2:select', function(e) {
        if (e.params.data.id !== "Tous les processus") {
            $(this).find('option[value="Tous les processus"]').prop('selected', false);
            $(this).trigger('change');
        } else {
            // Si "Tous les processus" est sélectionné, désélectionner les autres
            $(this).find('option:not([value="Tous les processus"])').prop('selected', false);
            $(this).trigger('change');
        }
    });

    // Initialiser l'affichage des champs rapport pour toutes les modales existantes
    <?php foreach ($programmes as $pa): ?>
        toggleRapportField(<?php echo $pa['idprogramme_audit']; ?>);
    <?php endforeach; ?>

    // Affichage des messages de succès/erreur
    <?php if (isset($_GET['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Succès',
            text: 'Programme d\'audit <?php echo $_GET['success'] == 'add' ? "ajouté" : "modifié"; ?> avec succès !',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>
});

// Fonction pour afficher/masquer le champ rapport
function toggleRapportField(id) {
    const statutSelect = document.getElementById('statutSelect' + id);
    const rapportRow = document.getElementById('rapportRow' + id);
    const fileInput = document.getElementById('fileInput' + id);
    
    if (statutSelect && rapportRow) {
        if (statutSelect.value === 'Réalisé') {
            rapportRow.style.display = 'block';
            if (fileInput) {
                fileInput.required = true;
            }
        } else {
            rapportRow.style.display = 'none';
            if (fileInput) {
                fileInput.required = false;
            }
        }
    }
}

// Fonction pour soumettre le formulaire d'ajout
function submitAddForm() {
    Swal.fire({
        title: 'Confirmer l\'ajout ?',
        text: "Voulez-vous vraiment ajouter ce programme d'audit ?",
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#03224c',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Oui, ajouter !',
        cancelButtonText: 'Annuler'
    }).then((result) => {
        if (result.isConfirmed) {
            document.getElementById('addForm').submit();
        }
    });
}

// Fonction pour imprimer le programme
function imprimerProgramme() {
    // Récupérer les valeurs des filtres
    const anneeDebut = document.querySelector('[name="filterAnneeDebut"]').value;
    const anneeFin = document.querySelector('[name="filterAnneeFin"]').value;
    const typeAudit = document.querySelector('[name="filterTypeAudit"]').value;
    const statut = document.querySelector('[name="filterStatut"]').value;

    // Construire l'URL
    let url = 'imprimer_programme_audit.php?';
    const params = [];

    if (anneeDebut) params.push(`filterAnneeDebut=${encodeURIComponent(anneeDebut)}`);
    if (anneeFin) params.push(`filterAnneeFin=${encodeURIComponent(anneeFin)}`);
    if (typeAudit) params.push(`filterTypeAudit=${encodeURIComponent(typeAudit)}`);
    if (statut) params.push(`filterStatut=${encodeURIComponent(statut)}`);

    if (params.length > 0) {
        url += params.join('&');
    }

    // Ouvrir la page d'impression
    window.open(url, '_blank');
}

// Fonction pour visualiser le rapport
function voirRapport(idProgramme, fileName) {
    const rapportUrl = 'GEDQLOG/' + fileName;
    const extension = fileName.split('.').pop().toLowerCase();
    
    // Mettre à jour le lien de téléchargement
    document.getElementById('downloadLink').href = rapportUrl;
    document.getElementById('downloadLink').download = fileName;
    
    // Afficher le nom du fichier dans le titre
    document.getElementById('rapportModalLabel').innerHTML = `<i class="fas fa-file-alt"></i> Rapport d'Audit - ${fileName}`;
    
    // Afficher le contenu selon le type de fichier
    const rapportContent = document.getElementById('rapportContent');
    
    if (extension === 'pdf') {
        rapportContent.innerHTML = `
            <embed src="${rapportUrl}" type="application/pdf" width="100%" height="600px">
            <p class="text-center mt-2">
                <a href="${rapportUrl}" target="_blank" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-external-link-alt"></i> Ouvrir dans un nouvel onglet
                </a>
            </p>
        `;
    } else if (['doc', 'docx'].includes(extension)) {
        rapportContent.innerHTML = `
            <div class="alert alert-info">
                <h5><i class="fas fa-file-word"></i> Document Word</h5>
                <p>Ce document ne peut pas être prévisualisé directement dans le navigateur.</p>
                <p>Veuillez le télécharger pour le consulter.</p>
                <p><strong>Fichier :</strong> ${fileName}</p>
            </div>
        `;
    } else if (['xls', 'xlsx'].includes(extension)) {
        rapportContent.innerHTML = `
            <div class="alert alert-info">
                <h5><i class="fas fa-file-excel"></i> Document Excel</h5>
                <p>Ce document ne peut pas être prévisualisé directement dans le navigateur.</p>
                <p>Veuillez le télécharger pour le consulter.</p>
                <p><strong>Fichier :</strong> ${fileName}</p>
            </div>
        `;
    } else if (['ppt', 'pptx'].includes(extension)) {
        rapportContent.innerHTML = `
            <div class="alert alert-info">
                <h5><i class="fas fa-file-powerpoint"></i> Document PowerPoint</h5>
                <p>Ce document ne peut pas être prévisualisé directement dans le navigateur.</p>
                <p>Veuillez le télécharger pour le consulter.</p>
                <p><strong>Fichier :</strong> ${fileName}</p>
            </div>
        `;
    } else {
        rapportContent.innerHTML = `
            <div class="alert alert-warning">
                <h5><i class="fas fa-file"></i> Document</h5>
                <p>Ce type de fichier ne peut pas être prévisualisé.</p>
                <p>Veuillez le télécharger pour le consulter.</p>
                <p><strong>Fichier :</strong> ${fileName}</p>
            </div>
        `;
    }
    
    // Afficher le modal
    $('#rapportModal').modal('show');
}

// Fonction pour imprimer le rapport
function imprimerRapport() {
    const downloadLink = document.getElementById('downloadLink').href;
    const extension = downloadLink.split('.').pop().toLowerCase();
    
    if (extension === 'pdf') {
        // Pour les PDF, ouvrir dans un nouvel onglet pour impression
        window.open(downloadLink, '_blank');
    } else {
        // Pour les autres formats, afficher un message
        Swal.fire({
            icon: 'info',
            title: 'Impression',
            text: 'Pour imprimer ce document, veuillez d\'abord le télécharger puis l\'ouvrir avec le logiciel approprié.',
            confirmButtonColor: '#03224c'
        });
    }
}

// Fonction pour supprimer un rapport
function supprimerRapport(idProgramme) {
    Swal.fire({
        title: 'Confirmer la suppression ?',
        text: "Voulez-vous vraiment supprimer ce rapport ? Cette action est irréversible.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#03224c',
        confirmButtonText: 'Oui, supprimer !',
        cancelButtonText: 'Annuler'
    }).then((result) => {
        if (result.isConfirmed) {
            // Envoyer une requête AJAX pour supprimer le rapport
            $.ajax({
                url: 'supprimer_rapport.php',
                type: 'POST',
                data: {
                    idprogramme_audit: idProgramme
                },
                success: function(response) {
                    const result = JSON.parse(response);
                    if (result.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Succès',
                            text: 'Rapport supprimé avec succès !',
                            confirmButtonColor: '#03224c'
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Erreur',
                            text: result.message,
                            confirmButtonColor: '#03224c'
                        });
                    }
                },
                error: function() {
                    Swal.fire({
                        icon: 'error',
                        title: 'Erreur',
                        text: 'Une erreur est survenue lors de la suppression.',
                        confirmButtonColor: '#03224c'
                    });
                }
            });
        }
    });
}
</script>