<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filtrage dynamique
$filterNumat = isset($_GET['filterNumat']) ? $_GET['filterNumat'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';
$filterQualification = isset($_GET['filterQualification']) ? $_GET['filterQualification'] : '';
$filterNomPrenom = isset($_GET['filterNomPrenom']) ? $_GET['filterNomPrenom'] : '';
$filterAffectation = isset($_GET['filterAffectation']) ? $_GET['filterAffectation'] : '';

// Liste des provinces du Gabon
$provincesGabon = [
    "Estuaire (Libreville)",
    "Haut-Ogooué (Franceville)",
    "Moyen-Ogooué (Lambaréné)",
    "Ngounié (Mouila)",
    "Nyanga (Tchibanga)",
    "Ogooué-Ivindo (Makokou)",
    "Ogooué-Lolo (Koulamoutou)",
    "Ogooué-Maritime (Port-Gentil)",
    "Woleu-Ntem (Oyem)"
];

// Requête SQL avec pagination et filtrage
$sql = "SELECT
        ai.idauditer, ai.numat, ai.nomauditer, ai.prenomauditer, ai.qualification,
        ai.statut, ai.champsaudit, ai.sexe, ai.date_creation, sa.libserv, sa.abrevserv,
        fa.libfct, da.libdirec, CONCAT(ai.nomauditer, ' ', ai.prenomauditer) AS nom_complet,
        ai.affectation
    FROM auditeur_interne_smq ai
    LEFT JOIN fonction_anac fa ON fa.codefct = ai.codefct
    LEFT JOIN service_anac sa ON sa.codeserv = ai.codeserv
    LEFT JOIN direction_anac da ON da.codedirec = sa.codedirec
    WHERE 1=1
";

// Application des filtres
if (!empty($filterNumat)) {
    $sql .= " AND ai.numat = :filterNumat";
}
if (!empty($filterStatut)) {
    $sql .= " AND ai.statut = :filterStatut";
}
if (!empty($filterQualification)) {
    $sql .= " AND ai.qualification = :filterQualification";
}
if (!empty($filterNomPrenom)) {
    $sql .= " AND CONCAT(ai.nomauditer, ' ', ai.prenomauditer) LIKE :filterNomPrenom";
}
if (!empty($filterAffectation)) {
    $sql .= " AND ai.affectation = :filterAffectation";
}

$sql .= " ORDER BY ai.idauditer DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

if (!empty($filterNumat)) {
    $stmt->bindValue(':filterNumat', $filterNumat, PDO::PARAM_STR);
}
if (!empty($filterStatut)) {
    $stmt->bindValue(':filterStatut', $filterStatut, PDO::PARAM_STR);
}
if (!empty($filterQualification)) {
    $stmt->bindValue(':filterQualification', $filterQualification, PDO::PARAM_STR);
}
if (!empty($filterNomPrenom)) {
    $stmt->bindValue(':filterNomPrenom', "%$filterNomPrenom%", PDO::PARAM_STR);
}
if (!empty($filterAffectation)) {
    $stmt->bindValue(':filterAffectation', $filterAffectation, PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$auditeurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "SELECT COUNT(*) FROM auditeur_interne_smq ai
    LEFT JOIN fonction_anac fa ON fa.codefct = ai.codefct
    LEFT JOIN service_anac sa ON sa.codeserv = ai.codeserv
    LEFT JOIN direction_anac da ON da.codedirec = sa.codedirec
    WHERE 1=1";

if (!empty($filterNumat)) {
    $countSql .= " AND ai.numat = :filterNumat";
}
if (!empty($filterStatut)) {
    $countSql .= " AND ai.statut = :filterStatut";
}
if (!empty($filterQualification)) {
    $countSql .= " AND ai.qualification = :filterQualification";
}
if (!empty($filterNomPrenom)) {
    $countSql .= " AND CONCAT(ai.nomauditer, ' ', ai.prenomauditer) LIKE :filterNomPrenom";
}
if (!empty($filterAffectation)) {
    $countSql .= " AND ai.affectation = :filterAffectation";
}

$countStmt = $pdo->prepare($countSql);

if (!empty($filterNumat)) {
    $countStmt->bindValue(':filterNumat', $filterNumat, PDO::PARAM_STR);
}
if (!empty($filterStatut)) {
    $countStmt->bindValue(':filterStatut', $filterStatut, PDO::PARAM_STR);
}
if (!empty($filterQualification)) {
    $countStmt->bindValue(':filterQualification', $filterQualification, PDO::PARAM_STR);
}
if (!empty($filterNomPrenom)) {
    $countStmt->bindValue(':filterNomPrenom', "%$filterNomPrenom%", PDO::PARAM_STR);
}
if (!empty($filterAffectation)) {
    $countStmt->bindValue(':filterAffectation', $filterAffectation, PDO::PARAM_STR);
}

$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Récupérer les listes pour les filtres et les formulaires
$fonctionsList = $pdo->query("SELECT codefct, libfct FROM fonction_anac WHERE codefct != 1 ORDER BY libfct ASC")->fetchAll(PDO::FETCH_ASSOC);
$servicesList = $pdo->query("SELECT sa.codeserv, sa.libserv AS entite, sa.abrevserv, da.libdirec FROM service_anac sa LEFT JOIN direction_anac da ON da.codedirec = sa.codedirec WHERE sa.codeserv != 1 ORDER BY sa.libserv ASC")->fetchAll(PDO::FETCH_ASSOC);
$processusList = $pdo->query("SELECT idprocessus, codeprocessus FROM processus_smq ORDER BY codeprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);
$nomPrenomList = $pdo->query("SELECT DISTINCT CONCAT(nomauditer, ' ', prenomauditer) AS nom_complet FROM auditeur_interne_smq ORDER BY nom_complet ASC")->fetchAll(PDO::FETCH_ASSOC);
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
                            <center><strong><b>GESTION DES AUDITEURS INTERNES</b></strong></center>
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
                            <i class="fas fa-user-plus"></i> Ajouter un auditeur
                        </button>
                    <?php endif; ?>
                    <!-- Extraction Excel -->
                    <a target="_blank"
                       title="Extraction des auditeurs internes"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire cette liste au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_auditeurs.php">
                        <img src="login-form/images/logoexcle.png" alt="Excel" style="height: 20px; width: auto; margin-right: 5px;">
                        EXTRACTION EXCEL
                    </a>
                    <!-- Bouton d'impression PDF -->
<a target="_blank"
   title="Imprimer la liste des auditeurs"
   onclick="return confirm('Êtes-vous sûr de vouloir imprimer cette liste ?');"
   class="btn btn-outline-danger extraction-btn ml-2"
   href="imprimer_liste_auditeur.php?<?php 
       echo (!empty($filterNumat) ? 'filterNumat=' . urlencode($filterNumat) . '&' : '');
       echo (!empty($filterStatut) ? 'filterStatut=' . urlencode($filterStatut) . '&' : '');
       echo (!empty($filterQualification) ? 'filterQualification=' . urlencode($filterQualification) . '&' : '');
       echo (!empty($filterNomPrenom) ? 'filterNomPrenom=' . urlencode($filterNomPrenom) . '&' : '');
       echo (!empty($filterAffectation) ? 'filterAffectation=' . urlencode($filterAffectation) : '');
   ?>">
    <i class="fas fa-file-pdf"></i> IMPRIMER PDF
</a>

<!-- Bouton auto-impression (optionnel) -->
<a target="_blank"
   title="Auto-impression de la liste"
   onclick="return confirm('Lancer l\'auto-impression de la liste ?');"
   class="btn btn-outline-warning extraction-btn ml-2"
   href="imprimer_liste_auditeur.php?<?php 
       echo (!empty($filterNumat) ? 'filterNumat=' . urlencode($filterNumat) . '&' : '');
       echo (!empty($filterStatut) ? 'filterStatut=' . urlencode($filterStatut) . '&' : '');
       echo (!empty($filterQualification) ? 'filterQualification=' . urlencode($filterQualification) . '&' : '');
       echo (!empty($filterNomPrenom) ? 'filterNomPrenom=' . urlencode($filterNomPrenom) . '&' : '');
       echo (!empty($filterAffectation) ? 'filterAffectation=' . urlencode($filterAffectation) . '&' : '');
   ?>autoprint=1">
    <i class="fas fa-print"></i> AUTO-IMPRESSION
</a>
                </div>

                

                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="auditeur.php">
                        <div class="row">
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>N° Matricule:</label>
                                    <input type="text" name="filterNumat" class="form-control" placeholder="Ex: 1234" value="<?php echo htmlspecialchars($filterNumat); ?>">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Nom + Prénom:</label>
                                    <select name="filterNomPrenom" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($nomPrenomList as $nomPrenom): ?>
                                            <option value="<?php echo htmlspecialchars($nomPrenom['nom_complet']); ?>" <?php echo ($filterNomPrenom == $nomPrenom['nom_complet']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($nomPrenom['nom_complet']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Statut:</label>
                                    <select name="filterStatut" class="form-control select2">
                                        <option value="">Tous</option>
                                        <option value="Renouvellement" <?php echo ($filterStatut == 'Renouvellement') ? 'selected' : ''; ?>>Renouvellement</option>
                                        <option value="Initial" <?php echo ($filterStatut == 'Initial') ? 'selected' : ''; ?>>Initial</option>
                                        <option value="Autres" <?php echo ($filterStatut == 'Autres') ? 'selected' : ''; ?>>Autres</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Qualification:</label>
                                    <select name="filterQualification" class="form-control select2">
                                        <option value="">Tous</option>
                                        <option value="Responsable d'Audit" <?php echo ($filterQualification == 'Responsable d\'Audit') ? 'selected' : ''; ?>>Responsable d'Audit</option>
                                        <option value="Auditeur" <?php echo ($filterQualification == 'Auditeur') ? 'selected' : ''; ?>>Auditeur</option>
                                        <option value="Observateur" <?php echo ($filterQualification == 'Observateur') ? 'selected' : ''; ?>>Observateur</option>
                                        <option value="Auditeur Coaché" <?php echo ($filterQualification == 'Auditeur Coaché') ? 'selected' : ''; ?>>Auditeur Coaché</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Affectation:</label>
                                    <select name="filterAffectation" class="form-control select2">
                                        <option value="">Toutes</option>
                                        <?php foreach ($provincesGabon as $province): ?>
                                            <option value="<?php echo htmlspecialchars($province); ?>" <?php echo ($filterAffectation == $province) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($province); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-1">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Rechercher
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <a href="auditeur.php" class="btn btn-secondary">
                                    <i class="fas fa-undo"></i> Réinitialiser
                                </a>
                            </div>
                        </div>
                    </form>

                    <!-- Nombre total d'auditeurs -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total d'auditeurs internes :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>

                    <!-- Tableau des auditeurs -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>N°#ID</th>
                                    <th>N° Matricule</th>
                                    <th>Nom & Prénom</th>
                                    <th>Fonction</th>
                                    <th>Service</th>
                                    <th>Qualification</th>
                                    <th>Statut</th>
                                    <th>Affectation</th>
                                    <th>Champ d'audit</th>
                                    <th>Sexe</th>
                                    <th>Date création</th>
                                    <?php if ($isAdmin): ?>
                                        <th>Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($auditeurs)): ?>
                                    <tr>
                                        <td colspan="12" class="text-center text-muted py-4">
                                            <i class="fas fa-user-alt-slash fa-2x mb-2"></i><br>
                                            Aucun auditeur interne trouvé.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($auditeurs as $auditeur): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($auditeur['idauditer']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['numat']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['nom_complet']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['libfct']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['libserv']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['qualification']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['statut']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['affectation']); ?></td>
                                            <td>Exceptés <?php echo htmlspecialchars($auditeur['champsaudit']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['sexe']); ?></td>
                                            <td><?php echo htmlspecialchars($auditeur['date_creation']); ?></td>
                                            <?php if ($isAdmin): ?>
                                                <td>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $auditeur['idauditer']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>

                                        <!-- Edit Modal -->
                                        <!-- Edit Modal -->
<div class="modal fade" id="editModal<?php echo $auditeur['idauditer']; ?>" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title">
                    <i class="fas fa-user-edit"></i> Modifier l'auditeur : <?php echo htmlspecialchars($auditeur['nom_complet']); ?>
                </h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;">
                    <span>&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="editForm<?php echo $auditeur['idauditer']; ?>" method="POST" action="update_auditeur.php">
                    <input type="hidden" name="idauditer" value="<?php echo $auditeur['idauditer']; ?>">
                    <!-- Section 1: Informations personnelles -->
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-user"></i> Informations personnelles</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>N° Matricule <span class="text-danger">*</span></label>
                                        <input type="text" name="numat" class="form-control" value="<?php echo htmlspecialchars($auditeur['numat']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Nom <span class="text-danger">*</span></label>
                                        <input type="text" name="nomauditer" class="form-control" value="<?php echo htmlspecialchars($auditeur['nomauditer']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-5">
                                    <div class="form-group">
                                        <label>Prénom <span class="text-danger">*</span></label>
                                        <input type="text" name="prenomauditer" class="form-control" value="<?php echo htmlspecialchars($auditeur['prenomauditer']); ?>" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Section 2: Fonction et service -->
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-briefcase"></i> Fonction et service</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Fonction <span class="text-danger">*</span></label>
                                        <select name="codefct" class="form-control select2" required>
                                            <option value="">-- Sélectionner --</option>
                                            <?php
                                            $currentCodefct = isset($auditeur['codefct']) ? $auditeur['codefct'] : '';
                                            foreach ($fonctionsList as $fonction):
                                            ?>
                                                <option value="<?php echo htmlspecialchars($fonction['codefct']); ?>" <?php echo ($currentCodefct == $fonction['codefct']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($fonction['libfct']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Service <span class="text-danger">*</span></label>
                                        <select name="codeserv" class="form-control select2" id="editCodeserv<?php echo $auditeur['idauditer']; ?>" required>
                                            <option value="">-- Sélectionner --</option>
                                            <?php
                                            $currentCodeserv = isset($auditeur['codeserv']) ? $auditeur['codeserv'] : '';
                                            foreach ($servicesList as $service):
                                            ?>
                                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>"
                                                    data-abrevserv="<?php echo htmlspecialchars($service['abrevserv']); ?>"
                                                    data-libdirec="<?php echo htmlspecialchars($service['libdirec']); ?>"
                                                    <?php echo ($currentCodeserv == $service['codeserv']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($service['entite']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Abréviation Service</label>
                                        <input type="text" class="form-control" id="editAbrevserv<?php echo $auditeur['idauditer']; ?>"
                                               value="<?php echo isset($auditeur['abrevserv']) ? htmlspecialchars($auditeur['abrevserv']) : ''; ?>" readonly>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Direction</label>
                                        <input type="text" class="form-control" id="editLibdirec<?php echo $auditeur['idauditer']; ?>"
                                               value="<?php echo isset($auditeur['libdirec']) ? htmlspecialchars($auditeur['libdirec']) : ''; ?>" readonly>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Affectation <span class="text-danger">*</span></label>
                                        <select name="affectation" class="form-control select2" required>
                                            <option value="">-- Sélectionner --</option>
                                            <?php
                                            $currentAffectation = isset($auditeur['affectation']) ? $auditeur['affectation'] : '';
                                            foreach ($provincesGabon as $province):
                                            ?>
                                                <option value="<?php echo htmlspecialchars($province); ?>" <?php echo ($currentAffectation == $province) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($province); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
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
                                        <label>Qualification <span class="text-danger">*</span></label>
                                        <select name="qualification" class="form-control select2" required>
                                            <option value="">-- Sélectionner --</option>
                                            <option value="Responsable d'Audit" <?php echo (isset($auditeur['qualification']) && $auditeur['qualification'] == 'Responsable d\'Audit') ? 'selected' : ''; ?>>Responsable d'Audit</option>
                                            <option value="Auditeur" <?php echo (isset($auditeur['qualification']) && $auditeur['qualification'] == 'Auditeur') ? 'selected' : ''; ?>>Auditeur</option>
                                            <option value="Observateur" <?php echo (isset($auditeur['qualification']) && $auditeur['qualification'] == 'Observateur') ? 'selected' : ''; ?>>Observateur</option>
                                            <option value="Auditeur Coaché" <?php echo (isset($auditeur['qualification']) && $auditeur['qualification'] == 'Auditeur Coaché') ? 'selected' : ''; ?>>Auditeur Coaché</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Statut <span class="text-danger">*</span></label>
                                        <select name="statut" class="form-control select2" required>
                                            <option value="">-- Sélectionner --</option>
                                            <option value="Renouvellement" <?php echo (isset($auditeur['statut']) && $auditeur['statut'] == 'Renouvellement') ? 'selected' : ''; ?>>Renouvellement</option>
                                            <option value="Initial" <?php echo (isset($auditeur['statut']) && $auditeur['statut'] == 'Initial') ? 'selected' : ''; ?>>Initial</option>
                                            <option value="Autres" <?php echo (isset($auditeur['statut']) && $auditeur['statut'] == 'Autres') ? 'selected' : ''; ?>>Autres</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Sexe <span class="text-danger">*</span></label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="sexe" value="M" <?php echo (isset($auditeur['sexe']) && $auditeur['sexe'] == 'M') ? 'checked' : ''; ?>>
                                            <label class="form-check-label">Masculin</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="sexe" value="F" <?php echo (isset($auditeur['sexe']) && $auditeur['sexe'] == 'F') ? 'checked' : ''; ?>>
                                            <label class="form-check-label">Féminin</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Champ d'audit (exceptés):</label>
                                        <select name="champsaudit[]" class="form-control select2-multiple" multiple="multiple">
                                            <?php
                                            $currentChampsAudit = isset($auditeur['champsaudit']) ? explode(',', $auditeur['champsaudit']) : [];
                                            foreach ($processusList as $processus):
                                            ?>
                                                <option value="<?php echo htmlspecialchars($processus['codeprocessus']); ?>" <?php echo (in_array($processus['codeprocessus'], $currentChampsAudit)) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($processus['codeprocessus']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text text-muted">
                                            Sélectionnez les champs d'audit exceptés pour cet auditeur.
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">
                            <i class="fas fa-times"></i> Fermer
                        </button>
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterNumat=<?php echo urlencode($filterNumat); ?>&filterNomPrenom=<?php echo urlencode($filterNomPrenom); ?>&filterStatut=<?php echo urlencode($filterStatut); ?>&filterQualification=<?php echo urlencode($filterQualification); ?>&filterAffectation=<?php echo urlencode($filterAffectation); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterNumat=<?php echo urlencode($filterNumat); ?>&filterNomPrenom=<?php echo urlencode($filterNomPrenom); ?>&filterStatut=<?php echo urlencode($filterStatut); ?>&filterQualification=<?php echo urlencode($filterQualification); ?>&filterAffectation=<?php echo urlencode($filterAffectation); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterNumat=<?php echo urlencode($filterNumat); ?>&filterNomPrenom=<?php echo urlencode($filterNomPrenom); ?>&filterStatut=<?php echo urlencode($filterStatut); ?>&filterQualification=<?php echo urlencode($filterQualification); ?>&filterAffectation=<?php echo urlencode($filterAffectation); ?>">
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
                    <i class="fas fa-user-plus"></i> Ajouter un nouvel auditeur interne
                </h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="addForm" method="POST" action="create_auditeur.php">
                    <input type="hidden" name="date_creation" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    <!-- Section 1: Informations personnelles -->
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-user"></i> Informations personnelles</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>N° Matricule <span class="text-danger">*</span></label>
                                        <input type="text" name="numat" class="form-control" placeholder="Ex: 1234" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Nom <span class="text-danger">*</span></label>
                                        <input type="text" name="nomauditer" class="form-control" placeholder="Ex: MBADINGA" required>
                                    </div>
                                </div>
                                <div class="col-md-5">
                                    <div class="form-group">
                                        <label>Prénom <span class="text-danger">*</span></label>
                                        <input type="text" name="prenomauditer" class="form-control" placeholder="Ex: Rufin" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Section 2: Fonction et service -->
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-briefcase"></i> Fonction et service</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Fonction <span class="text-danger">*</span></label>
                                        <select name="codefct" class="form-control select2" required>
                                            <option value="">Sélectionnez...</option>
                                            <?php foreach ($fonctionsList as $fonction): ?>
                                                <option value="<?php echo htmlspecialchars($fonction['codefct']); ?>">
                                                    <?php echo htmlspecialchars($fonction['libfct']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Service <span class="text-danger">*</span></label>
                                        <select name="codeserv" class="form-control select2" id="addCodeserv" required>
                                            <option value="">Sélectionnez...</option>
                                            <?php foreach ($servicesList as $service): ?>
                                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>"
                                                    data-abrevserv="<?php echo htmlspecialchars($service['abrevserv']); ?>"
                                                    data-libdirec="<?php echo htmlspecialchars($service['libdirec']); ?>">
                                                    <?php echo htmlspecialchars($service['entite']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Abréviation Service</label>
                                        <input type="text" class="form-control" id="addAbrevserv" readonly>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Direction</label>
                                        <input type="text" class="form-control" id="addLibdirec" readonly>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Affectation <span class="text-danger">*</span></label>
                                        <select name="affectation" class="form-control select2" required>
                                            <option value="">Sélectionnez...</option>
                                            <?php foreach ($provincesGabon as $province): ?>
                                                <option value="<?php echo htmlspecialchars($province); ?>">
                                                    <?php echo htmlspecialchars($province); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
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
                                        <label>Qualification <span class="text-danger">*</span></label>
                                        <select name="qualification" class="form-control select2" required>
                                            <option value="">Sélectionnez...</option>
                                            <option value="Responsable d'Audit">Responsable d'Audit</option>
                                            <option value="Auditeur">Auditeur</option>
                                            <option value="Observateur">Observateur</option>
                                            <option value="Auditeur Coaché">Auditeur Coaché</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Statut <span class="text-danger">*</span></label>
                                        <select name="statut" class="form-control select2" required>
                                            <option value="">Sélectionnez...</option>
                                            <option value="Renouvellement">Renouvellement</option>
                                            <option value="Initial">Initial</option>
                                            <option value="Autres">Autres</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Sexe <span class="text-danger">*</span></label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="sexe" value="M" checked>
                                            <label class="form-check-label">Masculin</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="sexe" value="F">
                                            <label class="form-check-label">Féminin</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Champ d'audit (exceptés):</label>
                                        <select name="champsaudit[]" class="form-control select2-multiple" multiple="multiple">
                                            <?php foreach ($processusList as $processus): ?>
                                                <option value="<?php echo htmlspecialchars($processus['codeprocessus']); ?>">
                                                    <?php echo htmlspecialchars($processus['codeprocessus']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text text-muted">
                                            Sélectionnez les champs d'audit exceptés pour cet auditeur.
                                        </small>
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
        placeholder: "Sélectionnez les champs d'audit exceptés",
        allowClear: true,
        closeOnSelect: false
    });

    // Gestion dynamique de l'affichage de l'abréviation et de la direction pour le modal d'ajout
    $('#addCodeserv').change(function() {
        var selectedOption = $(this).find('option:selected');
        $('#addAbrevserv').val(selectedOption.data('abrevserv'));
        $('#addLibdirec').val(selectedOption.data('libdirec'));
    });

    // Gestion dynamique pour les modals de modification
    $('[id^="editCodeserv"]').each(function() {
        var id = $(this).attr('id').replace('editCodeserv', '');
        $(this).change(function() {
            var selectedOption = $(this).find('option:selected');
            $('#editAbrevserv' + id).val(selectedOption.data('abrevserv'));
            $('#editLibdirec' + id).val(selectedOption.data('libdirec'));
        });
    });

    // Affichage des messages de succès/erreur
    <?php if (isset($_GET['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Succès',
            text: 'Auditeur interne <?php echo $_GET['success'] == 'add' ? "ajouté" : "modifié"; ?> avec succès !',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    <?php if (isset($_GET['error']) && $_GET['error'] == 'numat_exists'): ?>
        Swal.fire({
            icon: 'error',
            title: 'Erreur',
            text: 'Ce numéro de matricule existe déjà !',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>
});

// Fonction pour soumettre le formulaire d'ajout
function submitAddForm() {
    Swal.fire({
        title: 'Confirmer l\'ajout ?',
        text: "Voulez-vous vraiment ajouter cet auditeur interne ?",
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
</script>
