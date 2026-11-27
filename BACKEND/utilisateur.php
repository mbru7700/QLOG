<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');

// Jeton CSRF pour les formulaires d'ajout et de modification
$csrf = acc_csrf_token();

// Récupérer le profil et le codeserv de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

// Pagination
$page   = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit  = 20;
$offset = ($page - 1) * $limit;

// Filtrage dynamique
$filterNomPrenom = isset($_GET['filterNomPrenom']) ? $_GET['filterNomPrenom'] : '';
$filterStatut    = isset($_GET['filterStatut'])    ? $_GET['filterStatut']    : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';
$filterService   = isset($_GET['filterService'])   ? $_GET['filterService']   : '';

// Requête SQL avec pagination et filtrage
$sql = "SELECT
        p.idpersonnel, p.numat, p.codeserv, p.pwd, p.profil, p.pconnexion,
        p.nomag, p.prenag, p.sexe, p.matricule,
        s.libserv, d.libdirec, pr.nomprocessus
    FROM user_smq p
    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
    LEFT JOIN processus_smq pr ON pr.codeserv = s.codeserv
    WHERE p.numat!='000' ";

if (!$isAdmin) {
    $sql .= " AND p.codeserv = :codeserv";
}
if (!empty($filterNomPrenom)) {
    $sql .= " AND CONCAT(p.nomag, ' ', p.prenag) LIKE :filterNomPrenom";
}
if (!empty($filterStatut)) {
    $sql .= " AND p.pconnexion = :filterStatut";
}
if (!empty($filterProcessus)) {
    $sql .= " AND pr.idprocessus = :filterProcessus";
}
if (!empty($filterService)) {
    $sql .= " AND p.codeserv = :filterService";
}
$sql .= " GROUP BY p.idpersonnel ORDER BY p.idpersonnel DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
if (!$isAdmin) { $stmt->bindValue(':codeserv', $codeserv, PDO::PARAM_INT); }
if (!empty($filterNomPrenom)) { $stmt->bindValue(':filterNomPrenom', '%' . $filterNomPrenom . '%', PDO::PARAM_STR); }
if (!empty($filterStatut))    { $stmt->bindValue(':filterStatut', $filterStatut, PDO::PARAM_INT); }
if (!empty($filterProcessus)) { $stmt->bindValue(':filterProcessus', $filterProcessus, PDO::PARAM_INT); }
if (!empty($filterService))   { $stmt->bindValue(':filterService', $filterService, PDO::PARAM_INT); }
$stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$utilisateurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "SELECT COUNT(DISTINCT p.idpersonnel) FROM user_smq p
             LEFT JOIN service_anac s ON s.codeserv = p.codeserv
             LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
             LEFT JOIN processus_smq pr ON pr.codeserv = s.codeserv
             WHERE p.numat!='000'";
if (!$isAdmin)          { $countSql .= " AND p.codeserv = :codeserv"; }
if (!empty($filterNomPrenom)) { $countSql .= " AND CONCAT(p.nomag, ' ', p.prenag) LIKE :filterNomPrenom"; }
if (!empty($filterStatut))    { $countSql .= " AND p.pconnexion = :filterStatut"; }
if (!empty($filterProcessus)) { $countSql .= " AND pr.idprocessus = :filterProcessus"; }
if (!empty($filterService))   { $countSql .= " AND p.codeserv = :filterService"; }

$countStmt = $pdo->prepare($countSql);
if (!$isAdmin)          { $countStmt->bindValue(':codeserv', $codeserv, PDO::PARAM_INT); }
if (!empty($filterNomPrenom)) { $countStmt->bindValue(':filterNomPrenom', '%' . $filterNomPrenom . '%', PDO::PARAM_STR); }
if (!empty($filterStatut))    { $countStmt->bindValue(':filterStatut', $filterStatut, PDO::PARAM_INT); }
if (!empty($filterProcessus)) { $countStmt->bindValue(':filterProcessus', $filterProcessus, PDO::PARAM_INT); }
if (!empty($filterService))   { $countStmt->bindValue(':filterService', $filterService, PDO::PARAM_INT); }
$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages   = ceil($totalRecords / $limit);

// Listes pour les filtres et l'affectation
$servicesList  = $pdo->query("SELECT codeserv, libserv FROM service_anac ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);
$processusList = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq ORDER BY codeprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);

// Libellé lisible par identifiant de processus
$procLabel = [];
foreach ($processusList as $pr) {
    $procLabel[(string)$pr['idprocessus']] = $pr['codeprocessus'] . ' - ' . $pr['nomprocessus'];
}

// Liste des noms pour le filtre déroulant (respecte le périmètre de l'admin)
$nomsSql = "SELECT DISTINCT CONCAT(nomag, ' ', prenag) AS nomcomplet FROM user_smq WHERE numat!='000'";
if (!$isAdmin) { $nomsSql .= " AND codeserv = :cs"; }
$nomsSql .= " ORDER BY nomcomplet ASC";
$nomsStmt = $pdo->prepare($nomsSql);
if (!$isAdmin) { $nomsStmt->bindValue(':cs', $codeserv, PDO::PARAM_INT); }
$nomsStmt->execute();
$nomsList = $nomsStmt->fetchAll(PDO::FETCH_COLUMN);

// Processus déjà affectés aux utilisateurs affichés (pré-cochage en modification)
$assignedMap = [];
if (!empty($utilisateurs)) {
    $numats = array_values(array_unique(array_map(static fn($u) => $u['numat'], $utilisateurs)));
    $ph = implode(',', array_fill(0, count($numats), '?'));
    $stmtA = $pdo->prepare("SELECT numat, idprocessus FROM user_processus_smq WHERE numat IN ($ph)");
    $stmtA->execute($numats);
    foreach ($stmtA->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $assignedMap[(string)$row['numat']][] = (string)$row['idprocessus'];
    }
}

// Libellés des processus affectés par utilisateur (pour la modale de consultation)
$assignedLabels = [];
foreach ($assignedMap as $nu => $ids) {
    $labels = [];
    foreach ($ids as $pid) {
        if (isset($procLabel[$pid])) { $labels[] = $procLabel[$pid]; }
    }
    sort($labels);
    $assignedLabels[$nu] = $labels;
}

// Annuaire personnel_anac pour le formulaire d'ajout
$personnelAnacList = $pdo->query(
    "SELECT pa.idpersonnel, pa.numat, pa.nomag, pa.prenag,
            sa.codeserv, sa.libserv
     FROM personnel_anac pa
     LEFT JOIN service_anac sa ON sa.codeserv = pa.codeserv
     WHERE pa.numat != '0000'
     ORDER BY pa.nomag ASC"
)->fetchAll(PDO::FETCH_ASSOC);

/**
 * Rendu d'une liste de cases à cocher de processus, conviviale :
 * zone déroulante, recherche, tout cocher / tout décocher.
 * $assigned : identifiants déjà cochés ; $uid : suffixe unique pour les ids.
 */
function rendreCasesProcessus(array $processusList, array $assigned, string $uid): void
{
    ?>
    <div class="processus-wrap" data-uid="<?php echo htmlspecialchars($uid, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <input type="text" class="form-control form-control-sm processus-filtre" style="max-width:60%"
                   placeholder="Filtrer un processus..." onkeyup="filtrerProcessus(this)">
            <div>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="cocherProcessus('<?php echo $uid; ?>', true)">Tout cocher</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="cocherProcessus('<?php echo $uid; ?>', false)">Tout décocher</button>
            </div>
        </div>
        <div class="border rounded p-2 processus-box" style="max-height:200px;overflow:auto;background:#fff;">
            <?php if (empty($processusList)): ?>
                <div class="text-muted">Aucun processus disponible.</div>
            <?php else: ?>
                <?php foreach ($processusList as $proc):
                    $pid = (string)$proc['idprocessus'];
                    $checked = in_array($pid, $assigned, true) ? 'checked' : '';
                    $label = $proc['codeprocessus'] . ' - ' . $proc['nomprocessus'];
                ?>
                    <div class="form-check processus-item">
                        <input class="form-check-input" type="checkbox"
                               name="processus[]" value="<?php echo htmlspecialchars($pid, ENT_QUOTES, 'UTF-8'); ?>"
                               id="proc_<?php echo htmlspecialchars($uid . '_' . $pid, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $checked; ?>>
                        <label class="form-check-label" for="proc_<?php echo htmlspecialchars($uid . '_' . $pid, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <small class="text-muted">Laisser tout décoché signifie que l'utilisateur n'est lié à aucun processus.</small>
    </div>
    <?php
}
?>
<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
<!-- /.sidebar -->
</aside>

<style>
    .modal-lg .modal-content, #processusModal .modal-content {
        border: none;
        border-radius: 8px;
        box-shadow: 0 12px 34px rgba(3, 34, 76, 0.25);
        overflow: hidden;
    }
    .modal-header { border: none; }
    .modal-title { font-weight: bold; }
    .card-section-title {
        background: #f4f7fb;
        border-left: 4px solid #03224c;
        padding: 6px 10px;
        font-weight: bold;
        color: #03224c;
        margin: 14px 0 10px 0;
        border-radius: 3px;
    }
    .processus-box .form-check {
        padding: 4px 1.6rem;
        border-bottom: 1px dotted #eee;
        margin: 0;
    }
    .processus-box .form-check:last-child { border-bottom: none; }
    .processus-box .form-check:hover { background: #f4f7fb; }
    .processus-wrap .processus-filtre { border-color: #cdd7e5; }
    #addModal label, #processusModal strong { color: #03224c; }
    .select2-container .select2-selection--single { height: 38px; }
    .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
    #procModalList .list-group-item { border-left: 3px solid #03224c; }
</style>

<!-- Content Wrapper -->
<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>GESTION DES UTILISATEURS QLOG</b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header d-flex justify-content-between align-items-center" style="background-color:#03224c;color:white">
                    <?php if ($isAdmin): ?>
                        <button type="button" class="btn btn-success" data-toggle="modal" data-target="#addModal">
                            <i class="fas fa-user-plus"></i> Ajouter un utilisateur
                        </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <form id="filterForm" method="GET" action="utilisateur.php">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Nom / Prénom :</label>
                                    <select name="filterNomPrenom" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($nomsList as $nc): ?>
                                            <option value="<?php echo htmlspecialchars($nc); ?>" <?php echo ($filterNomPrenom === $nc) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($nc); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Statut du compte:</label>
                                    <select name="filterStatut" class="form-control select2">
                                        <option value="">Tous</option>
                                        <option value="1" <?php echo ($filterStatut === '1') ? 'selected' : ''; ?>>Activé</option>
                                        <option value="0" <?php echo ($filterStatut === '0') ? 'selected' : ''; ?>>Désactivé</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Processus concerné:</label>
                                    <select name="filterProcessus" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($processusList as $processus): ?>
                                            <option value="<?php echo htmlspecialchars($processus['idprocessus']); ?>" <?php echo ($filterProcessus == $processus['idprocessus']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($processus['codeprocessus'] . ' - ' . $processus['nomprocessus']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label>Entité:</label>
                                    <select name="filterService" class="form-control select2">
                                        <option value="">Tous</option>
                                        <?php foreach ($servicesList as $service): ?>
                                            <option value="<?php echo htmlspecialchars($service['codeserv']); ?>" <?php echo ($filterService == $service['codeserv']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($service['libserv']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Rechercher</button>
                                    <a href="utilisateur.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Réinitialiser</a>
                                </div>
                            </div>
                        </div>
                    </form>
                    <div class="mt-3 mb-3">
                        <strong>Nombre total d'utilisateurs :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>Matricule</th>
                                    <th>Nom</th>
                                    <th>Prénom</th>
                                    <th>Sexe</th>
                                    <th>Service</th>
                                    <th>Processus affectés</th>
                                    <th>Profil</th>
                                    <th>Statut</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($utilisateurs)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center text-muted py-4">
                                            <i class="fas fa-users fa-2x mb-2"></i><br>
                                            Aucun utilisateur trouvé.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($utilisateurs as $utilisateur):
                                        $assigned = $assignedMap[(string)$utilisateur['numat']] ?? [];
                                        $nbProc = count($assigned);
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($utilisateur['numat']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($utilisateur['nomag']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($utilisateur['prenag']); ?></td>
                                            <td>
                                                <?php if ($utilisateur['sexe'] === 'Masculin'): ?>
                                                    <span class="badge badge-info">Masculin</span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">Féminin</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($utilisateur['libserv']); ?></td>
                                            <td>
                                                <?php if ($nbProc > 0): $labelsUser = $assignedLabels[(string)$utilisateur['numat']] ?? []; ?>
                                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                                            onclick="voirProcessus(this)"
                                                            data-user="<?php echo htmlspecialchars($utilisateur['nomag'] . ' ' . $utilisateur['prenag'], ENT_QUOTES, 'UTF-8'); ?>"
                                                            data-procs="<?php echo htmlspecialchars(json_encode(array_values($labelsUser), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <i class="fas fa-list-ul"></i> <?php echo $nbProc; ?> processus
                                                    </button>
                                                <?php else: ?>
                                                    <span class="badge badge-light border">Aucun</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo $utilisateur['profil'] === 'Administrateur' ? 'badge-danger' : ($utilisateur['profil'] === 'Utilisateur_Power' ? 'badge-warning' : 'badge-secondary'); ?>">
                                                    <?php echo htmlspecialchars($utilisateur['profil']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($utilisateur['pconnexion'] == '0'): ?>
                                                    <span class="badge badge-danger">Désactivé</span>
                                                <?php else: ?>
                                                    <span class="badge badge-success">Activé</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($isAdmin): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $utilisateur['idpersonnel']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">Lecture seule</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $utilisateur['idpersonnel']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">Modifier l'utilisateur</h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;"><span>&times;</span></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <form id="editForm<?php echo $utilisateur['idpersonnel']; ?>" method="POST" action="update_utilisateur.php">
                                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                                                            <input type="hidden" name="idpersonnel" value="<?php echo $utilisateur['idpersonnel']; ?>">
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Matricule:</label>
                                                                        <input type="text" name="numat" readonly class="form-control" value="<?php echo htmlspecialchars($utilisateur['numat']); ?>" required>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Nom:</label>
                                                                        <input type="text" name="nomag" class="form-control" value="<?php echo htmlspecialchars($utilisateur['nomag']); ?>" required>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Prénom:</label>
                                                                        <input type="text" name="prenag" class="form-control" value="<?php echo htmlspecialchars($utilisateur['prenag']); ?>">
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Sexe:</label><br>
                                                                        <?php
                                                                            $sx   = mb_strtolower(trim((string)$utilisateur['sexe']));
                                                                            $estF = ($sx !== '' && strncmp($sx, 'f', 1) === 0);
                                                                            $estM = !$estF; // Masculin par défaut si inconnu
                                                                        ?>
                                                                        <div class="form-check form-check-inline">
                                                                            <input class="form-check-input" type="radio" name="sexe" value="Masculin" <?php echo $estM ? 'checked' : ''; ?>>
                                                                            <label class="form-check-label">Masculin</label>
                                                                        </div>
                                                                        <div class="form-check form-check-inline">
                                                                            <input class="form-check-input" type="radio" name="sexe" value="Féminin" <?php echo $estF ? 'checked' : ''; ?>>
                                                                            <label class="form-check-label">Féminin</label>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Entité:</label>
                                                                        <select name="codeserv" class="form-control" required>
                                                                            <?php foreach ($servicesList as $service): ?>
                                                                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>" <?php echo ($utilisateur['codeserv'] == $service['codeserv']) ? 'selected' : ''; ?>>
                                                                                    <?php echo htmlspecialchars($service['libserv']); ?>
                                                                                </option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Profil utilisateur:</label>
                                                                        <select name="profil" class="form-control" required>
                                                                            <option value="Utilisateur_Power" <?php echo ($utilisateur['profil'] === 'Utilisateur_Power') ? 'selected' : ''; ?>>Utilisateur Power</option>
                                                                            <option value="Consultant" <?php echo ($utilisateur['profil'] === 'Consultant') ? 'selected' : ''; ?>>Consultant</option>
                                                                            <option value="Administrateur" <?php echo ($utilisateur['profil'] === 'Administrateur') ? 'selected' : ''; ?>>Administrateur</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Statut:</label>
                                                                        <select name="pconnexion" class="form-control" required>
                                                                            <option value="1" <?php echo ($utilisateur['pconnexion'] == '1') ? 'selected' : ''; ?>>Activé</option>
                                                                            <option value="0" <?php echo ($utilisateur['pconnexion'] == '0') ? 'selected' : ''; ?>>Désactivé</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <div class="form-group">
                                                                        <label>Mot de passe (laisser vide pour ne pas modifier):</label>
                                                                        <input type="password" name="pwd" class="form-control" placeholder="Nouveau mot de passe">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="form-group">
                                                                <label><strong>Processus affectés :</strong></label>
                                                                <?php rendreCasesProcessus($processusList, $assigned, 'edit' . $utilisateur['idpersonnel']); ?>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                                                                <button type="button" class="btn btn-primary" onclick="submitEditForm(<?php echo $utilisateur['idpersonnel']; ?>)">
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
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterNomPrenom=<?php echo urlencode($filterNomPrenom); ?>&filterStatut=<?php echo $filterStatut; ?>&filterProcessus=<?php echo $filterProcessus; ?>&filterService=<?php echo $filterService; ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage   = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterNomPrenom=<?php echo urlencode($filterNomPrenom); ?>&filterStatut=<?php echo $filterStatut; ?>&filterProcessus=<?php echo $filterProcessus; ?>&filterService=<?php echo $filterService; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterNomPrenom=<?php echo urlencode($filterNomPrenom); ?>&filterStatut=<?php echo $filterStatut; ?>&filterProcessus=<?php echo $filterProcessus; ?>&filterService=<?php echo $filterService; ?>">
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

<!-- Modale d'ajout d'utilisateur -->
<div class="modal fade" id="addModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title"><i class="fas fa-user-plus mr-2"></i>Ajouter un nouvel utilisateur</h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div id="alertDoublon" class="alert alert-danger" style="display:none;">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <strong>Doublon détecté.</strong> Ce matricule (<span id="doublonNumat"></span>) est déjà enregistré dans QLOG. Veuillez choisir un autre agent.
                </div>
                <div id="alertSelectionOk" class="alert alert-success" style="display:none;">
                    <i class="fas fa-check-circle mr-2"></i>
                    Agent sélectionné, vérifiez les informations avant d'enregistrer.
                </div>

                <form id="addForm" method="POST" action="create_utilisateur.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="card-section-title">1. Agent depuis l'annuaire ANAC</div>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="form-group">
                                <label><strong>Sélectionner un agent :</strong> <i style="color:red">*</i></label>
                                <select id="selectPersonnel" class="form-control" style="width:100%">
                                    <option value="">-- Rechercher par nom ou prénom --</option>
                                    <?php foreach ($personnelAnacList as $pers): ?>
                                        <option
                                            value="<?php echo htmlspecialchars($pers['numat']); ?>"
                                            data-numat="<?php echo htmlspecialchars($pers['numat']); ?>"
                                            data-nomag="<?php echo htmlspecialchars($pers['nomag']); ?>"
                                            data-prenag="<?php echo htmlspecialchars($pers['prenag']); ?>"
                                            data-codeserv="<?php echo htmlspecialchars($pers['codeserv']); ?>"
                                            data-libserv="<?php echo htmlspecialchars($pers['libserv']); ?>">
                                            <?php echo htmlspecialchars($pers['nomag'] . ' ' . $pers['prenag']); ?> (<?php echo htmlspecialchars($pers['numat']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Tapez le nom ou le matricule pour filtrer la liste</small>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Matricule ANAC :</label>
                                <input type="text" name="numat" id="champNumat" class="form-control" readonly placeholder="Auto-rempli" style="background:#f8f9fa;font-weight:bold;color:#03224c;">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Nom :</label>
                                <input type="text" name="nomag" id="champNom" class="form-control" readonly placeholder="Auto-rempli" style="background:#f8f9fa;">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Prénom :</label>
                                <input type="text" name="prenag" id="champPrenom" class="form-control" readonly placeholder="Auto-rempli" style="background:#f8f9fa;">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Service / Entité :</label>
                                <input type="text" id="champLibserv" class="form-control" readonly placeholder="Auto-rempli" style="background:#f8f9fa;">
                                <input type="hidden" name="codeserv" id="champCodeserv">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Sexe :</label><br>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="sexe" value="Masculin" checked>
                                    <label class="form-check-label">Masculin</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="sexe" value="Féminin">
                                    <label class="form-check-label">Féminin</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-section-title">2. Profil et compte</div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Profil :</label>
                                <select name="profil" class="form-control" required>
                                    <option value="Utilisateur_Power">Utilisateur Power</option>
                                    <option value="Consultant" selected>Consultant</option>
                                    <option value="Administrateur">Administrateur</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Statut compte :</label>
                                <select name="pconnexion" class="form-control" required>
                                    <option value="1" selected>Activé</option>
                                    <option value="0">Désactivé</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Mot de passe :</label>
                                <input type="text" name="pwd" class="form-control" required value="1234">
                                <small class="text-muted">Par défaut : 1234 (l'utilisateur peut le modifier ensuite)</small>
                            </div>
                        </div>
                    </div>
                    <div class="card-section-title">3. Processus affectés</div>
                    <div class="form-group">
                        <?php rendreCasesProcessus($processusList, [], 'add'); ?>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times"></i> Fermer</button>
                        <button type="button" class="btn btn-primary" id="btnEnregistrer" disabled onclick="submitAddForm()">
                            <i class="fas fa-save"></i> Enregistrer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modale : liste des processus affectés à un utilisateur -->
<div class="modal fade" id="processusModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background-color:#03224c;color:white;">
                <h5 class="modal-title"><i class="fas fa-project-diagram mr-2"></i>Processus affectés</h5>
                <button type="button" class="close" data-dismiss="modal" style="color:white;"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Utilisateur : <strong id="procModalUser"></strong></p>
                <ul class="list-group" id="procModalList"></ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
            </div>
        </div>
    </div>
</div>

<?php include("pied.php"); ?>
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/select2/js/select2.full.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$(document).ready(function() {
    $('.select2').select2({ width: '100%' });

    // Appliquer les filtres automatiquement au changement (sans bouton Rechercher)
    $('#filterForm').on('change', 'select[name="filterNomPrenom"], select[name="filterStatut"], select[name="filterProcessus"], select[name="filterService"]', function() {
        $('#filterForm').submit();
    });

    $('#selectPersonnel').select2({
        width: '100%',
        placeholder: 'Rechercher par nom, prénom ou matricule...',
        allowClear: true,
        dropdownParent: $('#addModal'),
        language: {
            noResults: function() { return "Aucun agent trouvé"; },
            searching: function() { return "Recherche en cours..."; }
        }
    });

    $('#selectPersonnel').on('change', function() {
        var selected = $(this).find('option:selected');
        var numat    = selected.data('numat')   || '';
        var nomag    = selected.data('nomag')   || '';
        var prenag   = selected.data('prenag')  || '';
        var codeserv = selected.data('codeserv')|| '';
        var libserv  = selected.data('libserv') || '';

        $('#champNumat').val(numat);
        $('#champNom').val(nomag);
        $('#champPrenom').val(prenag);
        $('#champCodeserv').val(codeserv);
        $('#champLibserv').val(libserv);

        $('#alertDoublon').hide();
        $('#alertSelectionOk').hide();
        $('#btnEnregistrer').prop('disabled', true);

        if (!numat) return;

        $.ajax({
            url: 'check_numat_exist.php',
            type: 'POST',
            dataType: 'json',
            data: { numat: numat },
            success: function(response) {
                if (response.exists) {
                    $('#doublonNumat').text(numat);
                    $('#alertDoublon').show();
                    $('#alertSelectionOk').hide();
                    $('#btnEnregistrer').prop('disabled', true);
                } else {
                    $('#alertDoublon').hide();
                    $('#alertSelectionOk').show();
                    $('#btnEnregistrer').prop('disabled', false);
                }
            },
            error: function() {
                $('#alertSelectionOk').show();
                $('#btnEnregistrer').prop('disabled', false);
            }
        });
    });

    $('#addModal').on('hidden.bs.modal', function() {
        $('#selectPersonnel').val('').trigger('change');
        $('#champNumat, #champNom, #champPrenom, #champCodeserv, #champLibserv').val('');
        $('#alertDoublon, #alertSelectionOk').hide();
        $('#btnEnregistrer').prop('disabled', true);
    });
});

// Ouvrir la modale listant les processus affectés d'un utilisateur
function voirProcessus(btn) {
    var user = btn.getAttribute('data-user') || '';
    var procs = [];
    try { procs = JSON.parse(btn.getAttribute('data-procs') || '[]'); } catch (e) { procs = []; }
    document.getElementById('procModalUser').textContent = user;
    var list = document.getElementById('procModalList');
    list.innerHTML = '';
    if (procs.length === 0) {
        list.innerHTML = '<li class="list-group-item text-muted">Aucun processus affecté.</li>';
    } else {
        procs.forEach(function(p, i) {
            var li = document.createElement('li');
            li.className = 'list-group-item d-flex align-items-center';
            li.innerHTML = '<span class="badge badge-primary mr-2">' + (i + 1) + '</span>' + escapeHtmlU(p);
            list.appendChild(li);
        });
    }
    $('#processusModal').modal('show');
}

function escapeHtmlU(s) {
    var d = document.createElement('div');
    d.textContent = (s == null) ? '' : s;
    return d.innerHTML;
}

// Cocher / décocher tous les processus d'une zone
function cocherProcessus(uid, etat) {
    document.querySelectorAll('.processus-wrap[data-uid="' + uid + '"] .processus-item input[type=checkbox]').forEach(function(cb) {
        cb.checked = etat;
    });
}

// Filtrer les processus affichés dans une zone
function filtrerProcessus(input) {
    var terme = input.value.toLowerCase();
    var wrap = input.closest('.processus-wrap');
    wrap.querySelectorAll('.processus-item').forEach(function(item) {
        var txt = item.textContent.toLowerCase();
        item.style.display = (txt.indexOf(terme) !== -1) ? '' : 'none';
    });
}

<?php if (isset($_GET['success'])): ?>
    Swal.fire({
        icon: 'success',
        title: 'Succès',
        text: '<?php echo $_GET['success'] == 'add' ? "Utilisateur ajouté avec succès." : "Utilisateur modifié avec succès."; ?>',
        confirmButtonColor: '#03224c'
    });
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
    <?php
    $message = "";
    switch ($_GET['error']) {
        case 'matricule_exists': $message = "Ce matricule existe déjà dans la base de données."; break;
        case 'csrf':             $message = "Jeton de sécurité invalide. Veuillez recharger la page."; break;
        case 'validation':       $message = "Données du formulaire invalides. Veuillez vérifier votre saisie."; break;
        case 'database_error':   $message = "Erreur de base de données. Veuillez réessayer."; break;
        default:                 $message = "Une erreur est survenue.";
    }
    ?>
    Swal.fire({ icon: 'error', title: 'Erreur', text: '<?php echo $message; ?>', confirmButtonColor: '#03224c' });
<?php endif; ?>

function submitAddForm() {
    var numat = $('#champNumat').val();
    if (!numat) {
        Swal.fire({ icon: 'warning', title: 'Agent requis', text: 'Veuillez sélectionner un agent dans la liste.', confirmButtonColor: '#03224c' });
        return;
    }
    Swal.fire({
        title: "Confirmer l'ajout ?",
        html: "Ajouter <strong>" + $('#champNom').val() + ' ' + $('#champPrenom').val() + "</strong> (matricule <strong>" + numat + "</strong>) ?",
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#03224c',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Oui, ajouter',
        cancelButtonText: 'Annuler'
    }).then(function(result) {
        if (result.isConfirmed) { document.getElementById('addForm').submit(); }
    });
}

function submitEditForm(idpersonnel) {
    Swal.fire({
        title: 'Confirmer la modification ?',
        text: "Voulez-vous vraiment modifier cet utilisateur ?",
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#03224c',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Oui, modifier',
        cancelButtonText: 'Annuler'
    }).then(function(result) {
        if (result.isConfirmed) { document.getElementById('editForm' + idpersonnel).submit(); }
    });
}
</script>