<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer les filtres
$filterType = isset($_GET['filterType']) ? $_GET['filterType'] : '';
$filterRecevabilite = isset($_GET['filterRecevabilite']) ? $_GET['filterRecevabilite'] : '';
$filterEtat = isset($_GET['filterEtat']) ? $_GET['filterEtat'] : '';
$filterDateReclamation = isset($_GET['filterDateReclamation']) ? $_GET['filterDateReclamation'] : '';
$filterDateReponse = isset($_GET['filterDateReponse']) ? $_GET['filterDateReponse'] : '';

// Pagination
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $results_per_page;

// Requête SQL avec filtrage
$sql = "SELECT *, (CASE 
        WHEN personnel_anac.numat = '0000' THEN 'Internaute'
        ELSE CONCAT(personnel_anac.nomag, ' ', personnel_anac.prenag)
    END) AS agent_operation,
     formulaire_reclamation_client_smq.date_accus_reception,
    formulaire_reclamation_client_smq.date_soumission,
    formulaire_reclamation_client_smq.date_reponse,
    formulaire_reclamation_client_smq.date_reclamation,

    -- Calcul du délai entre la date de réclamation et l'accusé de réception
    DATEDIFF(formulaire_reclamation_client_smq.date_accus_reception, formulaire_reclamation_client_smq.date_reclamation) AS delai_accus_reception,

    -- Calcul du délai entre la date de réclamation et la date de réponse
    DATEDIFF(formulaire_reclamation_client_smq.date_reponse, formulaire_reclamation_client_smq.date_reclamation) AS delai_reponse,

    -- Vérification si l'accusé de réception est dans le délai de 5 jours ouvrés
    CASE 
        WHEN DATEDIFF(formulaire_reclamation_client_smq.date_accus_reception, formulaire_reclamation_client_smq.date_reclamation) <= 5 THEN 'Délai respecté'
        ELSE 'Délai dépassé'
    END AS accus_reception_status,

    -- Vérification si la réponse est donnée dans les 25 jours ouvrés
    CASE 
        WHEN DATEDIFF(formulaire_reclamation_client_smq.date_reponse, formulaire_reclamation_client_smq.date_reclamation) <= 25 THEN 'Délai respecté'
        ELSE 'Délai dépassé'
    END AS reponse_status

FROM formulaire_reclamation_client_smq

LEFT JOIN personnel_anac 
    ON personnel_anac.numat = formulaire_reclamation_client_smq.numat WHERE 1=1";

// Appliquer les filtres
if (!empty($filterType)) {
    $sql .= " AND type_reclamation = :filterType";
}
if (!empty($filterRecevabilite)) {
    $sql .= " AND recevabilite = :filterRecevabilite";
}
if (!empty($filterEtat)) {
    $sql .= " AND etat_reclamation = :filterEtat";
}
if (!empty($filterDateReclamation)) {
    $sql .= " AND date_reclamation = :filterDateReclamation";
}
if (!empty($filterDateReponse)) {
    $sql .= " AND date_reponse = :filterDateReponse";
}

$sql .= " ORDER BY idreclamation DESC LIMIT $offset, $results_per_page";
$stmt = $pdo->prepare($sql);

// Bind des paramètres de filtres
if (!empty($filterType)) {
    $stmt->bindValue(':filterType', $filterType, PDO::PARAM_STR);
}
if (!empty($filterRecevabilite)) {
    $stmt->bindValue(':filterRecevabilite', $filterRecevabilite, PDO::PARAM_STR);
}
if (!empty($filterEtat)) {
    $stmt->bindValue(':filterEtat', $filterEtat, PDO::PARAM_STR);
}
if (!empty($filterDateReclamation)) {
    $stmt->bindValue(':filterDateReclamation', $filterDateReclamation, PDO::PARAM_STR);
}
if (!empty($filterDateReponse)) {
    $stmt->bindValue(':filterDateReponse', $filterDateReponse, PDO::PARAM_STR);
}

$stmt->execute();
$reclamations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$count_sql = "SELECT COUNT(*) as total FROM formulaire_reclamation_client_smq WHERE 1=1";
$count_params = [];
if (!empty($filterType)) {
    $count_sql .= " AND type_reclamation = ?";
    $count_params[] = $filterType;
}
if (!empty($filterRecevabilite)) {
    $count_sql .= " AND recevabilite = ?";
    $count_params[] = $filterRecevabilite;
}
if (!empty($filterEtat)) {
    $count_sql .= " AND etat_reclamation = ?";
    $count_params[] = $filterEtat;
}
if (!empty($filterDateReclamation)) {
    $count_sql .= " AND date_reclamation = ?";
    $count_params[] = $filterDateReclamation;
}
if (!empty($filterDateReponse)) {
    $count_sql .= " AND date_reponse = ?";
    $count_params[] = $filterDateReponse;
}

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($count_params);
$total_reclamations = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_reclamations / $results_per_page);

// Fonction pour construire la chaîne de requête
function buildQueryString() {
    $queryString = '';
    $filters = ['filterType', 'filterRecevabilite', 'filterEtat', 'filterDateReclamation', 'filterDateReponse'];
    foreach ($filters as $filter) {
        if (isset($_GET[$filter]) && !empty($_GET[$filter])) {
            $queryString .= '&' . $filter . '=' . urlencode($_GET[$filter]);
        }
    }
    return $queryString;
}
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
<!-- /.sidebar-menu -->
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>GESTION DES RÉCLAMATIONS</b></strong></center>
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
                    <h3 class="card-title">Liste des Réclamations enregistrées</h3>
                    <a href="formulaire_reclamation.php" class="btn btn-success">
                        <i class="fas fa-plus"></i> Ajouter une réclamation
                    </a>
                </div>
                <div class="card-body">
                    <!-- Filtres -->
                    <form method="GET" action="gestion_reclamations.php">
                        <div class="row">
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="filterType">Type:</label>
                                    <select id="filterType" name="filterType" class="form-control select2">
                                        <option value="">Tous les types</option>
                                        <option value="reclamation" <?php echo ($filterType === 'reclamation') ? 'selected' : ''; ?>>Réclamation</option>
                                        <option value="suggestion" <?php echo ($filterType === 'suggestion') ? 'selected' : ''; ?>>Suggestion</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="filterRecevabilite">Recevabilité:</label>
                                    <select id="filterRecevabilite" name="filterRecevabilite" class="form-control select2">
                                        <option value="">Toutes</option>
                                        <option value="Oui" <?php echo ($filterRecevabilite === 'Oui') ? 'selected' : ''; ?>>Oui</option>
                                        <option value="Non" <?php echo ($filterRecevabilite === 'Non') ? 'selected' : ''; ?>>Non</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="filterEtat">État:</label>
                                    <select id="filterEtat" name="filterEtat" class="form-control select2">
                                        <option value="">Tous</option>
                                        <option value="Résolu" <?php echo ($filterEtat === 'Résolu') ? 'selected' : ''; ?>>Résolu</option>
                                        <option value="En cours" <?php echo ($filterEtat === 'En cours') ? 'selected' : ''; ?>>En cours</option>
                                        <option value="Litige" <?php echo ($filterEtat === 'Litige') ? 'selected' : ''; ?>>Litige</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="filterDateReclamation">Date Réclamation:</label>
                                    <input type="date" id="filterDateReclamation" name="filterDateReclamation" class="form-control" value="<?php echo $filterDateReclamation; ?>">
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="filterDateReponse">Date Réponse:</label>
                                    <input type="date" id="filterDateReponse" name="filterDateReponse" class="form-control" value="<?php echo $filterDateReponse; ?>">
                                </div>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-filter"></i> Filtrer
                                </button>
                            </div>
                        </div>
                    </form>
                    <div class="mt-2">
                        <a href="gestion_reclamations.php" class="btn btn-warning">
                            <i class="fas fa-sync-alt"></i> Réinitialiser
                        </a>
                    </div>

                    <!-- Nombre total de réclamations -->
                    <div class="mt-3">
                        <strong>Nombre total de réclamations :</strong> <?php echo $total_reclamations; ?>
                    </div>

                    <!-- Tableau des réclamations -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>N°réclamation</th>
                                     <th>Agent Opération</th>
                                    <th>Canal utilisé</th>
                                    <th>Date réclamation</th>
                                    <th>Type</th>
                                    <th>Recevabilité</th>
                                    <th>État</th>
                                    <th>Identification du réclamant</th>
                                    <th>Date Accusé reception</th>
                                    <th>Date Réponse</th>
                                    <th>Délai Accusé reception</th>
                                    <th>Delai Reponse</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($reclamations)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center">Aucune réclamation trouvée.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($reclamations as $reclamation): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($reclamation['idreclamation']); ?></td>
                                            <td><?php echo htmlspecialchars($reclamation['agent_operation']); ?><br/>
                                                <?php echo htmlspecialchars($reclamation['date_soumission']); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($reclamation['canal_utilise']); ?></td>
                                            <td><?php echo htmlspecialchars(date('d/m/Y', strtotime($reclamation['date_reclamation']))); ?></td>
                                            <td>
                                                <span class="badge <?php echo ($reclamation['type_reclamation'] === 'reclamation') ? 'badge-danger' : 'badge-info'; ?>">
                                                    <?php echo ($reclamation['type_reclamation'] === 'reclamation') ? 'Réclamation' : 'Suggestion'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo ($reclamation['recevabilite'] === 'Oui') ? 'badge-success' : 'badge-danger'; ?>">
                                                    <?php echo htmlspecialchars($reclamation['recevabilite']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge
                                                    <?php
                                                        if ($reclamation['etat_reclamation'] === 'Résolu') echo 'badge-success';
                                                        elseif ($reclamation['etat_reclamation'] === 'En cours') echo 'badge-warning';
                                                        elseif ($reclamation['etat_reclamation'] === 'Litige') echo 'badge-danger';
                                                    ?>
                                                ">
                                                    <?php echo htmlspecialchars($reclamation['etat_reclamation']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($reclamation['nom'] . ' ' . $reclamation['prenom']); ?></td>
                                           
                                            <td>
                                    <?php 
                                    // Vérifie si la date d'accusé de réception est non NULL
                                    if ($reclamation['date_accus_reception'] != NULL) {
                                        echo htmlspecialchars(date('d/m/Y', strtotime($reclamation['date_accus_reception'])));
                                    } else {
                                        echo ''; // Si NULL, on n'affiche rien
                                    }
                                    ?>
                                </td>

                                <td>
                                    <?php 
                                    // Vérifie si la date de réponse est non NULL
                                    if ($reclamation['date_reponse'] != NULL) {
                                        echo htmlspecialchars(date('d/m/Y', strtotime($reclamation['date_reponse'])));
                                    } else {
                                        echo ''; // Si NULL, on n'affiche rien
                                    }
                                    ?>
                                </td>

                                <td>
                                    <?php 
                                    // Vérifie si la date d'accusé de réception et le délai sont non NULL
                                    if ($reclamation['delai_accus_reception'] != NULL && $reclamation['accus_reception_status'] != NULL) {
                                        echo htmlspecialchars($reclamation['delai_accus_reception']);
                                        echo '<br/>';
                                        echo htmlspecialchars($reclamation['accus_reception_status']);
                                    } else {
                                        echo ''; // Si l'un des deux est NULL, on n'affiche rien
                                    }
                                    ?>
                                </td>

                                <td>
                                    <?php 
                                    // Vérifie si la date de réponse et le délai sont non NULL
                                    if ($reclamation['delai_reponse'] != NULL && $reclamation['reponse_status'] != NULL) {
                                        echo htmlspecialchars($reclamation['delai_reponse']);
                                        echo '<br/>';
                                        echo htmlspecialchars($reclamation['reponse_status']);
                                    } else {
                                        echo ''; // Si l'un des deux est NULL, on n'affiche rien
                                    }
                                    ?>
                                </td>

                                           
                                          
                                            <td>
                                                <button type="button" class="btn btn-sm btn-primary view-details" data-id="<?php echo $reclamation['idreclamation']; ?>" title="Voir les détails">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-warning edit-reclamation" data-id="<?php echo $reclamation['idreclamation']; ?>" title="Modifier">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-danger delete-reclamation" data-id="<?php echo $reclamation['idreclamation']; ?>" title="Supprimer">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo ($page - 1); ?><?php echo buildQueryString(); ?>" aria-label="Previous">
                                        <span aria-hidden="true">&laquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?><?php echo buildQueryString(); ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo ($page + 1); ?><?php echo buildQueryString(); ?>" aria-label="Next">
                                        <span aria-hidden="true">&raquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Modal pour afficher les détails de la réclamation -->
<div class="modal fade" id="reclamationDetailsModal" tabindex="-1" role="dialog" aria-labelledby="reclamationDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background-color:#03224c;color:white">
                <h5 class="modal-title" id="reclamationDetailsModalLabel">Détails de la Réclamation</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="reclamationDetailsContent">
                <!-- Les détails seront affichés ici -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal pour modifier une réclamation -->
<div class="modal fade" id="editReclamationModal" tabindex="-1" role="dialog" aria-labelledby="editReclamationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background-color:#03224c;color:white">
                <h5 class="modal-title" id="editReclamationModalLabel">Modifier la Réclamation</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="editReclamationContent">
                <!-- Le formulaire de modification sera chargé ici -->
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
<!-- AdminLTE App -->
<script src="dist/js/adminlte.min.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(document).ready(function() {
    // Initialiser Select2
    $('.select2').select2();

    // Afficher les détails d'une réclamation
    $('.view-details').click(function() {
        const reclamationId = $(this).data('id');
        $.ajax({
            url: 'fetch_reclamation_details.php',
            type: 'GET',
            data: { idreclamation: reclamationId },
            dataType: 'json',
            success: function(data) {
                if (data && data.idreclamation) {
                    let detailsHtml = `
                        <div class="row">
                            <div class="col-md-6">
                                <h5>Informations Générales</h5>
                                <p><strong>ID:</strong> ${data.idreclamation}</p>
                                <p><strong>Date Soumission:</strong> ${data.date_soumission}</p>
                                <p><strong>Type:</strong> ${data.type_reclamation === 'reclamation' ? 'Réclamation' : 'Suggestion'}</p>
                                <p><strong>Recevabilité:</strong> ${data.recevabilite}</p>
                                <p><strong>État:</strong> ${data.etat_reclamation}</p>
                                <p><strong>Date Réclamation:</strong> ${data.date_reclamation}</p>
                                <p><strong>Date Accusé Réception:</strong> ${data.date_accus_reception || 'Non définie'}</p>
                                <p><strong>Date Réponse:</strong> ${data.date_reponse || 'Non définie'}</p>
                            </div>
                            <div class="col-md-6">
                                <h5>Demandeur</h5>
                                <p><strong>Nom:</strong> ${data.nom} ${data.prenom}</p>
                                <p><strong>Email:</strong> ${data.email}</p>
                                <p><strong>Téléphone:</strong> ${data.telephone}</p>
                                <p><strong>Adresse:</strong> ${data.adresse_physique}</p>
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-md-12">
                                <h5>Détails de la Réclamation</h5>
                                <p>${data.details_reclamation}</p>
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-md-6">
                                <h5>Réclamations</h5>
                                ${data.reclamation_accueil_orientation ? '<p>✓ Accueil et orientation à l\'ANAC</p>' : ''}
                                ${data.reclamation_facturation_paiement ? '<p>✓ Facturation et paiement</p>' : ''}
                                ${data.reclamation_publication_documents ? '<p>✓ Publication des documents techniques</p>' : ''}
                                ${data.reclamation_rapports_supervision ? '<p>✓ Rapports de supervision</p>' : ''}
                                ${data.reclamation_delai_traitement ? '<p>✓ Délai de traitement de votre dossier</p>' : ''}
                                ${data.reclamation_titres_aeronautiques ? '<p>✓ Titres aéronautiques délivrés</p>' : ''}
                                ${data.reclamation_interactions_traitement ? '<p>✓ Interactions dans le traitement de votre dossier</p>' : ''}
                                ${data.reclamation_aboutissement_demarche ? '<p>✓ Aboutissement de votre démarche</p>' : ''}
                                ${data.reclamation_autre ? '<p>✓ ' + data.reclamation_autre_texte + '</p>' : ''}
                            </div>
                            <div class="col-md-6">
                                <h5>Démarches</h5>
                                ${data.demarche_autorisations_survol ? '<p>✓ Autorisations de survol/atterrissage</p>' : ''}
                                ${data.demarche_certificat_navigabilite ? '<p>✓ Certificat de navigabilité des aéronefs</p>' : ''}
                                ${data.demarche_licence_exploitation ? '<p>✓ Licence d\'exploitation/Certificat de transporteur aérien</p>' : ''}
                                ${data.demarche_agrement_organismes_entretien ? '<p>✓ Agrément des organismes d\'entretien</p>' : ''}
                                ${data.demarche_specifications_exploitation ? '<p>✓ Spécifications d\'exploitation</p>' : ''}
                                ${data.demarche_homologation_aerodrome ? '<p>✓ Homologation aérodrome/Hélistation</p>' : ''}
                                ${data.demarche_licences_qualifications ? '<p>✓ Licences et qualifications</p>' : ''}
                                ${data.demarche_certificat_aerodrome ? '<p>✓ Certificat d\'aérodrome/Hélistation</p>' : ''}
                                ${data.demarche_agrement_organisme_formation ? '<p>✓ Agrément d\'organisme de formation</p>' : ''}
                                ${data.demarche_acceptation_certification_personnel ? '<p>✓ Acceptation/certification de personnel</p>' : ''}
                                ${data.demarche_certificat_medical ? '<p>✓ Certificat médical</p>' : ''}
                                ${data.demarche_acceptation_equipements ? '<p>✓ Acceptation des équipements</p>' : ''}
                                ${data.demarche_approbation_manuel ? '<p>✓ Approbation/Acceptation de manuel</p>' : ''}
                                ${data.demarche_autorisation_exploitation_drones ? '<p>✓ Autorisation d\'exploitation de drones</p>' : ''}
                                ${data.demarche_immatriculation_aeronefs ? '<p>✓ Immatriculation des aéronefs</p>' : ''}
                                ${data.demarche_activites_formation ? '<p>✓ Activités de formation/sensibilisation</p>' : ''}
                                ${data.demarche_activites_surveillance ? '<p>✓ Activités de surveillance</p>' : ''}
                                ${data.demarche_autre ? '<p>✓ ' + data.demarche_autre_texte + '</p>' : ''}
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-md-6">
                                <h5>Traitement</h5>
                                <p><strong>Non-conformité:</strong> ${data.non_conformite}</p>
                                <p><strong>Description:</strong> ${data.description_non_conformite}</p>
                                <p><strong>Exigence:</strong> ${data.exigence}</p>
                            </div>
                            <div class="col-md-6">
                                <h5>Actions</h5>
                                <p><strong>Activité Corrective:</strong> ${data.activite_corrective}</p>
                                <p><strong>Nouveau Risque:</strong> ${data.nouveau_risque}</p>
                            </div>
                        </div>
                    `;
                    $('#reclamationDetailsContent').html(detailsHtml);
                    $('#reclamationDetailsModal').modal('show');
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Erreur',
                        text: 'Aucune donnée trouvée pour cette réclamation.',
                        confirmButtonColor: '#03224c'
                    });
                }
            },
            error: function(xhr, status, error) {
                Swal.fire({
                    icon: 'error',
                    title: 'Erreur',
                    text: 'Erreur lors du chargement des détails: ' + error,
                    confirmButtonColor: '#03224c'
                });
            }
        });
    });

    // Modifier une réclamation
    $('.edit-reclamation').click(function() {
        const reclamationId = $(this).data('id');
        $.ajax({
            url: 'fetch_reclamation_for_edit.php',
            type: 'GET',
            data: { idreclamation: reclamationId },
            dataType: 'json',
            success: function(data) {
                if (data && data.idreclamation) {
                    let editFormHtml = `
                        <form id="editReclamationForm" method="POST" action="update_reclamation.php">
                            <input type="hidden" name="idreclamation" value="${data.idreclamation}">
                            <!-- Contenu du formulaire -->
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Date Soumission:</label>
                                        <input type="text" readonly name="date_soumission" class="form-control" value="${data.date_soumission}">
                                    </div>
                                    <div class="form-group">
                                        <label>Type:</label>
                                        <select name="type_reclamation" class="form-control" >
                                            <option value="reclamation" ${data.type_reclamation === 'reclamation' ? 'selected' : ''}>Réclamation</option>
                                            <option value="suggestion" ${data.type_reclamation === 'suggestion' ? 'selected' : ''}>Suggestion</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>Recevabilité:</label>
                                        <select name="recevabilite" class="form-control">
                                        <option value="">Choisir</option>
                                            <option value="Oui" ${data.recevabilite === 'Oui' ? 'selected' : ''}>Oui</option>
                                            <option value="Non" ${data.recevabilite === 'Non' ? 'selected' : ''}>Non</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>État:</label>
                                        <select name="etat_reclamation" class="form-control" >
                                        <option value="">Choisir</option>
                                            <option value="Résolu" ${data.etat_reclamation === 'Résolu' ? 'selected' : ''}>Résolu</option>
                                            <option value="En cours" ${data.etat_reclamation === 'En cours' ? 'selected' : ''}>En cours</option>
                                            <option value="Litige" ${data.etat_reclamation === 'Litige' ? 'selected' : ''}>Litige</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>Date Réclamation:</label>
                                        <input type="date" readonly name="date_reclamation" class="form-control" value="${data.date_reclamation}" >
                                    </div>
                                    <div class="form-group">
                                        <label>Date Accusé Réception:</label>
                                        <input type="date" name="date_accus_reception" class="form-control" value="${data.date_accus_reception}">
                                    </div>
                                    <div class="form-group">
                                        <label>Date Réponse:</label>
                                        <input type="date" name="date_reponse" class="form-control" value="${data.date_reponse}">
                                    </div>
                                    <div class="form-group">
                                        <label>Nom du reclamant:</label>
                                        <input type="text" name="nom" class="form-control" value="${data.nom}" >
                                    </div>
                                    <div class="form-group">
                                        <label>Prénom:</label>
                                        <input type="text" name="prenom" class="form-control" value="${data.prenom}">
                                    </div>
                                    <div class="form-group">
                                        <label>Email:</label>
                                        <input type="email" name="email" class="form-control" value="${data.email}">
                                    </div>
                                    <div class="form-group">
                                        <label>Téléphone:</label>
                                        <input type="text" name="telephone" class="form-control" value="${data.telephone}">
                                    </div>
                                    <div class="form-group">
                                        <label>Adresse:</label>
                                        <textarea name="adresse_physique" class="form-control">${data.adresse_physique}</textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Détails reclamation:</label>
                                        <textarea name="details_reclamation" class="form-control" rows="4" >${data.details_reclamation}</textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Pièces Justificatives:</label>
                                        <select name="pieces_justificatives" class="form-control">
                                            <option value="oui" ${data.pieces_justificatives === 'oui' ? 'selected' : ''}>Oui</option>
                                            <option value="non" ${data.pieces_justificatives === 'non' ? 'selected' : ''}>Non</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>Intitulé Pièces:</label>
                                        <textarea name="intitule_pieces" class="form-control">${data.intitule_pieces}</textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <h5>Réclamations</h5>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_accueil_orientation" id="reclamation_accueil_orientation" ${data.reclamation_accueil_orientation ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_accueil_orientation">Accueil et orientation à l'ANAC</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_facturation_paiement" id="reclamation_facturation_paiement" ${data.reclamation_facturation_paiement ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_facturation_paiement">Facturation et paiement</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_publication_documents" id="reclamation_publication_documents" ${data.reclamation_publication_documents ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_publication_documents">Publication des documents techniques</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_rapports_supervision" id="reclamation_rapports_supervision" ${data.reclamation_rapports_supervision ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_rapports_supervision">Rapports de supervision</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_delai_traitement" id="reclamation_delai_traitement" ${data.reclamation_delai_traitement ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_delai_traitement">Délai de traitement de votre dossier</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_titres_aeronautiques" id="reclamation_titres_aeronautiques" ${data.reclamation_titres_aeronautiques ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_titres_aeronautiques">Titres aéronautiques délivrés</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_interactions_traitement" id="reclamation_interactions_traitement" ${data.reclamation_interactions_traitement ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_interactions_traitement">Interactions dans le traitement de votre dossier</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_aboutissement_demarche" id="reclamation_aboutissement_demarche" ${data.reclamation_aboutissement_demarche ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_aboutissement_demarche">Aboutissement de votre démarche</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="reclamation_autre" id="reclamation_autre" ${data.reclamation_autre ? 'checked' : ''}>
                                        <label class="form-check-label" for="reclamation_autre">Autre</label>
                                    </div>
                                    <div class="form-group" id="reclamation_autre_texte_group" style="display: ${data.reclamation_autre ? 'block' : 'none'};">
                                        <label>Préciser:</label>
                                        <textarea name="reclamation_autre_texte" class="form-control">${data.reclamation_autre_texte}</textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <h5>Démarches</h5>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_autorisations_survol" id="demarche_autorisations_survol" ${data.demarche_autorisations_survol ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_autorisations_survol">Autorisations de survol/atterrissage</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_certificat_navigabilite" id="demarche_certificat_navigabilite" ${data.demarche_certificat_navigabilite ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_certificat_navigabilite">Certificat de navigabilité des aéronefs</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_licence_exploitation" id="demarche_licence_exploitation" ${data.demarche_licence_exploitation ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_licence_exploitation">Licence d'exploitation/Certificat de transporteur aérien</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_agrement_organismes_entretien" id="demarche_agrement_organismes_entretien" ${data.demarche_agrement_organismes_entretien ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_agrement_organismes_entretien">Agrément des organismes d'entretien</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_specifications_exploitation" id="demarche_specifications_exploitation" ${data.demarche_specifications_exploitation ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_specifications_exploitation">Spécifications d'exploitation</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_homologation_aerodrome" id="demarche_homologation_aerodrome" ${data.demarche_homologation_aerodrome ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_homologation_aerodrome">Homologation aérodrome/Hélistation</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_licences_qualifications" id="demarche_licences_qualifications" ${data.demarche_licences_qualifications ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_licences_qualifications">Licences et qualifications</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_certificat_aerodrome" id="demarche_certificat_aerodrome" ${data.demarche_certificat_aerodrome ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_certificat_aerodrome">Certificat d'aérodrome/Hélistation</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_agrement_organisme_formation" id="demarche_agrement_organisme_formation" ${data.demarche_agrement_organisme_formation ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_agrement_organisme_formation">Agrément d'organisme de formation</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_acceptation_certification_personnel" id="demarche_acceptation_certification_personnel" ${data.demarche_acceptation_certification_personnel ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_acceptation_certification_personnel">Acceptation/certification de personnel</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_certificat_medical" id="demarche_certificat_medical" ${data.demarche_certificat_medical ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_certificat_medical">Certificat médical</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_acceptation_equipements" id="demarche_acceptation_equipements" ${data.demarche_acceptation_equipements ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_acceptation_equipements">Acceptation des équipements</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_approbation_manuel" id="demarche_approbation_manuel" ${data.demarche_approbation_manuel ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_approbation_manuel">Approbation/Acceptation de manuel</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_autorisation_exploitation_drones" id="demarche_autorisation_exploitation_drones" ${data.demarche_autorisation_exploitation_drones ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_autorisation_exploitation_drones">Autorisation d'exploitation de drones</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_immatriculation_aeronefs" id="demarche_immatriculation_aeronefs" ${data.demarche_immatriculation_aeronefs ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_immatriculation_aeronefs">Immatriculation des aéronefs</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_activites_formation" id="demarche_activites_formation" ${data.demarche_activites_formation ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_activites_formation">Activités de formation/sensibilisation</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_activites_surveillance" id="demarche_activites_surveillance" ${data.demarche_activites_surveillance ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_activites_surveillance">Activités de surveillance</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="demarche_autre" id="demarche_autre" ${data.demarche_autre ? 'checked' : ''}>
                                        <label class="form-check-label" for="demarche_autre">Autre</label>
                                    </div>
                                    <div class="form-group" id="demarche_autre_texte_group" style="display: ${data.demarche_autre ? 'block' : 'none'};">
                                        <label>Préciser:</label>
                                        <textarea name="demarche_autre_texte" class="form-control">${data.demarche_autre_texte}</textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Non-conformité:</label>
                                        <select name="non_conformite" class="form-control">
                                        <option value="">Choisir</option>
                                            <option value="Oui" ${data.non_conformite === 'Oui' ? 'selected' : ''}>Oui</option>
                                            <option value="Non" ${data.non_conformite === 'Non' ? 'selected' : ''}>Non</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>Description de la Non-conformité:</label>
                                        <textarea name="description_non_conformite" class="form-control" rows="3">${data.description_non_conformite}</textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Exigence:</label>
                                        <textarea name="exigence" class="form-control" rows="3">${data.exigence}</textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Activité Corrective:</label>
                                        <textarea name="activite_corrective" class="form-control" rows="3">${data.activite_corrective}</textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Nouveau Risque:</label>
                                        <textarea name="nouveau_risque" class="form-control" rows="3">${data.nouveau_risque}</textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                                <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                            </div>
                        </form>
                    `;
                    $('#editReclamationContent').html(editFormHtml);
                    $('#editReclamationModal').modal('show');

                    // Gestion des champs "Autre"
                    $('input[name="reclamation_autre"]').change(function() {
                        if ($(this).is(':checked')) {
                            $('#reclamation_autre_texte_group').slideDown();
                        } else {
                            $('#reclamation_autre_texte_group').slideUp();
                        }
                    });
                    $('input[name="demarche_autre"]').change(function() {
                        if ($(this).is(':checked')) {
                            $('#demarche_autre_texte_group').slideDown();
                        } else {
                            $('#demarche_autre_texte_group').slideUp();
                        }
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Erreur',
                        text: 'Aucune donnée trouvée pour cette réclamation.',
                        confirmButtonColor: '#03224c'
                    });
                }
            },
            error: function(xhr, status, error) {
                Swal.fire({
                    icon: 'error',
                    title: 'Erreur',
                    text: 'Erreur lors du chargement des données: ' + error,
                    confirmButtonColor: '#03224c'
                });
            }
        });
    });

    // Gestion de la soumission du formulaire de modification
    $(document).on('submit', '#editReclamationForm', function(e) {
        e.preventDefault();
        const formData = $(this).serialize();

        $.ajax({
            url: 'update_reclamation.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Succès',
                        text: response.message,
                        confirmButtonColor: '#03224c',
                        timer: 2000,
                        timerProgressBar: true,
                        willClose: () => {
                            window.location.reload();
                        }
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Erreur',
                        text: response.message,
                        confirmButtonColor: '#03224c'
                    });
                }
            },
            error: function(xhr, status, error) {
                Swal.fire({
                    icon: 'error',
                    title: 'Erreur',
                    text: 'Une erreur est survenue lors de la mise à jour: ' + error,
                    confirmButtonColor: '#03224c'
                });
            }
        });
    });

    // Supprimer une réclamation
    $('.delete-reclamation').click(function() {
        const reclamationId = $(this).data('id');
        Swal.fire({
            title: 'Êtes-vous sûr?',
            text: "Cette action est irréversible! La réclamation sera définitivement supprimée.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Oui, supprimer!',
            cancelButtonText: 'Annuler',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: 'delete_reclamation.php',
                    type: 'POST',
                    data: {
                        idreclamation: reclamationId,
                        confirm: 'yes'
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            Swal.fire({
                                title: 'Supprimé!',
                                text: response.message,
                                icon: 'success',
                                confirmButtonColor: '#03224c'
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                title: 'Erreur!',
                                text: response.message,
                                icon: 'error',
                                confirmButtonColor: '#03224c'
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        Swal.fire({
                            title: 'Erreur!',
                            text: 'Une erreur est survenue lors de la suppression: ' + error,
                            icon: 'error',
                            confirmButtonColor: '#03224c'
                        });
                    }
                });
            }
        });
    });
});
</script>
