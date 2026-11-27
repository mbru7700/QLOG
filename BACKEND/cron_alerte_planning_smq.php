<?php
/**
 * cron_alerte_planning_smq.php
 * Alerte "push" par email J-7 avant la date de réalisation prévue d'une activité.
 *
 * À exécuter quotidiennement (tâche planifiée / cron) :
 *   php cron_alerte_planning_smq.php
 * ou via URL protégée (clé) : cron_alerte_planning_smq.php?key=XXXX
 *
 * Condition : statut='Planifié', date_prevue renseignée, alerte pas encore envoyée,
 *             et date_prevue - 7 jours <= aujourd'hui <= date_prevue.
 * Après envoi : alerte_envoyee = 1 (évite les doublons).
 *
 * Sécurité : exécution CLI ou clé secrète en mode web (empêche déclenchement public).
 */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Autorisation : CLI OU clé secrète
$CRON_KEY = 'SMQ_CRON_2026_KEY'; // à changer et garder secret
$isCli = (php_sapi_name() === 'cli');

// ══════════════════════════════════════════════════════════════════════
// MODE GESTION (interface web admin) : permet à un Admin connecté de
// consulter les alertes en attente et de déclencher l'envoi manuellement.
// ══════════════════════════════════════════════════════════════════════
if (!$isCli && ($_GET['mode'] ?? '') === 'gestion') {
    require_once('login-form/identifier.php');
    $userProfile = $_SESSION['profil']    ?? '';
    $cs          = $_SESSION['codeserv']  ?? '';
    $cd          = $_SESSION['codedirec'] ?? '';
    $isAdmin     = ($userProfile === 'Administrateur' || $cs == 8 || $cd == 10);
    if (!$isAdmin) { header('Location: planning_activites_smq.php'); exit; }

    include("entete.php");
    require("../param_connexion_bdd/connexiondb.php");

    // Alertes en attente (J-7, non encore envoyées)
    $enAttente = $pdo->query("SELECT pa.idplanning, pa.date_prevue,
            DATE_FORMAT(pa.date_prevue,'%d/%m/%Y') AS dfmt, pa.semaine, pa.annee,
            DATEDIFF(pa.date_prevue, CURDATE()) AS jours,
            a.libelle AS activite, p.codeprocessus, p.nomprocessus, p.piloteprocessus, p.email_pilote, s.libserv, pa.type_planif
        FROM planning_activite_smq pa
        JOIN activite_smq a ON a.idactivite=pa.idactivite
        LEFT JOIN processus_smq p ON p.idprocessus=pa.idprocessus
        LEFT JOIN service_anac s ON s.codeserv=pa.codeserv
        WHERE pa.statut='Planifié' AND pa.alerte_envoyee=0
          AND pa.date_prevue IS NOT NULL AND pa.date_prevue!='0000-00-00'
          AND pa.date_prevue >= CURDATE() AND pa.date_prevue <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        ORDER BY pa.date_prevue ASC")->fetchAll(PDO::FETCH_ASSOC);
    // Déjà alertées
    $dejaAlertees = (int)$pdo->query("SELECT COUNT(*) FROM planning_activite_smq WHERE alerte_envoyee=1")->fetchColumn();

    include("menu.php");
    ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <style>
    :root{--anac:#03224c;--anac2:#1e4a8e;}
    .pa-head{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border-radius:12px;padding:16px 22px;margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;}
    .pa-head h3{margin:0;font-weight:700;font-size:18px;}
    .pa-card{background:#fff;border-radius:12px;box-shadow:0 3px 14px rgba(0,0,0,.08);overflow:hidden;margin-bottom:14px;}
    .pa-card-h{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:10px 16px;font-weight:700;font-size:14px;}
    .kpi{border-radius:10px;padding:14px;color:#fff;text-align:center;box-shadow:0 3px 10px rgba(0,0,0,.1);}
    .kpi .n{font-size:1.9rem;font-weight:900;}
    .kpi .l{font-size:.78rem;opacity:.95;margin-top:4px;}
    table.tbl thead th{background:var(--anac);color:#fff;font-size:12.5px;}
    </style>
    </div></aside>
    <div class="content-wrapper">
    <section class="content-header" style="padding:12px 15px 4px;">
      <div class="container-fluid">
        <div class="pa-head">
          <div>
            <h3><i class="fas fa-bell mr-2"></i>Gestion des Alertes CRON - Planning SMQ</h3>
            <small style="opacity:.8;">Rappels email J-7 avant échéance des activités</small>
          </div>
          <button class="btn btn-warning btn-sm font-weight-bold" onclick="lancerCron()">
            <i class="fas fa-paper-plane mr-1"></i>Envoyer les alertes maintenant
          </button>
        </div>
      </div>
    </section>
    <section class="content" style="padding:0 15px 12px;">
    <div class="container-fluid">
      <div class="row" style="margin:0 -5px 4px;">
        <div class="col-md-4 px-1 mb-2"><div class="kpi" style="background:linear-gradient(135deg,#c0392b,#e74c3c);">
          <div class="n"><?php echo count($enAttente);?></div><div class="l">Alertes à envoyer (J-7)</div></div></div>
        <div class="col-md-4 px-1 mb-2"><div class="kpi" style="background:linear-gradient(135deg,#1e8449,#28a745);">
          <div class="n"><?php echo $dejaAlertees;?></div><div class="l">Alertes déjà envoyées</div></div></div>
        <div class="col-md-4 px-1 mb-2"><div class="kpi" style="background:linear-gradient(135deg,#1a5276,#2e86c1);">
          <div class="n"><i class="fas fa-clock"></i></div><div class="l">Automatique : 1x / jour (tâche planifiée)</div></div></div>
      </div>

      <div class="pa-card">
        <div class="pa-card-h"><i class="fas fa-hourglass-half mr-1"></i>Activités arrivant à échéance (7 jours)</div>
        <div style="padding:12px 16px;">
          <?php if (empty($enAttente)): ?>
            <div class="text-center py-4 text-muted"><i class="fas fa-check-circle fa-2x d-block mb-2 text-success"></i>Aucune alerte à envoyer pour le moment.</div>
          <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover tbl" style="font-size:12.5px;">
              <thead><tr>
                <th>Activité</th><th>Concerne</th><th>Pilote</th><th>Email</th>
                <th class="text-center">Semaine</th><th class="text-center">Échéance</th><th class="text-center">J-</th>
              </tr></thead>
              <tbody>
                <?php foreach ($enAttente as $e):
                  $concerne = $e['type_planif']==='processus' ? (($e['codeprocessus']?$e['codeprocessus'].' - ':'').$e['nomprocessus']) : $e['libserv'];
                  $mailOk = filter_var($e['email_pilote'] ?? '', FILTER_VALIDATE_EMAIL); ?>
                <tr>
                  <td style="font-weight:600;"><?php echo htmlspecialchars($e['activite']);?></td>
                  <td><?php echo htmlspecialchars($concerne);?></td>
                  <td><?php echo htmlspecialchars($e['piloteprocessus'] ?? '-');?></td>
                  <td><?php echo $mailOk ? htmlspecialchars($e['email_pilote']) : '<span class="text-danger">email manquant</span>';?></td>
                  <td class="text-center">S<?php echo str_pad($e['semaine'],2,'0',STR_PAD_LEFT);?></td>
                  <td class="text-center" style="color:#c0392b;font-weight:700;"><?php echo $e['dfmt'];?></td>
                  <td class="text-center"><span class="badge badge-warning"><?php echo (int)$e['jours'];?> j</span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="pa-card">
        <div class="pa-card-h"><i class="fas fa-cog mr-1"></i>Configuration de la tâche automatique</div>
        <div style="padding:14px 18px;font-size:13px;line-height:1.7;">
          <p>Pour un envoi <strong>automatique quotidien</strong>, planifiez cette tâche (Planificateur de tâches Windows) :</p>
          <div style="background:#0d1117;color:#58a6ff;padding:10px 14px;border-radius:8px;font-family:monospace;font-size:12px;">
            C:\xampp\php\php.exe C:\xampp\htdocs\SMQ\QLOG\BACKEND\cron_alerte_planning_smq.php
          </div>
          <p class="mt-2">Ou via URL protégée par clé (à masquer) :</p>
          <div style="background:#0d1117;color:#58a6ff;padding:10px 14px;border-radius:8px;font-family:monospace;font-size:12px;">
            http://127.0.0.1/SMQ/QLOG/BACKEND/cron_alerte_planning_smq.php?key=SMQ_CRON_2026_KEY
          </div>
        </div>
      </div>
    </div>
    </section>
    </div>
    <?php include("pied.php"); ?>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    function lancerCron(){
      Swal.fire({title:'Envoyer les alertes ?',text:'Les emails J-7 vont être envoyés aux pilotes concernés.',icon:'question',
        showCancelButton:true,confirmButtonColor:'#e67e22',cancelButtonText:'Annuler',confirmButtonText:'Oui, envoyer'})
      .then(function(r){
        if(!r.isConfirmed) return;
        Swal.fire({title:'Envoi en cours...',allowOutsideClick:false,didOpen:function(){Swal.showLoading();}});
        fetch('cron_alerte_planning_smq.php?key=SMQ_CRON_2026_KEY',{cache:'no-store'})
          .then(function(res){return res.json();})
          .then(function(d){ Swal.fire({icon:'success',title:'Terminé',text:d.resume||'Alertes traitées.',confirmButtonColor:'#03224c'}).then(function(){location.reload();}); })
          .catch(function(){ Swal.fire({icon:'error',title:'Erreur',text:'L\'envoi a échoué.'}); });
      });
    }
    </script>
    </body></html>
    <?php
    exit;
}

// Autorisation cron classique : CLI OU clé secrète
if (!$isCli) {
    if (($_GET['key'] ?? '') !== $CRON_KEY) {
        http_response_code(403);
        exit('Accès refusé.');
    }
}

require("../param_connexion_bdd/connexiondb.php");
require __DIR__ . '/../mail/PHPMailer/src/Exception.php';
require __DIR__ . '/../mail/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../mail/PHPMailer/src/SMTP.php';

$logs = [];

// Activités à J-7 (fenêtre : aujourd'hui à J+7 avant échéance, non encore alertées)
$sql = "SELECT pa.idplanning, pa.date_prevue, pa.semaine, pa.annee, pa.type_planif,
               pa.idprocessus, pa.codeserv,
               a.libelle AS activite,
               p.codeprocessus, p.nomprocessus, p.piloteprocessus, p.email_pilote,
               s.libserv, s.abrevserv
        FROM planning_activite_smq pa
        JOIN activite_smq a ON a.idactivite = pa.idactivite
        LEFT JOIN processus_smq p ON p.idprocessus = pa.idprocessus
        LEFT JOIN service_anac s ON s.codeserv = pa.codeserv
        WHERE pa.statut = 'Planifié'
          AND pa.date_prevue IS NOT NULL
          AND pa.date_prevue != '0000-00-00'
          AND pa.alerte_envoyee = 0
          AND pa.date_prevue >= CURDATE()
          AND pa.date_prevue <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
$rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    $dest = trim($r['email_pilote'] ?? '');
    $pilote = trim($r['piloteprocessus'] ?? '');
    $cible = $r['type_planif']==='processus'
        ? ('Processus '.$r['codeprocessus'].' - '.$r['nomprocessus'])
        : ('Service '.$r['libserv']);
    $dateFr = date('d/m/Y', strtotime($r['date_prevue']));
    $joursRestants = (int)((strtotime($r['date_prevue']) - strtotime(date('Y-m-d'))) / 86400);

    if ($dest === '' || !filter_var($dest, FILTER_VALIDATE_EMAIL)) {
        $logs[] = "SKIP idplanning={$r['idplanning']} : email pilote absent/invalide.";
        continue;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'siganac.anacgabon@gmail.com';
        $mail->Password   = 'phffcbxvhxasnxkz';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;
        $mail->CharSet    = 'UTF-8';
        $mail->setFrom('siganac.anacgabon@gmail.com', 'QLOG - Planning SMQ');
        $mail->addAddress($dest, $pilote ?: $dest);
        $mail->isHTML(true);
        $mail->Subject = 'Rappel : activité SMQ à réaliser le '.$dateFr;

        $mail->Body = '
        <div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #e0e0e0;border-radius:10px;overflow:hidden;">
          <div style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;padding:18px 22px;">
            <h2 style="margin:0;font-size:18px;"><span style="font-size:20px;">&#128276;</span> Rappel activité SMQ</h2>
          </div>
          <div style="padding:22px;color:#333;font-size:14px;line-height:1.6;">
            <p>Bonjour '.htmlspecialchars($pilote ?: 'Pilote').',</p>
            <p>Une activité qualité que vous pilotez arrive à échéance dans <strong>'.$joursRestants.' jour(s)</strong>.</p>
            <table style="width:100%;border-collapse:collapse;margin:14px 0;">
              <tr><td style="padding:8px;border:1px solid #eee;background:#f8f9fa;font-weight:bold;width:40%;">Activité</td>
                  <td style="padding:8px;border:1px solid #eee;">'.htmlspecialchars($r['activite']).'</td></tr>
              <tr><td style="padding:8px;border:1px solid #eee;background:#f8f9fa;font-weight:bold;">Concerne</td>
                  <td style="padding:8px;border:1px solid #eee;">'.htmlspecialchars($cible).'</td></tr>
              <tr><td style="padding:8px;border:1px solid #eee;background:#f8f9fa;font-weight:bold;">Semaine</td>
                  <td style="padding:8px;border:1px solid #eee;">S'.str_pad($r['semaine'],2,'0',STR_PAD_LEFT).' / '.$r['annee'].'</td></tr>
              <tr><td style="padding:8px;border:1px solid #eee;background:#f8f9fa;font-weight:bold;">Date prévue</td>
                  <td style="padding:8px;border:1px solid #eee;color:#c0392b;font-weight:bold;">'.$dateFr.'</td></tr>
            </table>
            <p>Merci de <strong>réaliser cette activité</strong> à la date prévue et de renseigner sa réalisation dans le module <em>Planning des Activités du SMQ</em>.</p>
            <p style="background:#fff3e6;border-left:4px solid #e67e22;padding:10px 14px;border-radius:6px;">
              <i>&#9888;</i> Si cette activité ne peut pas être réalisée à la date prévue, veuillez <strong>vous rapprocher de la Cellule Qualité</strong>
              (par email : <a href="mailto:qmanac@anac-gabon.com">qmanac@anac-gabon.com</a>) pour toute demande de report ou de modification de date.
              La modification des dates est gérée par la Cellule Qualité.
            </p>
            <p style="margin-top:20px;font-size:12px;color:#888;">Ceci est un message automatique du système QLOG - SMQ (ANAC Gabon). Merci de ne pas y répondre.</p>
          </div>
        </div>';

        $mail->send();

        // Marquer comme alerté
        $up = $pdo->prepare("UPDATE planning_activite_smq SET alerte_envoyee=1 WHERE idplanning=?");
        $up->execute([$r['idplanning']]);
        $logs[] = "OK idplanning={$r['idplanning']} -> {$dest} ({$dateFr})";
    } catch (Exception $e) {
        $logs[] = "ERREUR idplanning={$r['idplanning']} : ".$mail->ErrorInfo;
    }
}

$resume = count($rows).' activité(s) traitée(s), '.count(array_filter($logs,fn($l)=>strpos($l,'OK ')===0)).' email(s) envoyé(s).';
if ($isCli) {
    echo $resume.PHP_EOL;
    foreach ($logs as $l) echo ' - '.$l.PHP_EOL;
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success'=>true,'resume'=>$resume,'logs'=>$logs]);
}