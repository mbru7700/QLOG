<?php
//session_start();

?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>QLOG</title>
 <!-- Bootstrap CSS -->
 <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <!-- Bootstrap-select CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-select@1.13.14/dist/css/bootstrap-select.min.css">
    <!-- FontAwesome CSS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">

    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Tell the browser to be responsive to screen width -->

    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
    <!-- Ionicons -->
    <!--  <link rel="stylesheet" href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css"> -->
    <!-- Tempusdominus Bbootstrap 4 -->
    <link rel="stylesheet" href="plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css">
    <!-- iCheck -->
    <link rel="stylesheet" href="plugins/icheck-bootstrap/icheck-bootstrap.min.css">
    <!-- JQVMap -->
    <link rel="stylesheet" href="plugins/jqvmap/jqvmap.min.css">
    <!-- Theme style -->
    <link rel="stylesheet" href="dist/css/adminlte.min.css">
    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="plugins/overlayScrollbars/css/OverlayScrollbars.min.css">
    <!-- Daterange picker -->
    <link rel="stylesheet" href="plugins/daterangepicker/daterangepicker.css">
    <!-- summernote -->
    <link rel="stylesheet" href="plugins/summernote/summernote-bs4.css">

    <!-- daterange picker -->
    <link rel="stylesheet" href="plugins/daterangepicker/daterangepicker.css">
    <!-- iCheck for checkboxes and radio inputs -->
    <link rel="stylesheet" href="plugins/icheck-bootstrap/icheck-bootstrap.min.css">
    <!-- Bootstrap Color Picker -->
    <link rel="stylesheet" href="plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css">
    <!-- Tempusdominus Bbootstrap 4 -->
    <link rel="stylesheet" href="plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css">
    <!-- Select2 -->
    <link rel="stylesheet" href="plugins/select2/css/select2.min.css">
    <link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
    <!-- Bootstrap4 Duallistbox -->
    <link rel="stylesheet" href="plugins/bootstrap4-duallistbox/bootstrap-duallistbox.min.css">
    <!-- Theme style -->
    <link rel="stylesheet" href="dist/css/adminlte.min.css">
    <!-- Google Font: Source Sans Pro -->
    <!-- <link href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700" rel="stylesheet"> -->

    <!-- DataTables -->
    <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
</head>

<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">

        <!-- Navbar -->
        <nav class="main-header navbar navbar-expand navbar-white navbar-light">
            <!-- Left navbar links -->

            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
                </li>
                <li class="nav-item d-none d-sm-inline-block">

                    <FONT style="color:#03224c;font-weight:bold" face="Candara" FONT size="5">Logiciel de Gestion de la Qualité </font>

                </li>

            </ul>
    
            &nbsp &nbsp&nbsp

            <!-- entete,FENETRE MODIFICATION MOT DE PASSE -->
<!-- 
            <button title="Changer votre mot de passe" type="button" name="majpwd" id="majpwd" data-toggle="modal"
                data-target="#add_data_Modal_mdp_forget" style="background-color:red;color:white">
                <span class="glyphicon glyphicon-log-in"></span> Change Password</span>

            </button></a>
            </li> -->


            <!-- <button title="Changer votre mot de passe" type="button" name="majpwd" id="majpwd" data-toggle="modal"
                data-target="#add_data_Modal_mdp_forget" style="background-color:red;color:white">Changer Mot de
                Passe </button></a></li> -->




                
             
            <img src="login-form/images/Logo-ANAC-CERTIFICATION.png" alt="ANAC Logo" style="margin-left: 300px;">


            <!-- on AFFICHE LE nom de la compagni =demandeur auquel le demandeur appartient USER CONNECTER -->
            <ul class="navbar-nav ml-auto">
                &nbsp &nbsp&nbsp &nbsp&nbsp &nbsp&nbsp &nbsp<FONT face="Candara" FONT size="5"
                    style="color:#03224c;font-weight:bold">
                    
                    <?php                                                 
                          
                          $date = date("d-m-Y");
                          $heure = date("H:i");
                          //Print("Nous sommes le $date et il est $heure");
                          
                          
                          
                          
                          //Voici les deux tableaux des jours et des mois traduits en français
                              $nom_jour_fr = array("Dimanche", "Lundi", "Mardi", "Mercredi", "Jeudi", "Vendredi", "Samedi");

                              $mois_fr = Array("", "Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Aout", 
                                  "Septembre", "Octobre", "Novembre", "Decembre");
                              
                              // on extrait la date du jour
                          list($nom_jour, $jour, $mois, $annee) = explode('/', date("w/d/n/Y"));
                              
                                                    echo $nom_jour_fr[$nom_jour].' '.$jour.' '.$mois_fr[$mois].' '.$annee;      Print("    |          $heure");
                          
                  
                          ?>


                </font>

                <li class="nav-item">
                    <a class="nav-link" data-widget="control-sidebar" data-slide="true" href="#" role="button">
                        <i class="fas fa-th-large"></i>
                    </a>
                </li>
            </ul>
        </nav>

        <!-- /.navbar -->
        <!-- Main Sidebar Container -->
        <aside class="main-sidebar sidebar-dark-primary elevation-4" style="background-color:#03224c;color:white">
            <!-- Brand Logo -->
            <a href="dashboard.php" class="brand-link">
                <img src="login-form/images/REINE_Logo-ANAC1009.jpg" alt="AdminLTE Logo"
                    class="brand-image img-circle elevation-3" style="opacity: .8">
                <span class="brand-text font-weight-light">
                    <FONT face="Candara" FONT size="6" style="color:WHITE;font-weight:bold">
                        <i>QLOG</i>
                    </font><BR/>
                    <CENTER title="Agence Nationale de l'Aviation Civile du Gabon">&copy; ANAC-GABON </CENTER>
                </span>
            </a>

            <!-- Sidebar -->
            <div class="sidebar">

                <!-- on AFFICHE LE NOM+PRENOM DE USER CONNECTER -->
                <div class="user-panel mt-3 pb-3 mb-3 d-flex">
                    <div class="image">
                        <img src="login-form/images/avatar.png" class="img-circle elevation-2" alt="User Image">
                    </div>
                    <div class="info">
                        <a title="<?php echo "$userPrenom $userName"; ?> " href="dashboard.php" class="d-block">

                            <FONT face="Candara" FONT size="3" style="color:yellow;font-weight:bold">

                                
                                <?php echo "$userPrenom $userName"; ?>

                            </font>
                        </a>
                    </div>
                </div>




