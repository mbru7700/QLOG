<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require __DIR__ . '/../mail/PHPMailer/src/Exception.php';
require __DIR__ . '/../mail/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../mail/PHPMailer/src/SMTP.php';

$userProfile = $_SESSION['profil']   ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$codedirec   = $_SESSION['codedirec']?? '';
$numat       = (int)($_SESSION['numat']??0);
$isAdmin     = ($userProfile==='Administrateur' || $codeserv==8);
$isDJ        = ($codedirec==10);
if (!$isAdmin && !$isDJ) { header('Location: lca_validation_dj.php'); exit; }

function redir($msg,$type='success'){
    header('Location: lca_validation_dj.php?msg='.urlencode($msg).'&type='.$type);
    exit;
}
if ($_SERVER['REQUEST_METHOD']!=='POST') { header('Location: lca_validation_dj.php'); exit; }
if (!hash_equals($_SESSION['csrf_token']??'',$_POST['csrf_token']??'')) redir('Token CSRF invalide.','error');

$id       = (int)($_POST['id']??0);
$decision = trim($_POST['decision']??''); // 'oui' ou 'non'
$obs      = trim($_POST['observations']??'');
$notifier = !empty($_POST['notifier_email']);
$emailPilote   = trim($_POST['email_pilote']   ?? '');
$emailCopilote = trim($_POST['email_copilote'] ?? '');
$piloteNom     = trim($_POST['pilote']   ?? '');
$copiloteNom   = trim($_POST['copilote'] ?? '');

if (!$id)               redir('ID invalide.','error');
if (!in_array($decision,['oui','non'])) redir('Decision invalide.','error');
if ($decision==='non' && !$obs) redir('Motif de rejet obligatoire.','warning');

try {
    // Recuperer l'evaluation en BDD
    $sel = $pdo->prepare("SELECT e.*, t.titre AS texte_titre, t.reference AS texte_ref
        FROM lca_evaluation e LEFT JOIN lca_textes t ON t.id=e.texte_id WHERE e.id=?");
    $sel->execute([$id]);
    $eval = $sel->fetch(PDO::FETCH_ASSOC);
    if (!$eval) redir('Evaluation introuvable.','error');

    $datesaizi = date('d-m-Y H:i:s');

    // ── CAS OUI : valider l'evaluation ───────────────────────────────────
    if ($decision === 'oui') {
        $pdo->prepare("UPDATE lca_evaluation SET statut='Clôturée' WHERE id=?")
            ->execute([$id]);

        // Notification email si demande
        if ($notifier && ($emailPilote || $emailCopilote)) {
            $recipients = [];
            if ($emailPilote)   $recipients[] = ['email'=>$emailPilote,  'nom'=>$piloteNom];
            if ($emailCopilote) $recipients[] = ['email'=>$emailCopilote,'nom'=>$copiloteNom];

            $subject = "[QLOG - ANAC] Validation DJ : Evaluation de conformite validee";
            $body    = "<html><body style='font-family:Arial,sans-serif;color:#333;'>
<div style='max-width:650px;margin:auto;'>
  <div style='background:#7d3c98;color:#fff;background:#1e8449;padding:18px 24px;border-radius:10px 10px 0 0;'>
    <h2 style='margin:0;font-size:18px;'>Validation DJ - Evaluation de conformite</h2>
    <p style='margin:4px 0 0;font-size:13px;opacity:.9;'>Direction des Affaires Juridiques - ANAC Gabon</p>
  </div>
  <div style='background:#f8f9fa;padding:20px 24px;border:1px solid #dee2e6;border-top:none;border-radius:0 0 10px 10px;'>
    <p>Bonjour,</p>
    <p>La Direction des Affaires Juridiques (DJ) a <strong style='color:#28a745;'>VALIDE</strong>
       l'evaluation de conformite suivante :</p>
    <table style='width:100%;border-collapse:collapse;font-size:13px;'>
      <tr style='background:#e8f5e9;'>
        <td style='padding:8px 12px;font-weight:bold;width:35%;'>Reference :</td>
        <td style='padding:8px 12px;'>".htmlspecialchars($eval['texte_ref'])."</td>
      </tr>
      <tr>
        <td style='padding:8px 12px;font-weight:bold;background:#f5f5f5;'>Titre du texte :</td>
        <td style='padding:8px 12px;background:#f5f5f5;'>".htmlspecialchars($eval['texte_titre'])."</td>
      </tr>
      <tr>
        <td style='padding:8px 12px;font-weight:bold;'>Exigence :</td>
        <td style='padding:8px 12px;'>".nl2br(htmlspecialchars(mb_strimwidth($eval['exigence']??'',0,200,'...')))."</td>
      </tr>
      <tr style='background:#f5f5f5;'>
        <td style='padding:8px 12px;font-weight:bold;'>Date de l'evaluation :</td>
        <td style='padding:8px 12px;'>".htmlspecialchars($eval['date_evaluation']??'-')."</td>
      </tr>
      <tr>
        <td style='padding:8px 12px;font-weight:bold;'>Statut :</td>
        <td style='padding:8px 12px;'><strong style='color:#28a745;'>Validee - Cloturee par la DJ</strong></td>
      </tr>
    </table>
    <p style='margin-top:16px;font-size:12px;color:#666;'>
      Ce message est genere automatiquement par le systeme QLOG SMQ - ANAC Gabon.<br>
      Merci de ne pas repondre a cet email.
    </p>
  </div>
</div></body></html>";

            foreach ($recipients as $r) {
                if (!filter_var($r['email'],FILTER_VALIDATE_EMAIL)) continue;
                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'siganac.anacgabon@gmail.com';
                    $mail->Password   = 'phffcbxvhxasnxkz';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                    $mail->Port       = 465;
                    $mail->setFrom('siganac.anacgabon@gmail.com','QLOG - SMQ ANAC');
                    $mail->addAddress($r['email'], $r['nom']);
                    $mail->isHTML(true);
                    $mail->CharSet = 'UTF-8';
                    $mail->Subject = $subject;
                    $mail->Body    = $body;
                    $mail->send();
                } catch (Exception $e) {
                    error_log("Erreur email DJ vers ".$r['email'].": ".$e->getMessage());
                }
            }
        }
        redir('Evaluation validee par la DJ. Statut : Cloturee.'.($notifier?' Email envoye aux responsables.':''),'success');
    }

    // ── CAS NON : rejeter + Non conforme + PAC ────────────────────────────
    if ($decision === 'non') {
        $pdo->beginTransaction();

        // 1. Mettre evaluation a Non conforme + stocker observation
        $pdo->prepare("UPDATE lca_evaluation SET
            evaluation='Non conforme', observations=:obs, statut='En cours'
            WHERE id=:id")
            ->execute([':obs'=>$obs,':id'=>$id]);

        // 2. Creer un PAC automatiquement
        $idprocessus   = !empty($eval['idprocessus'])   ? (int)$eval['idprocessus']   : null;
        $codesrvDirect = !empty($eval['codeserv_direct'])? (int)$eval['codeserv_direct']:null;
        if ($codesrvDirect) $idprocessus = null;
        elseif ($idprocessus) $codesrvDirect = null;

        $ech = !empty($eval['echeances']) && $eval['echeances']!='0000-00-00' ? $eval['echeances'] : null;
        $ir  = !empty($eval['idresponsable']) ? (int)$eval['idresponsable'] : null;
        $am  = $eval['actions_mise_en_oeuvre'] ?? '';
        $pnc = $eval['preuves_non_conformite'] ?? '';
        $desc= ($eval['exigence']??'').' - Rejet DJ: '.$obs;

        $sp = $pdo->prepare("INSERT INTO plan_amelioration_continu_smq
            (description_constat,nature_constat,idorigine_source,
             date_fin_prevue,idresponsable,statut,numat,datesaizi,
             impact_constat,correction,delai_correction,causes_constat,
             actions_correctives,collaborateurs,date_report_1,date_report_2,
             acceptation_pac,ref_preuves_mise_en_oeuvre,date_mise_en_oeuvre,
             date_verification_efficacite,action_efficace,nouveaux_risques_opportunites,
             commentaire,nouvo_risque,critere_verification,comater_acceptation_pac,
             ref_preuve_dispo_server,acceptation_datereport1,acceptation_datereport2,
             idprocessus,codeserv_direct)
            VALUES(:desc,'NC',8,:datefin,:idr,'Ouvert',:nu,:ds,
                   '','',null,'',
                   :actions,'',null,null,
                   '','',null,null,'','',
                   :obs2,'','','','','','',
                   :iproc,:csrv)");
        $sp->bindValue(':desc',    $desc,          PDO::PARAM_STR);
        $sp->bindValue(':datefin', $ech,           $ech  ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $sp->bindValue(':idr',     $ir ?: '',      PDO::PARAM_STR);
        $sp->bindValue(':nu',      $numat,         PDO::PARAM_INT);
        $sp->bindValue(':ds',      $datesaizi,     PDO::PARAM_STR);
        $sp->bindValue(':actions', $am,            PDO::PARAM_STR);
        $sp->bindValue(':obs2',    $obs,           PDO::PARAM_STR);
        $sp->bindValue(':iproc',   $idprocessus,   $idprocessus   ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $sp->bindValue(':csrv',    $codesrvDirect, $codesrvDirect ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $sp->execute();
        $idpac = (int)$pdo->lastInsertId();

        // 3. Stocker l'idpac dans l'evaluation
        $pdo->prepare("UPDATE lca_evaluation SET idpac_genere=? WHERE id=?")
            ->execute([$idpac,$id]);

        $pdo->commit();

        // Notification email pour refus DJ (meme logique que OUI)
        if ($emailPilote || $emailCopilote) {
            $recipients = [];
            if ($emailPilote)   $recipients[] = ['email'=>$emailPilote,  'nom'=>$piloteNom];
            if ($emailCopilote) $recipients[] = ['email'=>$emailCopilote,'nom'=>$copiloteNom];

            $subjectNon = "[QLOG - ANAC] Validation DJ : Evaluation de conformite REJETEE";
            $bodyNon    = "<html><body style='font-family:Arial,sans-serif;color:#333;'>
<div style='max-width:650px;margin:auto;'>
  <div style='background:#03224c;color:#fff;background:#1e8449;padding:18px 24px;border-radius:10px 10px 0 0;'>
    <h2 style='margin:0;font-size:18px;'>Rejet DJ - Evaluation de conformite</h2>
    <p style='margin:4px 0 0;font-size:13px;opacity:.9;'>Direction des Affaires Juridiques - ANAC Gabon</p>
  </div>
  <div style='background:#f8f9fa;padding:20px 24px;border:1px solid #dee2e6;border-top:none;border-radius:0 0 10px 10px;'>
    <p>Bonjour,</p>
    <p>La Direction des Affaires Juridiques (DJ) a <strong style='color:#c0392b;'>REJETE</strong>
       l'evaluation de conformite suivante et l'a reclassee comme <strong>Non conforme</strong> :</p>
    <table style='width:100%;border-collapse:collapse;font-size:13px;'>
      <tr style='background:#fdecea;'>
        <td style='padding:8px 12px;font-weight:bold;width:35%;'>Reference :</td>
        <td style='padding:8px 12px;'>".htmlspecialchars($eval['texte_ref'])."</td>
      </tr>
      <tr>
        <td style='padding:8px 12px;font-weight:bold;background:#f5f5f5;'>Titre du texte :</td>
        <td style='padding:8px 12px;background:#f5f5f5;'>".htmlspecialchars($eval['texte_titre'])."</td>
      </tr>
      <tr>
        <td style='padding:8px 12px;font-weight:bold;'>Exigence :</td>
        <td style='padding:8px 12px;'>".nl2br(htmlspecialchars(mb_strimwidth($eval['exigence']??'',0,200,'...')))."</td>
      </tr>
      <tr style='background:#fdecea;'>
        <td style='padding:8px 12px;font-weight:bold;'>Motif de rejet :</td>
        <td style='padding:8px 12px;'>".nl2br(htmlspecialchars($obs))."</td>
      </tr>
      <tr>
        <td style='padding:8px 12px;font-weight:bold;'>Nouveau statut :</td>
        <td style='padding:8px 12px;'><strong style='color:#c0392b;'>Non conforme</strong></td>
      </tr>
      <tr style='background:#fff3cd;'>
        <td style='padding:8px 12px;font-weight:bold;'>PAC cree :</td>
        <td style='padding:8px 12px;'><strong>PAC #".$idpac."</strong> - Un plan d'amelioration a ete cree automatiquement.</td>
      </tr>
    </table>
    <p style='margin-top:16px;font-size:12px;color:#666;'>
      Ce message est genere automatiquement par le systeme QLOG SMQ - ANAC Gabon.<br>
      Merci de ne pas repondre a cet email.
    </p>
  </div>
</div></body></html>";

            foreach ($recipients as $r) {
                if (!filter_var($r['email'],FILTER_VALIDATE_EMAIL)) continue;
                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'siganac.anacgabon@gmail.com';
                    $mail->Password   = 'phffcbxvhxasnxkz';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                    $mail->Port       = 465;
                    $mail->setFrom('siganac.anacgabon@gmail.com','QLOG - SMQ ANAC');
                    $mail->addAddress($r['email'], $r['nom']);
                    $mail->isHTML(true);
                    $mail->CharSet = 'UTF-8';
                    $mail->Subject = $subjectNon;
                    $mail->Body    = $bodyNon;
                    $mail->send();
                } catch (Exception $e) {
                    error_log("Erreur email DJ rejet vers ".$r['email'].": ".$e->getMessage());
                }
            }
        }
        redir('Evaluation rejetee par la DJ. Reclassee Non conforme. PAC #'.$idpac.' cree. Email envoye.','warning');
    }

} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    redir('Erreur BDD : '.$e->getMessage(),'error');
}