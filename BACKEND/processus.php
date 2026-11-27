<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat       = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$codedirec   = isset($_SESSION['codedirec']) ? $_SESSION['codedirec'] : '';

// Niveaux d'accès :
//  - Administrateur (profil=Administrateur OU codeserv=8) : tout voit, peut modifier
//  - Consultant (profil=Consultant) : voit tous les processus de SA DIRECTION (via codedirec)
//  - Utilisateur standard : voit uniquement les processus de SON SERVICE (via codeserv)
$isAdmin      = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filtrage dynamique (listes déroulantes)
$filterNomProcessus      = isset($_GET['filterNomProcessus'])      ? $_GET['filterNomProcessus']      : '';
$filterPiloteProcessus   = isset($_GET['filterPiloteProcessus'])   ? $_GET['filterPiloteProcessus']   : '';
$filterSponsorProcessus  = isset($_GET['filterSponsorProcessus'])  ? $_GET['filterSponsorProcessus']  : '';
$filterCopiloteProcessus = isset($_GET['filterCopiloteProcessus']) ? $_GET['filterCopiloteProcessus'] : '';

// Requête SQL avec pagination et filtrage
$sql = "SELECT
        p.idprocessus, p.numat, p.datesaizi, p.nomprocessus, p.codeprocessus,
        p.sponsorprocessus, p.piloteprocessus, p.copiloteprocessus,
        p.email_sponsor, p.email_pilote, p.email_copilote,
        d.libdirec, d.codedirec,
        pers.prenag, pers.nomag,
        s.codeserv, s.libserv AS entite, s.abrevserv
    FROM processus_smq p
    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
    LEFT JOIN personnel_anac pers ON pers.numat = p.numat
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
    WHERE 1=1
";

// ---- Restriction selon le profil ----
if ($isAdmin) {
    // pas de restriction
} elseif ($isConsultant) {
    $sql .= " AND d.codedirec = :codedirec";
} else {
    $sql .= " AND p.codeserv = :codeserv";
}

// ---- Filtres de recherche ----
if (!empty($filterNomProcessus)) {
    $sql .= " AND p.nomprocessus LIKE :filterNomProcessus";
}
if (!empty($filterSponsorProcessus)) {
    $sql .= " AND p.sponsorprocessus LIKE :filterSponsorProcessus";
}
if (!empty($filterPiloteProcessus)) {
    $sql .= " AND p.piloteprocessus LIKE :filterPiloteProcessus";
}
if (!empty($filterCopiloteProcessus)) {
    $sql .= " AND p.copiloteprocessus LIKE :filterCopiloteProcessus";
}

$sql .= " ORDER BY p.idprocessus DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

// Bind restriction profil
if (!$isAdmin) {
    if ($isConsultant) {
        $stmt->bindValue(':codedirec', $codedirec, PDO::PARAM_STR);
    } else {
        $stmt->bindValue(':codeserv', $codeserv, PDO::PARAM_INT);
    }
}
if (!empty($filterNomProcessus)) {
    $stmt->bindValue(':filterNomProcessus', '%' . $filterNomProcessus . '%', PDO::PARAM_STR);
}
if (!empty($filterSponsorProcessus)) {
    $stmt->bindValue(':filterSponsorProcessus', '%' . $filterSponsorProcessus . '%', PDO::PARAM_STR);
}
if (!empty($filterPiloteProcessus)) {
    $stmt->bindValue(':filterPiloteProcessus', '%' . $filterPiloteProcessus . '%', PDO::PARAM_STR);
}
if (!empty($filterCopiloteProcessus)) {
    $stmt->bindValue(':filterCopiloteProcessus', '%' . $filterCopiloteProcessus . '%', PDO::PARAM_STR);
}
$stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$processus = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "SELECT COUNT(*)
    FROM processus_smq p
    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
    LEFT JOIN personnel_anac pers ON pers.numat = p.numat
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
    WHERE 1=1
";
if (!$isAdmin) {
    if ($isConsultant) {
        $countSql .= " AND d.codedirec = :codedirec";
    } else {
        $countSql .= " AND p.codeserv = :codeserv";
    }
}
if (!empty($filterNomProcessus)) {
    $countSql .= " AND p.nomprocessus LIKE :filterNomProcessus";
}
if (!empty($filterSponsorProcessus)) {
    $countSql .= " AND p.sponsorprocessus LIKE :filterSponsorProcessus";
}
if (!empty($filterPiloteProcessus)) {
    $countSql .= " AND p.piloteprocessus LIKE :filterPiloteProcessus";
}
if (!empty($filterCopiloteProcessus)) {
    $countSql .= " AND p.copiloteprocessus LIKE :filterCopiloteProcessus";
}

$countStmt = $pdo->prepare($countSql);
if (!$isAdmin) {
    if ($isConsultant) {
        $countStmt->bindValue(':codedirec', $codedirec, PDO::PARAM_STR);
    } else {
        $countStmt->bindValue(':codeserv', $codeserv, PDO::PARAM_INT);
    }
}
if (!empty($filterNomProcessus)) {
    $countStmt->bindValue(':filterNomProcessus', '%' . $filterNomProcessus . '%', PDO::PARAM_STR);
}
if (!empty($filterSponsorProcessus)) {
    $countStmt->bindValue(':filterSponsorProcessus', '%' . $filterSponsorProcessus . '%', PDO::PARAM_STR);
}
if (!empty($filterPiloteProcessus)) {
    $countStmt->bindValue(':filterPiloteProcessus', '%' . $filterPiloteProcessus . '%', PDO::PARAM_STR);
}
if (!empty($filterCopiloteProcessus)) {
    $countStmt->bindValue(':filterCopiloteProcessus', '%' . $filterCopiloteProcessus . '%', PDO::PARAM_STR);
}
$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Statistiques additionnelles
$statsSql = "SELECT
    COUNT(*) as total,
    COUNT(DISTINCT p.codeserv) as services_count,
    COUNT(DISTINCT d.codedirec) as directions_count,
    COUNT(DISTINCT p.piloteprocessus) as pilotes_count
    FROM processus_smq p
    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
";
$stats = $pdo->query($statsSql)->fetch(PDO::FETCH_ASSOC);

// Liste pour le filtre « Nom du processus » : code + nom
$nomProcessusFilterList = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus
    FROM processus_smq ORDER BY codeprocessus ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Source complète : personnel_anac (tous les agents ANAC)
$personnelList = $pdo->query("
    SELECT CONCAT(nomag, ' ', prenag) AS nom_complet
    FROM personnel_anac
    WHERE numat != '0000' AND nomag IS NOT NULL AND nomag != ''
    ORDER BY nomag ASC, prenag ASC
")->fetchAll(PDO::FETCH_ASSOC);
$personnelNoms = array_column($personnelList, 'nom_complet');

// Valeurs existantes dans processus_smq (pour ne rien perdre)
$existingSponsor  = $pdo->query("SELECT DISTINCT sponsorprocessus  FROM processus_smq WHERE sponsorprocessus  IS NOT NULL AND sponsorprocessus  != ''")->fetchAll(PDO::FETCH_COLUMN);
$existingPilote   = $pdo->query("SELECT DISTINCT piloteprocessus   FROM processus_smq WHERE piloteprocessus   IS NOT NULL AND piloteprocessus   != ''")->fetchAll(PDO::FETCH_COLUMN);
$existingCopilote = $pdo->query("SELECT DISTINCT copiloteprocessus FROM processus_smq WHERE copiloteprocessus IS NOT NULL AND copiloteprocessus != ''")->fetchAll(PDO::FETCH_COLUMN);

// Fusionner personnel_anac + valeurs existantes (sans doublons)
function buildPersonnelList($personnelNoms, $existingValues) {
    $extras = array_filter($existingValues, function($v) use ($personnelNoms) {
        return !in_array(trim($v), array_map('trim', $personnelNoms));
    });
    $merged = array_unique(array_merge($personnelNoms, array_values($extras)));
    sort($merged);
    return array_map(function($n) { return ['nom' => $n]; }, $merged);
}

$sponsorProcessusList   = buildPersonnelList($personnelNoms, $existingSponsor);
$piloteProcessusList    = buildPersonnelList($personnelNoms, $existingPilote);
$copiloteProcessusList  = buildPersonnelList($personnelNoms, $existingCopilote);

$servicesList = $pdo->query("SELECT codeserv, libserv, abrevserv, codedirec
    FROM service_anac ORDER BY libserv ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Chaîne de pagination conservant les filtres actifs
$pagerQS = '&filterNomProcessus=' . urlencode($filterNomProcessus)
         . '&filterSponsorProcessus=' . urlencode($filterSponsorProcessus)
         . '&filterPiloteProcessus=' . urlencode($filterPiloteProcessus)
         . '&filterCopiloteProcessus=' . urlencode($filterCopiloteProcessus);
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
                            <center><strong><b>GESTION DES PROCESSUS</b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>
    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <!-- Cartes de statistiques -->
            <div class="row mb-3">
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-info">
                        <div class="inner"><h3><?php echo $stats['total']; ?></h3><p>Total des processus</p></div>
                        <div class="icon"><i class="fas fa-cogs"></i></div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-success">
                        <div class="inner"><h3><?php echo $stats['services_count']; ?></h3><p>Services concernés</p></div>
                        <div class="icon"><i class="fas fa-building"></i></div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner"><h3><?php echo $stats['directions_count']; ?></h3><p>Directions</p></div>
                        <div class="icon"><i class="fas fa-sitemap"></i></div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-danger">
                        <div class="inner"><h3><?php echo $stats['pilotes_count']; ?></h3><p>Pilotes différents</p></div>
                        <div class="icon"><i class="fas fa-users"></i></div>
                    </div>
                </div>
            </div>

            <div class="card card-default">
                <div class="card-header d-flex justify-content-between align-items-center" style="background-color:#03224c;color:white">
                    <div>
                        <?php if ($isAdmin): ?>
                            <button type="button" class="btn btn-success mr-2" data-toggle="modal" data-target="#addModal">
                                <i class="fas fa-plus"></i> Ajouter un processus
                            </button>
                        <?php endif; ?>
                    </div>
                    <div>
                        <a href="imprimer_liste_processus.php" target="_blank" class="btn btn-warning">
                            <i class="fas fa-print"></i> Imprimer la liste
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <?php if ($isConsultant): ?>
                    <div class="alert alert-info mb-3 py-2" style="border-left:4px solid #17a2b8;">
                        <i class="fas fa-building mr-2"></i>
                        <strong>Vue consultant :</strong> vous voyez tous les processus de votre direction
                        <strong><?php echo htmlspecialchars($_SESSION['libdirec'] ?? ''); ?></strong>.
                    </div>
                    <?php endif; ?>

                    <!-- Filtres en listes déroulantes (select2), appliqués automatiquement -->
                    <form id="filterForm" method="GET" action="processus.php">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Nom du processus :</label>
                                    <select name="filterNomProcessus" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($nomProcessusFilterList as $nom): ?>
                                            <option value="<?php echo htmlspecialchars($nom['nomprocessus']); ?>" <?php echo ($filterNomProcessus == $nom['nomprocessus']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($nom['codeprocessus'] . ' - ' . $nom['nomprocessus']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Sponsor :</label>
                                    <select name="filterSponsorProcessus" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($sponsorProcessusList as $sp): ?>
                                            <option value="<?php echo htmlspecialchars($sp['nom']); ?>" <?php echo ($filterSponsorProcessus == $sp['nom']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($sp['nom']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Pilote :</label>
                                    <select name="filterPiloteProcessus" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($piloteProcessusList as $pilote): ?>
                                            <option value="<?php echo htmlspecialchars($pilote['nom']); ?>" <?php echo ($filterPiloteProcessus == $pilote['nom']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($pilote['nom']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Co-pilote :</label>
                                    <select name="filterCopiloteProcessus" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($copiloteProcessusList as $cop): ?>
                                            <option value="<?php echo htmlspecialchars($cop['nom']); ?>" <?php echo ($filterCopiloteProcessus == $cop['nom']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($cop['nom']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <a href="processus.php" class="btn btn-secondary btn-sm"><i class="fas fa-undo"></i> Réinitialiser</a>
                            </div>
                        </div>
                    </form>

                    <div class="mt-3 mb-3">
                        <strong>Nombre total de processus :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID</th>
                                    <th>Nom du processus</th>
                                    <th>Code</th>
                                    <th>Sponsor</th>
                                    <th>Pilote</th>
                                    <th>Co-pilote</th>
                                    <th>Entité</th>
                                    <th>Abréviation</th>
                                    <th>Direction</th>
                                    <th>Date de saisie</th>
                                    <?php if ($isAdmin): ?>
                                        <th>Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($processus)): ?>
                                    <tr>
                                        <td colspan="15" class="text-center text-muted py-4">
                                            <i class="fas fa-cogs fa-2x mb-2"></i><br>
                                            Aucun processus trouvé.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($processus as $p): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($p['idprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($p['nomprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($p['codeprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($p['sponsorprocessus']); ?>
                                                <?php if (!empty($p['email_sponsor'])): ?>
                                                    <a href="mailto:<?php echo htmlspecialchars($p['email_sponsor']); ?>" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($p['email_sponsor']); ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">Non renseigné</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($p['piloteprocessus']); ?>
                                                <?php if (!empty($p['email_pilote'])): ?>
                                                    <a href="mailto:<?php echo htmlspecialchars($p['email_pilote']); ?>" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($p['email_pilote']); ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">Non renseigné</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($p['copiloteprocessus']); ?>
                                                <?php if (!empty($p['email_copilote'])): ?>
                                                    <a href="mailto:<?php echo htmlspecialchars($p['email_copilote']); ?>" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($p['email_copilote']); ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">Non renseigné</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($p['entite']); ?></td>
                                            <td><?php echo htmlspecialchars($p['abrevserv']); ?></td>
                                            <td><?php echo htmlspecialchars($p['libdirec']); ?></td>
                                            <td><?php echo htmlspecialchars($p['datesaizi']); ?></td>
                                            <?php if ($isAdmin): ?>
                                                <td>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $p['idprocessus']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $p['idprocessus']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">Modifier le processus</h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;"><span>&times;</span></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <form id="editForm<?php echo $p['idprocessus']; ?>" method="POST" action="update_processus.php">
                                                            <input type="hidden" name="idprocessus" value="<?php echo $p['idprocessus']; ?>">
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Nom du processus:</label>
                                                                        <input type="text" name="nomprocessus" class="form-control" value="<?php echo htmlspecialchars($p['nomprocessus']); ?>" required>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Code processus:</label>
                                                                        <input type="text" name="codeprocessus" class="form-control" value="<?php echo htmlspecialchars($p['codeprocessus']); ?>" required>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Sponsor:</label>
                                                                        <select name="sponsorprocessus" class="form-control select2">
                                                                            <option value="">Sélectionner un sponsor</option>
                                                                            <?php foreach ($sponsorProcessusList as $sponsor): ?>
                                                                                <option value="<?php echo htmlspecialchars($sponsor['nom']); ?>" <?php echo (trim($p['sponsorprocessus']) == trim($sponsor['nom'])) ? 'selected' : ''; ?>>
                                                                                    <?php echo htmlspecialchars($sponsor['nom']); ?>
                                                                                </option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Email Sponsor:</label>
                                                                        <input type="email" name="email_sponsor" class="form-control" value="<?php echo htmlspecialchars($p['email_sponsor']); ?>" placeholder="prenom.nom@anac-gabon.com">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Pilote:</label>
                                                                        <select name="piloteprocessus" class="form-control select2">
                                                                            <option value="">Sélectionner un pilote</option>
                                                                            <?php foreach ($piloteProcessusList as $pilote): ?>
                                                                                <option value="<?php echo htmlspecialchars($pilote['nom']); ?>" <?php echo (trim($p['piloteprocessus']) == trim($pilote['nom'])) ? 'selected' : ''; ?>>
                                                                                    <?php echo htmlspecialchars($pilote['nom']); ?>
                                                                                </option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Email Pilote:</label>
                                                                        <input type="email" name="email_pilote" class="form-control" value="<?php echo htmlspecialchars($p['email_pilote']); ?>" placeholder="prenom.nom@anac-gabon.com">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Co-pilote:</label>
                                                                        <select name="copiloteprocessus" class="form-control select2">
                                                                            <option value="">Sélectionner un co-pilote</option>
                                                                            <?php foreach ($copiloteProcessusList as $copilote): ?>
                                                                                <option value="<?php echo htmlspecialchars($copilote['nom']); ?>" <?php echo (trim($p['copiloteprocessus']) == trim($copilote['nom'])) ? 'selected' : ''; ?>>
                                                                                    <?php echo htmlspecialchars($copilote['nom']); ?>
                                                                                </option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Email Co-pilote:</label>
                                                                        <input type="email" name="email_copilote" class="form-control" value="<?php echo htmlspecialchars($p['email_copilote']); ?>" placeholder="prenom.nom@anac-gabon.com">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Entité:</label>
                                                                        <select name="codeserv" class="form-control select2" id="codeservEdit<?php echo $p['idprocessus']; ?>">
                                                                            <option value="">Choisir une entité</option>
                                                                            <?php foreach ($servicesList as $service): ?>
                                                                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>" <?php echo ($p['codeserv'] == $service['codeserv']) ? 'selected' : ''; ?>>
                                                                                    <?php echo htmlspecialchars($service['libserv']); ?>
                                                                                </option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Abréviation:</label>
                                                                        <input type="text" class="form-control" id="abrevservEdit<?php echo $p['idprocessus']; ?>" value="<?php echo htmlspecialchars($p['abrevserv']); ?>" readonly>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Direction:</label>
                                                                        <input type="text" class="form-control" id="libdirecEdit<?php echo $p['idprocessus']; ?>" value="<?php echo htmlspecialchars($p['libdirec']); ?>" readonly>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                                                                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Enregistrer</button>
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $pagerQS; ?>"><span>&laquo; Précédent</span></a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?><?php echo $pagerQS; ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $pagerQS; ?>"><span>Suivant &raquo;</span></a>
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
<div class="modal fade" id="addModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title">Ajouter un nouveau processus</h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <form id="addForm" method="POST" action="create_processus.php">
                    <input type="hidden" name="numat" value="<?php echo htmlspecialchars($numat); ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Nom du processus:</label>
                                <input type="text" name="nomprocessus" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Code processus:</label>
                                <input type="text" name="codeprocessus" class="form-control" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Sponsor:</label>
                                <select name="sponsorprocessus" class="form-control select2">
                                    <option value="">Sélectionner un sponsor</option>
                                    <?php foreach ($sponsorProcessusList as $sponsor): ?>
                                        <option value="<?php echo htmlspecialchars($sponsor['nom']); ?>"><?php echo htmlspecialchars($sponsor['nom']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Email Sponsor:</label>
                                <input type="email" name="email_sponsor" class="form-control" placeholder="prenom.nom@anac-gabon.com">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Pilote:</label>
                                <select name="piloteprocessus" class="form-control select2">
                                    <option value="">Sélectionner un pilote</option>
                                    <?php foreach ($piloteProcessusList as $pilote): ?>
                                        <option value="<?php echo htmlspecialchars($pilote['nom']); ?>"><?php echo htmlspecialchars($pilote['nom']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Email Pilote:</label>
                                <input type="email" name="email_pilote" class="form-control" placeholder="prenom.nom@anac-gabon.com">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Co-pilote:</label>
                                <select name="copiloteprocessus" class="form-control select2">
                                    <option value="">Sélectionner un co-pilote</option>
                                    <?php foreach ($copiloteProcessusList as $copilote): ?>
                                        <option value="<?php echo htmlspecialchars($copilote['nom']); ?>"><?php echo htmlspecialchars($copilote['nom']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Email Co-pilote:</label>
                                <input type="email" name="email_copilote" class="form-control" placeholder="prenom.nom@anac-gabon.com">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Entité:</label>
                                <select name="codeserv" class="form-control select2" id="codeservAdd">
                                    <option value="">Choisir une entité</option>
                                    <?php foreach ($servicesList as $service): ?>
                                        <option value="<?php echo htmlspecialchars($service['codeserv']); ?>"><?php echo htmlspecialchars($service['libserv']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Abréviation:</label>
                                <input type="text" class="form-control" id="abrevservAdd" readonly>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Direction:</label>
                                <input type="text" class="form-control" id="libdirecAdd" readonly>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times"></i> Fermer</button>
                        <button type="button" class="btn btn-primary" onclick="submitAddForm()"><i class="fas fa-save"></i> Enregistrer</button>
                    </div>
                </form>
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
        var servicesList = <?php echo json_encode($servicesList); ?>;

        // Select2 global (filtres et éléments hors modals)
        $('.select2').select2({ width: '100%', dropdownParent: $('body') });

        // Appliquer les filtres automatiquement au changement (sans bouton Rechercher)
        $('#filterForm').on('change', 'select[name="filterNomProcessus"], select[name="filterSponsorProcessus"], select[name="filterPiloteProcessus"], select[name="filterCopiloteProcessus"]', function() {
            $('#filterForm').submit();
        });

        // ---- Modal AJOUTER ----
        $('#addModal').on('shown.bs.modal', function() {
            $('#addModal .select2').each(function() {
                if ($(this).data('select2')) $(this).select2('destroy');
                $(this).select2({ width: '100%', dropdownParent: $('#addModal') });
            });
        });

        $('#codeservAdd').on('change', function() {
            var codeserv = $(this).val();
            var svc = servicesList.find(function(s){ return s.codeserv == codeserv; });
            if (svc) {
                $('#abrevservAdd').val(svc.abrevserv);
                $.get('get_direction.php', { codedirec: svc.codedirec }, function(r){ $('#libdirecAdd').val(r); });
            }
        });

        // ---- Modals MODIFIER : réinit Select2 + forcer les valeurs ----
        <?php foreach ($processus as $p): ?>
        $('#editModal<?php echo $p['idprocessus']; ?>').on('shown.bs.modal', function() {
            var $modal   = $(this);
            var pid      = '<?php echo $p['idprocessus']; ?>';
            var valSponsor  = '<?php echo addslashes(trim($p['sponsorprocessus'])); ?>';
            var valPilote   = '<?php echo addslashes(trim($p['piloteprocessus'])); ?>';
            var valCopilote = '<?php echo addslashes(trim($p['copiloteprocessus'])); ?>';
            var valCodeserv = '<?php echo $p['codeserv']; ?>';
            var valEmailSp  = '<?php echo addslashes($p['email_sponsor']); ?>';
            var valEmailPi  = '<?php echo addslashes($p['email_pilote']); ?>';
            var valEmailCo  = '<?php echo addslashes($p['email_copilote']); ?>';

            $('#codeservEdit' + pid).off('change');

            $modal.find('.select2').each(function() {
                if ($(this).data('select2')) $(this).select2('destroy');
                $(this).select2({ width: '100%', dropdownParent: $modal });
            });

            $modal.find('select[name="sponsorprocessus"]').val(valSponsor).trigger('change.select2');
            $modal.find('select[name="piloteprocessus"]').val(valPilote).trigger('change.select2');
            $modal.find('select[name="copiloteprocessus"]').val(valCopilote).trigger('change.select2');
            $modal.find('select[name="codeserv"]').val(valCodeserv).trigger('change.select2');
            $modal.find('input[name="email_sponsor"]').val(valEmailSp);
            $modal.find('input[name="email_pilote"]').val(valEmailPi);
            $modal.find('input[name="email_copilote"]').val(valEmailCo);

            setTimeout(function() {
                $('#codeservEdit' + pid).on('change', function() {
                    var cs = $(this).val();
                    var svc = servicesList.find(function(s){ return s.codeserv == cs; });
                    if (svc) {
                        $('#abrevservEdit' + pid).val(svc.abrevserv);
                        $.get('get_direction.php', {codedirec: svc.codedirec}, function(r){
                            $('#libdirecEdit' + pid).val(r);
                        });
                    }
                });
            }, 400);
        });
        <?php endforeach; ?>
    });

    <?php if (isset($_GET['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Succès',
            text: 'Processus <?php echo $_GET['success'] == 'add' ? "ajouté" : "modifié"; ?> avec succès.',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    function submitAddForm() {
        Swal.fire({
            title: "Confirmer l'ajout ?",
            text: "Voulez-vous vraiment ajouter ce processus ?",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#03224c',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Oui, ajouter',
            cancelButtonText: 'Annuler'
        }).then((result) => {
            if (result.isConfirmed) { document.getElementById('addForm').submit(); }
        });
    }
</script>