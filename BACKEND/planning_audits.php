<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Récupérer les années programmées depuis programme_audit_smq
$stmt = $pdo->query("SELECT `annee` FROM `programme_audit_smq` GROUP BY `annee` ORDER BY `annee` ASC");
$anneesProgrammees = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Récupérer l'année en cours ou celle sélectionnée
$annee = isset($_GET['annee']) ? (int)$_GET['annee'] : date('Y');

// Vérifier si l'année sélectionnée est programmée
$anneeEstProgrammee = in_array($annee, $anneesProgrammees);

// Récupérer la liste des processus
$processusList = $pdo->query("SELECT idprocessus, codeprocessus FROM processus_smq ORDER BY codeprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les données du planning pour l'année sélectionnée
$planningData = [];
if ($anneeEstProgrammee) {
    $stmt = $pdo->prepare("SELECT semaine, mois, idprocessus FROM planning_audit_smq WHERE annee = ?");
    $stmt->execute([$annee]);
    $planningData = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Organiser les données par semaine
$planningBySemaine = [];
foreach ($planningData as $data) {
    $semaine = $data['semaine'];
    $idprocessus = $data['idprocessus'];
    if (!isset($planningBySemaine[$semaine])) {
        $planningBySemaine[$semaine] = [];
    }
    $planningBySemaine[$semaine][] = $idprocessus;
}

// Générer les mois et les couleurs
$mois = [
    1  => ['nom' => 'JANVIER',   'couleur' => '#d4f1f4'],
    2  => ['nom' => 'FEVRIER',   'couleur' => '#d4f4e1'],
    3  => ['nom' => 'MARS',      'couleur' => '#f9f4d4'],
    4  => ['nom' => 'AVRIL',     'couleur' => '#f9e1d4'],
    5  => ['nom' => 'MAI',       'couleur' => '#e8d4f9'],
    6  => ['nom' => 'JUIN',      'couleur' => '#f9d4e7'],
    7  => ['nom' => 'JUILLET',   'couleur' => '#e1d4f9'],
    8  => ['nom' => 'AOUT',      'couleur' => '#d4f9f4'],
    9  => ['nom' => 'SEPTEMBRE', 'couleur' => '#f4f9d4'],
    10 => ['nom' => 'OCTOBRE',   'couleur' => '#f9d4d4'],
    11 => ['nom' => 'NOVEMBRE',  'couleur' => '#d4f9e7'],
    12 => ['nom' => 'DECEMBRE',  'couleur' => '#f4d4f9']
];

// Générer les semaines pour chaque mois (logique visuelle, pas ISO)
$semainesParMois = [
    1  => range(1, 5),    // Janvier: S01-S05
    2  => range(6, 9),    // Février: S06-S09
    3  => range(10, 14),  // Mars: S10-S14
    4  => range(15, 18),  // Avril: S15-S18
    5  => range(19, 22),  // Mai: S19-S22
    6  => range(23, 26),  // Juin: S23-S26
    7  => range(27, 31),  // Juillet: S27-S31
    8  => range(32, 35),  // Août: S32-S35
    9  => range(36, 39),  // Septembre: S36-S39
    10 => range(40, 44),  // Octobre: S40-S44
    11 => range(45, 48),  // Novembre: S45-S48
    12 => range(49, 53)   // Décembre: S49-S53
];

// Variables pour les messages
$successMessage = '';
$errorMessage = '';

// Enregistrer le planning
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_planning'])) {
    $annee = $_POST['annee'];
    
    // Vérifier à nouveau si l'année est programmée (sécurité)
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM programme_audit_smq WHERE annee = ?");
    $checkStmt->execute([$annee]);
    $anneeEstProgrammee = $checkStmt->fetchColumn() > 0;
    
    if (!$anneeEstProgrammee) {
        $errorMessage = "Impossible d'enregistrer le planning : l'année $annee n'est pas programmée dans le programme d'audit.";
    } else {
        $pdo->beginTransaction();
        try {
            // Supprimer les anciennes données pour cette année
            $deleteStmt = $pdo->prepare("DELETE FROM planning_audit_smq WHERE annee = ?");
            $deleteStmt->execute([$annee]);

            // Préparer la requête d'insertion
            $insertStmt = $pdo->prepare("INSERT INTO planning_audit_smq (annee, semaine, mois, idprocessus, createur, date_creation) VALUES (?, ?, ?, ?, ?, NOW())");
            $inserted = false;
            $totalInserted = 0;

            // Parcourir toutes les semaines possibles (1 à 53)
            for ($semaine = 1; $semaine <= 53; $semaine++) {
                $fieldName = "processus_" . $semaine;

                // Vérifier si des processus sont sélectionnés pour cette semaine
                if (isset($_POST[$fieldName]) && !empty($_POST[$fieldName])) {
                    $processusArray = $_POST[$fieldName];

                    // Déterminer le mois pour cette semaine (logique visuelle)
                    $moisNum = 1;
                    foreach ($semainesParMois as $m => $semaines) {
                        if (in_array($semaine, $semaines)) {
                            $moisNum = $m;
                            break;
                        }
                    }

                    // Insérer chaque processus sélectionné
                    foreach ($processusArray as $idprocessus) {
                        if (!empty($idprocessus) && $idprocessus !== '') {
                            $insertStmt->execute([$annee, $semaine, $moisNum, $idprocessus, $numat]);
                            $inserted = true;
                            $totalInserted++;
                        }
                    }
                }
            }

            $pdo->commit();

            if ($inserted) {
                $successMessage = "Planning enregistré avec succès! ($totalInserted enregistrement(s) créé(s))";

                // Recharger les données après insertion
                $stmt = $pdo->prepare("SELECT semaine, mois, idprocessus FROM planning_audit_smq WHERE annee = ?");
                $stmt->execute([$annee]);
                $planningData = $stmt->fetchAll(PDO::FETCH_ASSOC);

                // Réorganiser les données par semaine
                $planningBySemaine = [];
                foreach ($planningData as $data) {
                    $semaine = $data['semaine'];
                    $idprocessus = $data['idprocessus'];
                    if (!isset($planningBySemaine[$semaine])) {
                        $planningBySemaine[$semaine] = [];
                    }
                    $planningBySemaine[$semaine][] = $idprocessus;
                }
            } else {
                $errorMessage = "Aucun processus sélectionné pour enregistrement.";
            }

        } catch (Exception $e) {
            $pdo->rollBack();
            $errorMessage = "Erreur lors de l'enregistrement du planning: " . $e->getMessage();
        }
    }
}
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
                            <center><strong><b>PLANNING ANNUEL D'AUDITS</b></strong></center>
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

                    <!-- Sélecteur d'année -->
                    <form method="GET" action="planning_audits.php" class="form-inline">
                        <label for="annee" class="mr-2" style="color: white;">Année :</label>
                        <select name="annee" id="annee" class="form-control mr-2" onchange="this.form.submit()">
                            <?php 
                            // Afficher les années de 2024 à 2050
                            for ($y = 2024; $y <= 2050; $y++): 
                                $estProgrammee = in_array($y, $anneesProgrammees);
                            ?>
                                <option value="<?php echo $y; ?>" 
                                    <?php echo ($y == $annee) ? 'selected' : ''; ?>
                                    data-programmee="<?php echo $estProgrammee ? '1' : '0'; ?>">
                                    <?php echo $y; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </form>

                    <!-- Boutons alignés à droite -->
                   <div class="d-flex gap-2">
    <?php if ($isAdmin && $anneeEstProgrammee): ?>
        <!-- Bouton Enregistrer -->
        <button type="button" class="btn btn-success mr-2" onclick="savePlanning()">
            <i class="fas fa-save"></i> Enregistrer le planning
        </button>
    <?php endif; ?>

    <!-- Bouton Imprimer PDF -->
    <?php if ($anneeEstProgrammee): ?>
        <a href="imprimer_planning_audit.php?annee=<?= $annee ?>" 
           class="btn btn-info mr-2" 
           target="_blank"
           title="Imprimer le planning d'audit au format PDF">
            <i class="fas fa-file-pdf"></i> Imprimer PDF
        </a>
    <?php endif; ?>

    <!-- Bouton Voir Tableau Planning -->
    <a href="tableau_planning_audits.php"
       class="btn btn-primary mr-2"
       onclick="return confirm('Voulez-vous vraiment afficher le tableau complet du planning des audits ?');">
        <i class="fas fa-table"></i> Voir Tableau
    </a>

    <!-- Bouton Extraction Excel -->
    <?php if ($anneeEstProgrammee): ?>
        <a href="extraction_planning_audits.php?annee=<?= $annee ?>"
           class="btn btn-warning"
           target="_blank"
           title="Export du planning des audits au format Excel"
           onclick="return confirm('Confirmez-vous l\'extraction du planning des audits au format Excel ?');">
            <i class="fas fa-file-excel"></i> Exporter en Excel
        </a>
    <?php endif; ?>
</div>
                </div>

                <div class="card-body">
                    <?php if (!$anneeEstProgrammee): ?>
                        <div class="alert alert-warning alert-dismissible">
                            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                            <h5><i class="icon fas fa-exclamation-triangle"></i> Attention !</h5>
                            L'année <?php echo $annee; ?> n'est pas programmée dans le programme d'audit. 
                            Vous ne pouvez pas planifier d'audits pour cette année. 
                            Veuillez d'abord programmer cette année avant de planifier les audits.
                        </div>
                    <?php endif; ?>

                    <!-- Tableau du planning -->
                    <?php if ($anneeEstProgrammee): ?>
                    <form id="planningForm" method="POST" action="planning_audits.php">
                        <input type="hidden" name="annee" value="<?php echo $annee; ?>">
                        <input type="hidden" name="save_planning" value="1">
                        <div class="table-responsive">
                            <table class="table table-bordered" style="font-size: 12px;">
                                <thead>
                                    <tr>
                                        <th rowspan="2" style="vertical-align: middle; text-align: center; background-color: #03224c; color: white;">Semaine</th>
                                        <?php
                                        // Afficher les en-têtes de mois avec le bon nombre de colonnes
                                        for ($m = 1; $m <= 12; $m++):
                                            $nbSemaines = count($semainesParMois[$m]);
                                        ?>
                                            <th colspan="<?php echo $nbSemaines; ?>" style="text-align: center; background-color: <?php echo $mois[$m]['couleur']; ?>; color: black;">
                                                <?php echo $mois[$m]['nom']; ?>
                                            </th>
                                        <?php endfor; ?>
                                    </tr>
                                    <tr>
                                        <?php
                                        // Afficher les numéros de semaine
                                        for ($m = 1; $m <= 12; $m++):
                                            foreach ($semainesParMois[$m] as $semaine):
                                        ?>
                                                    <th style="text-align: center; background-color: <?php echo $mois[$m]['couleur']; ?>;">
                                                        S<?php echo str_pad($semaine, 2, '0', STR_PAD_LEFT); ?>
                                                    </th>
                                        <?php
                                            endforeach;
                                        endfor;
                                        ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td style="background-color: #03224c; color: white; vertical-align: middle; text-align: center;">
                                            <strong>Processus/Autres</strong>
                                        </td>
                                        <?php
                                        // Afficher les cellules de sélection par semaine
                                        for ($m = 1; $m <= 12; $m++):
                                            foreach ($semainesParMois[$m] as $semaine):
                                        ?>
                                                    <td style="background-color: <?php echo $mois[$m]['couleur']; ?>; vertical-align: top; min-width: 120px; padding: 5px;">
                                                        <select name="processus_<?php echo $semaine; ?>[]" class="form-control form-control-sm select2-processus" multiple="multiple" style="width: 100%;">
                                                            <option value="">-- Sélectionner --</option>
                                                            <?php foreach ($processusList as $processus): ?>
                                                                <option value="<?php echo $processus['idprocessus']; ?>"
                                                                    <?php
                                                                    if (isset($planningBySemaine[$semaine]) && in_array($processus['idprocessus'], $planningBySemaine[$semaine])) {
                                                                        echo 'selected';
                                                                    }
                                                                    ?>>
                                                                    <?php echo htmlspecialchars($processus['codeprocessus']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                        <?php
                                            endforeach;
                                        endfor;
                                        ?>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>

                <!-- Pied de page du planning -->
                <div class="card-footer" style="background-color: #f8f9fa;">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Proposé le :</strong> <?php echo date('d/m/Y'); ?></p>
                            <p><strong>Par :</strong> <?php echo htmlspecialchars($_SESSION['nomag'] ?? ''); ?> <?php echo htmlspecialchars($_SESSION['prenag'] ?? ''); ?></p>
                        </div>
                        <div class="col-md-6 text-right">
                            <p><strong>Approuvé le :</strong> ______________________</p>
                            <p><strong>Pour le Directeur Général :</strong> ______________________</p>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-12 text-center">
                            <p><strong>Responsable Qualité :</strong> ______________________</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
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
    // Initialiser Select2 pour les listes déroulantes multiples
    $('.select2-processus').select2({
        placeholder: "-- Sélectionner --",
        allowClear: true,
        width: '100%'
    });

    // Afficher les messages SweetAlert2
    <?php if ($successMessage): ?>
        Swal.fire({
            icon: 'success',
            title: 'Succès',
            text: '<?php echo $successMessage; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        Swal.fire({
            icon: 'error',
            title: 'Erreur',
            text: '<?php echo $errorMessage; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    // Vérifier si l'année sélectionnée est programmée au chargement
    const anneeSelect = document.getElementById('annee');
    const selectedOption = anneeSelect.options[anneeSelect.selectedIndex];
    const estProgrammee = selectedOption.getAttribute('data-programmee') === '1';

    if (!estProgrammee) {
        Swal.fire({
            icon: 'warning',
            title: 'Année non programmée',
            text: 'L\'année sélectionnée n\'est pas programmée dans le programme d\'audit. Vous ne pouvez pas planifier d\'audits pour cette année.',
            confirmButtonColor: '#03224c'
        });
    }
});

function savePlanning() {
    // Vérifier s'il y a au moins une sélection
    let hasSelection = false;
    $('.select2-processus').each(function() {
        if ($(this).val() && $(this).val().length > 0) {
            hasSelection = true;
            return false; // Sortir de la boucle
        }
    });

    if (!hasSelection) {
        Swal.fire({
            icon: 'warning',
            title: 'Aucune sélection',
            text: 'Veuillez sélectionner au moins un processus pour une semaine.',
            confirmButtonColor: '#03224c'
        });
        return;
    }

    Swal.fire({
        title: 'Confirmer l\'enregistrement',
        text: 'Êtes-vous sûr de vouloir enregistrer le planning pour l\'année <?php echo $annee; ?> ?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#03224c',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Oui, enregistrer',
        cancelButtonText: 'Annuler'
    }).then((result) => {
        if (result.isConfirmed) {
            // Soumettre le formulaire
            $('#planningForm').submit();
        }
    });
}

// Vérification lors du changement d'année
document.getElementById('annee').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const estProgrammee = selectedOption.getAttribute('data-programmee') === '1';
    const annee = selectedOption.value;

    if (!estProgrammee) {
        Swal.fire({
            icon: 'warning',
            title: 'Année non programmée',
            text: 'L\'année ' + annee + ' n\'est pas programmée dans le programme d\'audit. Vous ne pouvez pas planifier d\'audits pour cette année.',
            confirmButtonColor: '#03224c'
        }).then((result) => {
            // Soumettre le formulaire quand même pour changer l'année
            this.form.submit();
        });
    } else {
        this.form.submit();
    }
});
</script>