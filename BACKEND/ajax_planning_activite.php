<?php
/**
 * ajax_planning_activite.php
 * Endpoint AJAX du module Planning des Activités SMQ.
 *
 * Actions :
 *   GET  get_agenda    -> planning d'un processus/service pour une année
 *   GET  get_planning  -> une ligne de planning (par id)
 *   POST save_planif   -> enregistre les cases cochées (Admin only)
 *   POST add_activite  -> ajoute une activité au référentiel (Admin only)
 *   POST set_date      -> pilote : date prévue + statut + date réalisation
 *
 * Sécurité OWASP :
 *   A01 : session vérifiée ; save_planif/add_activite réservés Admin ;
 *         set_date limité à la portée du profil.
 *   A03 : PDO préparé, paramètres bindés, aucune concaténation de saisie.
 *   CSRF : token vérifié sur toutes les actions POST.
 *   Sortie JSON stricte + X-Content-Type-Options.
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out($a){ echo json_encode($a); exit; }

if (!isset($_SESSION['numat']) || empty($_SESSION['numat'])) {
    out(['success'=>false,'message'=>'Session expirée.']);
}

$userProfile = $_SESSION['profil']    ?? '';
$codeserv    = $_SESSION['codeserv']  ?? '';
$codedirec   = $_SESSION['codedirec'] ?? '';
$numat       = $_SESSION['numat']     ?? '';
$isAdmin      = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');
$isPowerUser  = ($userProfile === 'Utilisateur_Power');

$action = $_REQUEST['action'] ?? '';

// Vérif CSRF pour les POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        out(['success'=>false,'message'=>'Jeton CSRF invalide.']);
    }
}

// Semaine -> mois (identique au PHP principal)
function semaineToMois($s){
    $b=[1=>[1,4],2=>[5,8],3=>[9,13],4=>[14,17],5=>[18,22],6=>[23,26],7=>[27,30],8=>[31,35],9=>[36,39],10=>[40,43],11=>[44,48],12=>[49,52]];
    foreach($b as $m=>$x){ if($s>=$x[0]&&$s<=$x[1]) return $m; } return 12;
}

// Vérifie que le user a le droit sur ce processus/service (portée profil)
function verifPortee($pdo,$type,$cible,$isAdmin,$isConsultant,$isPowerUser,$codeserv,$codedirec){
    // Admin / codeserv=8 : accès total.
    if ($isAdmin) return true;
    // Consultant (directeur) : sa direction. PowerUser (pilote) : son service.
    if ($type==='processus'){
        $st=$pdo->prepare("SELECT p.codeserv, s.codedirec FROM processus_smq p LEFT JOIN service_anac s ON s.codeserv=p.codeserv WHERE p.idprocessus=?");
        $st->execute([$cible]); $r=$st->fetch(PDO::FETCH_ASSOC);
        if(!$r) return false;
        if($isConsultant) return ($r['codedirec']==$codedirec);
        if($isPowerUser)  return ($r['codeserv']==$codeserv);
    } else {
        $st=$pdo->prepare("SELECT codedirec FROM service_anac WHERE codeserv=?");
        $st->execute([$cible]); $r=$st->fetch(PDO::FETCH_ASSOC);
        if(!$r) return false;
        if($isConsultant) return ($r['codedirec']==$codedirec);
        if($isPowerUser)  return ($cible==$codeserv);
    }
    return false;
}

try {
    // ─────────────────────────────────────────────────────────
    // get_echues : activités échues (date prévue dépassée, non réalisées)
    // Réservé Admin / codeserv=8 (OWASP A01 - Access Control).
    if ($action === 'get_echues') {
        if (!$isAdmin) out(['success'=>false,'message'=>'Accès réservé aux administrateurs.']);
        $an=(int)($_GET['annee'] ?? date('Y'));
        $sql="SELECT pa.idplanning, pa.idactivite, pa.semaine, pa.date_prevue,
                     DATE_FORMAT(pa.date_prevue,'%d/%m/%Y') AS date_prevue_fmt,
                     DATEDIFF(CURDATE(), pa.date_prevue) AS retard_jours,
                     a.libelle AS activite,
                     pa.type_planif, p.codeprocessus, p.nomprocessus, s.libserv
              FROM planning_activite_smq pa
              JOIN activite_smq a ON a.idactivite=pa.idactivite
              LEFT JOIN processus_smq p ON p.idprocessus=pa.idprocessus
              LEFT JOIN service_anac s ON s.codeserv=pa.codeserv
              WHERE pa.annee=? AND pa.statut='Planifié'
                AND pa.date_prevue IS NOT NULL AND pa.date_prevue!='0000-00-00'
                AND pa.date_prevue < CURDATE()
              ORDER BY pa.date_prevue ASC";
        $st=$pdo->prepare($sql); $st->execute([$an]);
        $rows=$st->fetchAll(PDO::FETCH_ASSOC);
        $data=[];
        foreach($rows as $r){
            $data[]=[
                'idplanning'=>(int)$r['idplanning'],
                'idactivite'=>(int)$r['idactivite'],
                'semaine'=>(int)$r['semaine'],
                'activite'=>$r['activite'],
                'titre'=> $r['type_planif']==='processus'
                    ? (($r['codeprocessus']?$r['codeprocessus'].' - ':'').$r['nomprocessus'])
                    : $r['libserv'],
                'date_prevue_fmt'=>$r['date_prevue_fmt'],
                'retard_jours'=>(int)$r['retard_jours'],
            ];
        }
        out(['success'=>true,'data'=>$data]);
    }

    // ─────────────────────────────────────────────────────────
    // get_full_agenda : tout l'agenda de l'année (tous processus + services
    // ayant au moins une activité planifiée), groupé pour affichage/impression.
    if ($action === 'get_full_agenda') {
        $an = (int)($_GET['annee'] ?? date('Y'));
        // Restriction profil
        // FILTRAGE PAR PROFIL (comme le PAC) :
        //  - Admin / codeserv=8 : voit TOUTES les activités
        //  - Consultant (directeur) : voit les activités de sa direction (codedirec)
        //  - PowerUser (pilote) : voit uniquement les activités de son service (codeserv)
        $whereProf=''; $params=[':an'=>$an];
        if ($isConsultant) {
            $whereProf = " AND ((pa.type_planif='processus' AND pa.idprocessus IN
                              (SELECT p2.idprocessus FROM processus_smq p2 JOIN service_anac s2 ON s2.codeserv=p2.codeserv WHERE s2.codedirec=:cd))
                            OR (pa.type_planif='service' AND pa.codeserv IN
                              (SELECT codeserv FROM service_anac WHERE codedirec=:cd2)))";
            $params[':cd']=$codedirec; $params[':cd2']=$codedirec;
        } elseif ($isPowerUser) {
            $whereProf = " AND ((pa.type_planif='processus' AND pa.idprocessus IN
                              (SELECT idprocessus FROM processus_smq WHERE codeserv=:cs))
                            OR (pa.type_planif='service' AND pa.codeserv=:cs2))";
            $params[':cs']=$codeserv; $params[':cs2']=$codeserv;
        } elseif (!$isAdmin) {
            // Autre profil sans droit : aucune donnée
            $whereProf = " AND 1=0";
        }
        $sql = "SELECT pa.type_planif, pa.idprocessus, pa.codeserv, pa.idactivite,
                       pa.semaine, pa.statut, pa.date_prevue, pa.date_realisation, pa.idplanning,
                       pa.report_vers_semaine, pa.report_vers_mois, pa.date_report,
                       a.libelle AS activite,
                       p.codeprocessus, p.nomprocessus,
                       s.libserv, s.abrevserv
                FROM planning_activite_smq pa
                JOIN activite_smq a ON a.idactivite=pa.idactivite
                LEFT JOIN processus_smq p ON p.idprocessus=pa.idprocessus
                LEFT JOIN service_anac s ON s.codeserv=pa.codeserv
                WHERE pa.annee=:an $whereProf
                ORDER BY pa.type_planif, p.codeprocessus, s.libserv, a.idactivite, pa.semaine";
        $st=$pdo->prepare($sql); $st->execute($params);
        $rows=$st->fetchAll(PDO::FETCH_ASSOC);

        // Grouper par cible
        $groupes=[];
        foreach($rows as $r){
            $key = $r['type_planif']==='processus' ? ('P'.$r['idprocessus']) : ('S'.$r['codeserv']);
            if(!isset($groupes[$key])){
                $groupes[$key]=[
                    'type'=>$r['type_planif'],
                    'titre'=>$r['type_planif']==='processus'
                        ? (($r['codeprocessus']?$r['codeprocessus'].' - ':'').$r['nomprocessus'])
                        : $r['libserv'],
                    'activites'=>[]
                ];
            }
            $ida=$r['idactivite'];
            if(!isset($groupes[$key]['activites'][$ida])){
                $groupes[$key]['activites'][$ida]=['libelle'=>$r['activite'],'semaines'=>[]];
            }
            $groupes[$key]['activites'][$ida]['semaines'][(int)$r['semaine']]=[
                'statut'=>$r['statut'],
                'date_prevue'=>($r['date_prevue'] && $r['date_prevue']!='0000-00-00')?date('d/m/Y',strtotime($r['date_prevue'])):null,
                'idplanning'=>(int)$r['idplanning'],
                'report_sem'=>$r['report_vers_semaine']?(int)$r['report_vers_semaine']:null,
                'date_report'=>$r['date_report'] ?? null,
            ];
        }
        // Réindexer proprement
        $out=[];
        foreach($groupes as $g){
            $acts=[];
            foreach($g['activites'] as $ida=>$av){ $acts[]=['idactivite'=>$ida,'libelle'=>$av['libelle'],'semaines'=>$av['semaines']]; }
            $out[]=['type'=>$g['type'],'titre'=>$g['titre'],'activites'=>$acts];
        }
        out(['success'=>true,'annee'=>$an,'groupes'=>$out]);
    }

    // ─────────────────────────────────────────────────────────
    if ($action === 'get_agenda') {
        $type  = ($_GET['type']==='service') ? 'service' : 'processus';
        $cible = (int)($_GET['cible'] ?? 0);
        $an    = (int)($_GET['annee'] ?? date('Y'));
        if ($cible<=0) out(['success'=>false,'message'=>'Cible invalide.']);

        if ($type==='processus') {
            $st=$pdo->prepare("SELECT idplanning, idactivite, semaine, mois, statut, date_prevue, date_realisation
                               FROM planning_activite_smq
                               WHERE type_planif='processus' AND idprocessus=? AND annee=?");
            $st->execute([$cible,$an]);
            $tr=$pdo->prepare("SELECT codeprocessus, nomprocessus FROM processus_smq WHERE idprocessus=?");
            $tr->execute([$cible]); $info=$tr->fetch(PDO::FETCH_ASSOC);
            $titre = 'Processus '.($info['codeprocessus']??'').' - '.($info['nomprocessus']??'').' ('.$an.')';
        } else {
            $st=$pdo->prepare("SELECT idplanning, idactivite, semaine, mois, statut, date_prevue, date_realisation
                               FROM planning_activite_smq
                               WHERE type_planif='service' AND codeserv=? AND annee=?");
            $st->execute([$cible,$an]);
            $tr=$pdo->prepare("SELECT libserv FROM service_anac WHERE codeserv=?");
            $tr->execute([$cible]); $info=$tr->fetch(PDO::FETCH_ASSOC);
            $titre = 'Service '.($info['libserv']??'').' ('.$an.')';
        }
        $rows=$st->fetchAll(PDO::FETCH_ASSOC);
        $data=[];
        foreach($rows as $r){
            $data[$r['idactivite']][$r['semaine']] = [
                'idplanning'=>(int)$r['idplanning'],
                'statut'=>$r['statut'],
                'mois'=>(int)$r['mois'],
                'date_prevue'=>($r['date_prevue'] && $r['date_prevue']!='0000-00-00') ? date('d/m/Y',strtotime($r['date_prevue'])) : null,
                'date_realisation'=>($r['date_realisation'] && $r['date_realisation']!='0000-00-00') ? date('d/m/Y',strtotime($r['date_realisation'])) : null,
            ];
        }
        out(['success'=>true,'titre'=>$titre,'data'=>$data]);
    }

    // ─────────────────────────────────────────────────────────
    if ($action === 'get_planning') {
        $id=(int)($_GET['id'] ?? 0);
        $st=$pdo->prepare("SELECT idplanning, statut, date_prevue, date_realisation, motif, preuve_livrable, report_vers_semaine, report_vers_mois, date_report FROM planning_activite_smq WHERE idplanning=?");
        $st->execute([$id]); $r=$st->fetch(PDO::FETCH_ASSOC);
        if(!$r) out(['success'=>false,'message'=>'Introuvable.']);
        out(['success'=>true,'data'=>[
            'statut'=>$r['statut'],
            'date_prevue'=>($r['date_prevue'] && $r['date_prevue']!='0000-00-00')?$r['date_prevue']:'',
            'date_realisation'=>($r['date_realisation'] && $r['date_realisation']!='0000-00-00')?$r['date_realisation']:'',
            'motif'=>$r['motif'] ?? '',
            'preuve_livrable'=>$r['preuve_livrable'] ?? '',
            'report_vers_semaine'=>$r['report_vers_semaine'],
            'report_vers_mois'=>$r['report_vers_mois'],
            'date_report'=>$r['date_report'] ?? '',
        ]]);
    }

    // ─────────────────────────────────────────────────────────
    // save_planif_multi : mode APPEND (n'efface PAS les autres activités
    // de la cible). Utilisé par le nouveau formulaire multi-lignes.
    if ($action === 'save_planif_multi') {
        if (!$isAdmin) out(['success'=>false,'message'=>'Seule la Cellule Qualité (Admin) peut planifier.']);
        $type  = ($_POST['type']==='service') ? 'service' : 'processus';
        $cible = (int)($_POST['cible'] ?? 0);
        $an    = (int)($_POST['annee'] ?? 0);
        $items = json_decode($_POST['items'] ?? '[]', true);
        if ($cible<=0 || $an<2000 || !is_array($items)) out(['success'=>false,'message'=>'Paramètres invalides.']);
        if (!verifPortee($pdo,$type,$cible,$isAdmin,$isConsultant,$isPowerUser,$codeserv,$codedirec))
            out(['success'=>false,'message'=>'Accès refusé sur cette cible.']);

        $now = date('d-m-Y H:i:s');
        $pdo->beginTransaction();

        // Activités concernées par cette soumission (pour ne toucher que celles-ci)
        $actsTouchees = [];
        $submitted = [];
        foreach($items as $it){
            $ida=(int)($it['idactivite']??0); $sem=(int)($it['semaine']??0);
            if($ida<=0||$sem<1||$sem>52) continue;
            $actsTouchees[$ida]=true;
            $submitted[$ida.'_'.$sem]=true;
            $mois=semaineToMois($sem);
            if($type==='processus'){
                $ins=$pdo->prepare("INSERT INTO planning_activite_smq
                    (type_planif,idprocessus,codeserv,annee,idactivite,semaine,mois,statut,numat,datesaizi)
                    VALUES ('processus',?,NULL,?,?,?,?, 'Planifié', ?, ?)
                    ON DUPLICATE KEY UPDATE mois=VALUES(mois)");
                $ins->execute([$cible,$an,$ida,$sem,$mois,$numat,$now]);
            } else {
                $ins=$pdo->prepare("INSERT INTO planning_activite_smq
                    (type_planif,idprocessus,codeserv,annee,idactivite,semaine,mois,statut,numat,datesaizi)
                    VALUES ('service',NULL,?,?,?,?,?, 'Planifié', ?, ?)
                    ON DUPLICATE KEY UPDATE mois=VALUES(mois)");
                $ins->execute([$cible,$an,$ida,$sem,$mois,$numat,$now]);
            }
        }

        // Pour chaque activité touchée, supprimer les semaines décochées (statut Planifié uniquement)
        foreach(array_keys($actsTouchees) as $ida){
            if($type==='processus'){
                $ex=$pdo->prepare("SELECT idplanning,semaine FROM planning_activite_smq
                                   WHERE type_planif='processus' AND idprocessus=? AND annee=? AND idactivite=? AND statut='Planifié'");
                $ex->execute([$cible,$an,$ida]);
            } else {
                $ex=$pdo->prepare("SELECT idplanning,semaine FROM planning_activite_smq
                                   WHERE type_planif='service' AND codeserv=? AND annee=? AND idactivite=? AND statut='Planifié'");
                $ex->execute([$cible,$an,$ida]);
            }
            $del=$pdo->prepare("DELETE FROM planning_activite_smq WHERE idplanning=?");
            foreach($ex->fetchAll(PDO::FETCH_ASSOC) as $row){
                if(!isset($submitted[$ida.'_'.$row['semaine']])) $del->execute([$row['idplanning']]);
            }
        }

        $pdo->commit();
        out(['success'=>true,'message'=>count($submitted).' semaine(s) planifiée(s).']);
    }

    // ─────────────────────────────────────────────────────────
    if ($action === 'save_planif') {
        if (!$isAdmin) out(['success'=>false,'message'=>'Seule la Cellule Qualité (Admin) peut planifier.']);
        $type  = ($_POST['type']==='service') ? 'service' : 'processus';
        $cible = (int)($_POST['cible'] ?? 0);
        $an    = (int)($_POST['annee'] ?? 0);
        $items = json_decode($_POST['items'] ?? '[]', true);
        if ($cible<=0 || $an<2000 || !is_array($items)) out(['success'=>false,'message'=>'Paramètres invalides.']);

        // Portée
        if (!verifPortee($pdo,$type,$cible,$isAdmin,$isConsultant,$isPowerUser,$codeserv,$codedirec))
            out(['success'=>false,'message'=>'Accès refusé sur cette cible.']);

        $now = date('d-m-Y H:i:s');
        $pdo->beginTransaction();

        // Semaines soumises (set), pour supprimer celles décochées non réalisées
        $submitted = [];
        foreach($items as $it){
            $ida=(int)($it['idactivite']??0); $sem=(int)($it['semaine']??0);
            if($ida<=0||$sem<1||$sem>52) continue;
            $submitted[$ida.'_'.$sem]=true;
            $mois=semaineToMois($sem);
            // INSERT IGNORE (unique key) : ne recrée pas si existe déjà
            if($type==='processus'){
                $ins=$pdo->prepare("INSERT INTO planning_activite_smq
                    (type_planif,idprocessus,codeserv,annee,idactivite,semaine,mois,statut,numat,datesaizi)
                    VALUES ('processus',?,NULL,?,?,?,?, 'Planifié', ?, ?)
                    ON DUPLICATE KEY UPDATE mois=VALUES(mois)");
                $ins->execute([$cible,$an,$ida,$sem,$mois,$numat,$now]);
            } else {
                $ins=$pdo->prepare("INSERT INTO planning_activite_smq
                    (type_planif,idprocessus,codeserv,annee,idactivite,semaine,mois,statut,numat,datesaizi)
                    VALUES ('service',NULL,?,?,?,?,?, 'Planifié', ?, ?)
                    ON DUPLICATE KEY UPDATE mois=VALUES(mois)");
                $ins->execute([$cible,$an,$ida,$sem,$mois,$numat,$now]);
            }
        }

        // Supprimer les planifs décochées (uniquement statut Planifié, jamais les Réalisées)
        if($type==='processus'){
            $ex=$pdo->prepare("SELECT idplanning,idactivite,semaine FROM planning_activite_smq
                               WHERE type_planif='processus' AND idprocessus=? AND annee=? AND statut='Planifié'");
            $ex->execute([$cible,$an]);
        } else {
            $ex=$pdo->prepare("SELECT idplanning,idactivite,semaine FROM planning_activite_smq
                               WHERE type_planif='service' AND codeserv=? AND annee=? AND statut='Planifié'");
            $ex->execute([$cible,$an]);
        }
        $del=$pdo->prepare("DELETE FROM planning_activite_smq WHERE idplanning=?");
        foreach($ex->fetchAll(PDO::FETCH_ASSOC) as $row){
            $key=$row['idactivite'].'_'.$row['semaine'];
            if(!isset($submitted[$key])) $del->execute([$row['idplanning']]);
        }

        $pdo->commit();
        out(['success'=>true,'message'=>count($submitted).' activité(s)/semaine(s) planifiée(s).']);
    }

    // ─────────────────────────────────────────────────────────
    if ($action === 'add_activite') {
        if (!$isAdmin) out(['success'=>false,'message'=>'Réservé à la Cellule Qualité.']);
        $lib=trim($_POST['libelle'] ?? '');
        $code=trim($_POST['code'] ?? '');
        if($lib==='' || mb_strlen($lib)>255) out(['success'=>false,'message'=>'Libellé invalide.']);
        // existe déjà ?
        $c=$pdo->prepare("SELECT idactivite FROM activite_smq WHERE libelle=?");
        $c->execute([$lib]);
        if($c->fetch()) out(['success'=>false,'message'=>'Cette activité existe déjà.']);
        $ins=$pdo->prepare("INSERT INTO activite_smq (libelle,code_activite,actif,numat,datesaizi) VALUES (?,?,1,?,?)");
        $ins->execute([$lib, ($code!==''?$code:null), $numat, date('d-m-Y H:i:s')]);
        out(['success'=>true,'idactivite'=>(int)$pdo->lastInsertId()]);
    }

    // ─────────────────────────────────────────────────────────
    if ($action === 'set_date') {
        $id=(int)($_POST['id'] ?? 0);
        $datePrevue=$_POST['date_prevue'] ?? '';
        $statutIn=$_POST['statut'] ?? 'Planifié';
        $statut = in_array($statutIn,['Planifié','Réalisé','Annulé','Suspendu','Reporté'],true) ? $statutIn : 'Planifié';
        $dateReal=$_POST['date_realisation'] ?? '';
        $motif=trim($_POST['motif'] ?? '');
        $preuve=trim($_POST['preuve'] ?? '');
        if(mb_strlen($preuve)>500) out(['success'=>false,'message'=>'Lien de preuve trop long (500 max).']);

        // Récupérer la planif + vérifier portée
        $st=$pdo->prepare("SELECT type_planif,idprocessus,codeserv,semaine,annee,statut AS statut_actuel,date_prevue AS dp_actuelle FROM planning_activite_smq WHERE idplanning=?");
        $st->execute([$id]); $pl=$st->fetch(PDO::FETCH_ASSOC);
        if(!$pl) out(['success'=>false,'message'=>'Planification introuvable.']);
        $cible = $pl['type_planif']==='processus' ? $pl['idprocessus'] : $pl['codeserv'];
        if (!verifPortee($pdo,$pl['type_planif'],$cible,$isAdmin,$isConsultant,$isPowerUser,$codeserv,$codedirec))
            out(['success'=>false,'message'=>'Accès refusé.']);

        // OWASP A01 : une activité déjà Réalisée n'est plus modifiable (sauf Admin)
        if ($pl['statut_actuel']==='Réalisé' && !$isAdmin) {
            out(['success'=>false,'message'=>'Activité déjà réalisée : modification réservée à l\'administrateur.']);
        }
        // Une activité Reportée est en lecture seule (trace historique) - non modifiable
        if ($pl['statut_actuel']==='Reporté') {
            out(['success'=>false,'message'=>'Activité reportée : consultation uniquement, non modifiable.']);
        }
        // Statuts Annulé / Suspendu réservés à l'Admin
        if (in_array($statut,['Annulé','Suspendu'],true) && !$isAdmin) {
            out(['success'=>false,'message'=>'Les statuts Annulé et Suspendu sont réservés à l\'administrateur.']);
        }
        // OWASP A01 : un pilote (non admin) ne peut pas modifier une date prévue déjà passée
        if (!$isAdmin) {
            $dpAct=$pl['dp_actuelle'];
            if ($dpAct && $dpAct!=='0000-00-00' && strtotime($dpAct) < strtotime(date('Y-m-d'))) {
                out(['success'=>false,'message'=>'La date prévue est dépassée : seul un administrateur peut la modifier.']);
            }
        }

        // Valider format date prévue UNIQUEMENT si fournie
        // (Annulé/Suspendu peuvent être posés sans date).
        $aDate = ($datePrevue !== '' && $datePrevue !== '0000-00-00');
        if ($aDate) {
            if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$datePrevue)) out(['success'=>false,'message'=>'Date prévue invalide.']);
            // Vérifier que la date est dans la semaine planifiée
            $sem=(int)$pl['semaine']; $an=(int)$pl['annee'];
            $dt=new DateTime($datePrevue);
            if((int)$dt->format('W')!==$sem || (int)$dt->format('o')!==$an){
                out(['success'=>false,'message'=>'La date doit être dans la semaine S'.str_pad($sem,2,'0',STR_PAD_LEFT).' de '.$an.'.']);
            }
        }
        // Réalisé exige une date prévue
        if ($statut==='Réalisé' && !$aDate) out(['success'=>false,'message'=>'Une date prévue est requise pour marquer Réalisé.']);
        $dpVal = $aDate ? $datePrevue : null;

        if($statut==='Réalisé'){
            if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$dateReal)) out(['success'=>false,'message'=>'Date effective de réalisation invalide.']);
            $up=$pdo->prepare("UPDATE planning_activite_smq SET date_prevue=?, statut='Réalisé', date_realisation=?, preuve_livrable=?, motif=NULL WHERE idplanning=?");
            $up->execute([$dpVal,$dateReal,($preuve!==''?$preuve:null),$id]);
        } elseif($statut==='Annulé' || $statut==='Suspendu'){
            if($motif===''||mb_strlen($motif)>255) out(['success'=>false,'message'=>'Motif requis (255 caractères max).']);
            // Annuler/Suspendre librement, avec ou sans date prévue
            $up=$pdo->prepare("UPDATE planning_activite_smq SET date_prevue=?, statut=?, motif=?, date_realisation=NULL WHERE idplanning=?");
            $up->execute([$dpVal,$statut,$motif,$id]);
        } else {
            if(!$aDate) out(['success'=>false,'message'=>'Une date prévue est requise pour le statut Planifié.']);
            $up=$pdo->prepare("UPDATE planning_activite_smq SET date_prevue=?, statut='Planifié', date_realisation=NULL, motif=NULL, alerte_envoyee=0 WHERE idplanning=?");
            $up->execute([$dpVal,$id]);
        }
        out(['success'=>true]);
    }

    // ─────────────────────────────────────────────────────────
    // decaler_semaine : déplace une activité vers une autre semaine (ADMIN uniquement)
    // L'ancienne ligne est supprimée au profit de la nouvelle semaine.
    if ($action === 'decaler_semaine') {
        if (!$isAdmin) out(['success'=>false,'message'=>'Décalage réservé à l\'administrateur.']);
        $id=(int)($_POST['id'] ?? 0);
        $nouvelleSem=(int)($_POST['nouvelle_semaine'] ?? 0);
        if($nouvelleSem<1 || $nouvelleSem>52) out(['success'=>false,'message'=>'Semaine invalide.']);

        $st=$pdo->prepare("SELECT type_planif,idprocessus,codeserv,annee,idactivite,semaine FROM planning_activite_smq WHERE idplanning=?");
        $st->execute([$id]); $pl=$st->fetch(PDO::FETCH_ASSOC);
        if(!$pl) out(['success'=>false,'message'=>'Planification introuvable.']);
        if($nouvelleSem===(int)$pl['semaine']) out(['success'=>false,'message'=>'Même semaine.']);

        $nouveauMois=semaineToMois($nouvelleSem);
        $pdo->beginTransaction();
        // Vérifier collision (même activité déjà planifiée sur la nouvelle semaine)
        if($pl['type_planif']==='processus'){
            $chk=$pdo->prepare("SELECT idplanning FROM planning_activite_smq WHERE type_planif='processus' AND idprocessus=? AND annee=? AND idactivite=? AND semaine=?");
            $chk->execute([$pl['idprocessus'],$pl['annee'],$pl['idactivite'],$nouvelleSem]);
        } else {
            $chk=$pdo->prepare("SELECT idplanning FROM planning_activite_smq WHERE type_planif='service' AND codeserv=? AND annee=? AND idactivite=? AND semaine=?");
            $chk->execute([$pl['codeserv'],$pl['annee'],$pl['idactivite'],$nouvelleSem]);
        }
        if($chk->fetch()){ $pdo->rollBack(); out(['success'=>false,'message'=>'Cette activité est déjà planifiée sur la semaine cible.']); }

        $now=date('d-m-Y H:i:s');
        // 1) Ancienne semaine CONSERVÉE avec statut 'Reporté' (traçabilité)
        $up=$pdo->prepare("UPDATE planning_activite_smq
                           SET statut='Reporté', report_vers_semaine=?, report_vers_mois=?, date_report=?
                           WHERE idplanning=?");
        $up->execute([$nouvelleSem,$nouveauMois,$now,$id]);
        // 2) Nouvelle ligne Planifié sur la semaine cible
        $ins=$pdo->prepare("INSERT INTO planning_activite_smq
            (type_planif,idprocessus,codeserv,annee,idactivite,semaine,mois,statut,numat,datesaizi)
            VALUES (?,?,?,?,?,?,?, 'Planifié', ?, ?)");
        $ins->execute([$pl['type_planif'],$pl['idprocessus'],$pl['codeserv'],$pl['annee'],$pl['idactivite'],$nouvelleSem,$nouveauMois,$numat,$now]);
        $pdo->commit();
        out(['success'=>true]);
    }

    out(['success'=>false,'message'=>'Action inconnue.']);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    out(['success'=>false,'message'=>'Erreur : '.$e->getMessage()]);
}