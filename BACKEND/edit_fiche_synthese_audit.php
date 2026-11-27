<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

if (isset($_GET['idfichesynthese'])) {
    $idfichesynthese = $_GET['idfichesynthese'];
    
    // Récupérer les données de la fiche
    $sql = "SELECT 
                f.*,
                CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                p.nomag,
                p.prenag
            FROM fiche_synthese_audit_smq f
            LEFT JOIN plan_audit_interne_smq pa ON pa.idplan_audit_interne = f.idplan_audit_interne
            LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
            LEFT JOIN personnel_anac p ON p.numat = f.numat
            WHERE f.idfichesynthese = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idfichesynthese]);
    $fiche = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($fiche) {
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier la Fiche de Synthèse</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .card-form-section {
            border: 2px solid #03224c;
            border-radius: 10px;
            margin-bottom: 2rem;
        }
        .card-form-section .card-header {
            background: linear-gradient(135deg, #03224c, #1e4a8e);
            color: white;
            border-radius: 8px 8px 0 0 !important;
        }
        .count-input {
            font-weight: bold;
            text-align: center;
            font-size: 1.2rem;
        }
        .count-input.pf {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }
        .count-input.pa {
            background-color: #e2e3e5;
            color: #383d41;
            border-color: #d6d8db;
        }
        .count-input.ps {
            background-color: #fff3cd;
            color: #856404;
            border-color: #ffeaa7;
        }
        .count-input.nc {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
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
                            <center><strong><b>MODIFICATION DE LA FICHE DE SYNTHÈSE ID: <?php echo $fiche['idfichesynthese']; ?></b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default card-form-section">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0">Formulaire de modification</h3>
                    <a href="fiche_synthese_audit.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Retour
                    </a>
                </div>
                <div class="card-body">
                    <form method="POST" action="update_fiche_synthese_audit.php">
                        <input type="hidden" name="idfichesynthese" value="<?php echo $fiche['idfichesynthese']; ?>">
                        <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                        <input type="hidden" name="idplan_audit_interne" value="<?php echo $fiche['idplan_audit_interne']; ?>">
                        
                        <!-- Informations de l'audit (lecture seule) -->
                        <div class="form-group">
                            <label>N° Audit:</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($fiche['numero_audit']); ?>" readonly>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Date réalisation audit: <span class="text-danger">*</span></label>
                                    <input type="date" name="date_realisation_audit" class="form-control" 
                                           value="<?php echo htmlspecialchars($fiche['date_realisation_audit']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Heure début: <span class="text-danger">*</span></label>
                                    <input type="time" name="heure_debut_reali_audit" class="form-control" 
                                           value="<?php echo htmlspecialchars($fiche['heure_debut_reali_audit']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Heure fin: <span class="text-danger">*</span></label>
                                    <input type="time" name="heure_fin_reali_audit" class="form-control" 
                                           value="<?php echo htmlspecialchars($fiche['heure_fin_reali_audit']); ?>" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Point(s) fort(s): <span class="text-danger">*</span></label>
                                    <input type="number" name="nbre_pf" class="form-control count-input pf" min="0" 
                                           value="<?php echo htmlspecialchars($fiche['nbre_pf']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Piste(s) d'amélioration: <span class="text-danger">*</span></label>
                                    <input type="number" name="nbre_pa" class="form-control count-input pa" min="0" 
                                           value="<?php echo htmlspecialchars($fiche['nbre_pa']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Point(s) sensible(s): <span class="text-danger">*</span></label>
                                    <input type="number" name="nbre_ps" class="form-control count-input ps" min="0" 
                                           value="<?php echo htmlspecialchars($fiche['nbre_ps']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Non-conformité(s): <span class="text-danger">*</span></label>
                                    <input type="number" name="nbre_nc" class="form-control count-input nc" min="0" 
                                           value="<?php echo htmlspecialchars($fiche['nbre_nc']); ?>" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group text-right mt-4">
                            <a href="fiche_synthese_audit.php" class="btn btn-secondary mr-2">
                                <i class="fas fa-times"></i> Annuler
                            </a>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Enregistrer les modifications
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
</div>

<?php include("pied.php"); ?>

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- SweetAlert2 JS -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

</body>
</html>
<?php
    } else {
        echo '<div class="alert alert-danger">Fiche non trouvée.</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID de fiche non fourni.</div>';
}
?>