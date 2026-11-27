<?php
/**
 * tdb_rappel_commun.php
 * -----------------------------------------------------------------------------
 * Logique partagee des rappels de reporting des indicateurs.
 *
 * Principe : pour chaque indicateur actif, on calcule les periodes de collecte
 * dont l'echeance est passee (non encore renseignees), selon la frequence :
 *   - Mensuelle (M)    : echeance le 10 du mois suivant chaque mois.
 *   - Trimestrielle (T): echeance le 10 du mois suivant la fin du trimestre.
 *   - Semestrielle (S) : S1 -> 10 juillet, S2 -> 10 janvier de l'annee suivante.
 *   - Annuelle (A)     : echeance le 10 decembre.
 * Une periode est consideree renseignee s'il existe au moins une valeur saisie
 * dans tdb_valeur_smq pour l'indicateur sur les mois de la periode.
 *
 * Les indicateurs etant dupliques par annee (une ligne par annee, idindicateur
 * distinct), on n'examine que les lignes des annees courante et precedente, et
 * chaque ligne n'est confrontee qu'aux periodes de SA propre annee.
 *
 * Securite (OWASP) : requetes PDO preparees, sorties echappees dans les emails,
 * aucune donnee utilisateur injectee dans le SQL (seuls des entiers valides).
 * -----------------------------------------------------------------------------
 */

if (!function_exists('rr_mois_fr')) {
    function rr_mois_fr(): array
    {
        return [1 => 'Janvier', 2 => 'Fevrier', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin',
                7 => 'Juillet', 8 => 'Aout', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Decembre'];
    }
}

if (!function_exists('rr_periodes_dues')) {
    /**
     * Periodes de collecte dont l'echeance est passee, pour une frequence donnee.
     * Fenetre limitee a ~13 mois en arriere pour ne pas relancer sur l'historique.
     * @return array liste de ['annee','mois'=>int[],'label','deadline'=>DateTime]
     */
    function rr_periodes_dues(string $freq, DateTime $today, ?array $annees = null, bool $fenetre = true): array
    {
        $f = strtoupper(substr(trim($freq), 0, 1));           // M, T, S, A
        if (!in_array($f, ['M', 'T', 'S', 'A'], true)) $f = 'M';
        $yNow = (int)$today->format('Y');
        if ($annees === null) $annees = [$yNow - 1, $yNow];
        $moisFr = rr_mois_fr();

        // Echeance = 10 du mois m de l'annee y (m > 12 bascule sur l'annee suivante).
        $deadline = function (int $y, int $m): DateTime {
            while ($m > 12) { $y++; $m -= 12; }
            return new DateTime(sprintf('%04d-%02d-10', $y, $m));
        };

        $periods = [];
        foreach ($annees as $Y) {
            $Y = (int)$Y;
            if ($f === 'M') {
                for ($m = 1; $m <= 12; $m++) {
                    $periods[] = ['annee' => $Y, 'mois' => [$m], 'label' => $moisFr[$m] . ' ' . $Y, 'deadline' => $deadline($Y, $m + 1)];
                }
            } elseif ($f === 'T') {
                $quarters = [[[1, 2, 3], 3, '1er trimestre'], [[4, 5, 6], 6, '2e trimestre'],
                             [[7, 8, 9], 9, '3e trimestre'], [[10, 11, 12], 12, '4e trimestre']];
                foreach ($quarters as $q) {
                    $periods[] = ['annee' => $Y, 'mois' => $q[0], 'label' => $q[2] . ' ' . $Y, 'deadline' => $deadline($Y, $q[1] + 1)];
                }
            } elseif ($f === 'S') {
                $periods[] = ['annee' => $Y, 'mois' => [1, 2, 3, 4, 5, 6], 'label' => '1er semestre ' . $Y, 'deadline' => $deadline($Y, 7)];
                $periods[] = ['annee' => $Y, 'mois' => [7, 8, 9, 10, 11, 12], 'label' => '2e semestre ' . $Y, 'deadline' => $deadline($Y, 13)];
            } else { // A
                $periods[] = ['annee' => $Y, 'mois' => range(1, 12), 'label' => 'Annee ' . $Y, 'deadline' => $deadline($Y, 12)];
            }
        }

        $limInf = (clone $today)->modify('-13 months');
        $out = [];
        foreach ($periods as $p) {
            if ($p['deadline'] <= $today && (!$fenetre || $p['deadline'] > $limInf)) $out[] = $p;
        }
        usort($out, fn($a, $b) => $a['deadline'] <=> $b['deadline']);
        return $out;
    }
}

if (!function_exists('rr_periode_renseignee')) {
    /** Une valeur a-t-elle ete saisie pour l'indicateur sur les mois de la periode ? */
    function rr_periode_renseignee(PDO $pdo, $idindicateur, int $annee, array $mois): bool
    {
        $mois = array_values(array_filter(array_map('intval', $mois), fn($m) => $m >= 1 && $m <= 12));
        if (empty($mois)) return false;
        $in = implode(',', array_fill(0, count($mois), '?'));
        $params = array_merge([$idindicateur, $annee], $mois);
        try {
            $sql = "SELECT COUNT(*) FROM tdb_valeur_smq
                    WHERE idindicateur = ? AND annee = ? AND mois IN ($in)
                      AND (numerateur IS NOT NULL OR denominateur IS NOT NULL
                           OR (operandes_json IS NOT NULL AND operandes_json <> ''))";
            $st = $pdo->prepare($sql);
            $st->execute($params);
        } catch (Throwable $e) {
            // Colonne operandes_json absente (migration non jouee).
            $sql = "SELECT COUNT(*) FROM tdb_valeur_smq
                    WHERE idindicateur = ? AND annee = ? AND mois IN ($in)
                      AND (numerateur IS NOT NULL OR denominateur IS NOT NULL)";
            $st = $pdo->prepare($sql);
            $st->execute($params);
        }
        return ((int)$st->fetchColumn()) > 0;
    }
}

if (!function_exists('rr_collecter')) {
    /**
     * Collecte des retards de reporting, groupes par processus.
     * @return array idprocessus => ['proc'=>row, 'items'=>[['libelle','periodes'=>string[]]]]
     */
    function rr_collecter(PDO $pdo, DateTime $today, ?int $idprocessusFiltre = null, ?int $anneeFiltre = null): array
    {
        $yNow = (int)$today->format('Y');
        $annees  = ($anneeFiltre !== null) ? [$anneeFiltre] : [$yNow - 1, $yNow];
        $fenetre = ($anneeFiltre === null);   // sans filtre d'annee : fenetre glissante de 13 mois.

        $procs = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus,
                                     piloteprocessus, copiloteprocessus, sponsorprocessus,
                                     email_pilote, email_copilote, email_sponsor
                              FROM processus_smq")->fetchAll(PDO::FETCH_ASSOC);
        $mapP = [];
        foreach ($procs as $p) $mapP[(int)$p['idprocessus']] = $p;

        $place  = implode(',', array_fill(0, count($annees), '?'));
        $sql    = "SELECT idindicateur, idprocessus, libelle, frequence, annee
                   FROM tdb_indicateur_smq
                   WHERE actif = 1 AND annee IN ($place)";
        $params = $annees;
        if ($idprocessusFiltre !== null) { $sql .= " AND idprocessus = ?"; $params[] = $idprocessusFiltre; }
        $sti = $pdo->prepare($sql);
        $sti->execute($params);
        $inds = $sti->fetchAll(PDO::FETCH_ASSOC);

        $retards = [];
        foreach ($inds as $ind) {
            $ip = (int)$ind['idprocessus'];
            if ($idprocessusFiltre !== null && $ip !== $idprocessusFiltre) continue;

            $Yrow = (int)$ind['annee'];
            $periods = array_filter(rr_periodes_dues((string)$ind['frequence'], $today, [$Yrow], $fenetre), fn($p) => (int)$p['annee'] === $Yrow);

            $manquantes = [];
            foreach ($periods as $p) {
                if (!rr_periode_renseignee($pdo, $ind['idindicateur'], (int)$p['annee'], $p['mois'])) {
                    $manquantes[] = $p['label'];
                }
            }
            if (!empty($manquantes)) {
                if (!isset($retards[$ip])) $retards[$ip] = ['proc' => $mapP[$ip] ?? null, 'items' => []];
                $retards[$ip]['items'][] = ['libelle' => $ind['libelle'], 'periodes' => $manquantes];
            }
        }
        return $retards;
    }
}

if (!function_exists('rr_destinataires')) {
    /** Destinataires (pilote + co-pilote) d'un processus, avec drapeau de validite. */
    function rr_destinataires(array $p): array
    {
        $d = [];
        $pe = trim((string)($p['email_pilote'] ?? ''));
        $ce = trim((string)($p['email_copilote'] ?? ''));
        if ($pe !== '') {
            $d[] = ['email' => $pe, 'name' => trim((string)($p['piloteprocessus'] ?? 'Pilote')) ?: 'Pilote',
                    'role' => 'Pilote', 'valide' => (bool)filter_var($pe, FILTER_VALIDATE_EMAIL)];
        }
        if ($ce !== '') {
            $d[] = ['email' => $ce, 'name' => trim((string)($p['copiloteprocessus'] ?? 'Co-pilote')) ?: 'Co-pilote',
                    'role' => 'Co-pilote', 'valide' => (bool)filter_var($ce, FILTER_VALIDATE_EMAIL)];
        }
        $se = trim((string)($p['email_sponsor'] ?? ''));
        if ($se !== '') {
            $d[] = ['email' => $se, 'name' => trim((string)($p['sponsorprocessus'] ?? 'Sponsor')) ?: 'Sponsor',
                    'role' => 'Sponsor', 'valide' => (bool)filter_var($se, FILTER_VALIDATE_EMAIL)];
        }
        return $d;
    }
}

if (!function_exists('rr_periode_ref')) {
    /** Libelle de periode representatif pour la journalisation. */
    function rr_periode_ref(array $items): string
    {
        $labels = [];
        foreach ($items as $it) {
            foreach (($it['periodes'] ?? []) as $l) $labels[$l] = true;
        }
        $labels = array_keys($labels);
        if (count($labels) === 1) return $labels[0];
        if (count($labels) === 0) return '';
        return 'Periodes multiples (' . count($labels) . ')';
    }
}

if (!function_exists('rr_config_mail')) {
    /**
     * Configuration SMTP des envois.
     * Si config_mail_smq.php existe, il a la priorite (recommande : le secret y
     * est isole et protege). Sinon, repli sur les memes parametres que le mailer
     * deja utilise dans le projet (index_rappel_message.php), pour fonctionner
     * sans fichier supplementaire.
     */
    function rr_config_mail(): ?array
    {
        $f = __DIR__ . '/config_mail_smq.php';
        if (is_file($f)) {
            $c = include $f;
            if (is_array($c) && !empty($c['username'])) return $c;
        }
        // Repli : lecture directe des variables d'environnement (.env).
        $envFile = __DIR__ . '/../env_smq.php';
        if (is_file($envFile)) {
            require_once $envFile;
            if (function_exists('env_smq') && env_smq('SMTP_USERNAME', '') !== '') {
                return [
                    'host'       => env_smq('SMTP_HOST', 'smtp.gmail.com'),
                    'port'       => (int) env_smq('SMTP_PORT', 465),
                    'encryption' => env_smq('SMTP_ENCRYPTION', 'ssl'),
                    'username'   => env_smq('SMTP_USERNAME', ''),
                    'password'   => env_smq('SMTP_PASSWORD', ''),
                    'from_email' => env_smq('SMTP_FROM_EMAIL', env_smq('SMTP_USERNAME', '')),
                    'from_name'  => env_smq('SMTP_FROM_NAME', 'QLOG SMQ - ANAC Gabon'),
                    'cron_token' => env_smq('CRON_TOKEN', ''),
                ];
            }
        }
        return null;
    }
}

if (!function_exists('rr_charger_phpmailer')) {
    /** Charge PHPMailer depuis l'un des emplacements connus du projet. */
    function rr_charger_phpmailer(): bool
    {
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) return true;
        $bases = [
            __DIR__ . '/PHPMailer/src',
            __DIR__ . '/../mail/PHPMailer/src',
            __DIR__ . '/mail/PHPMailer/src',
            __DIR__ . '/../PHPMailer/src',
        ];
        foreach ($bases as $b) {
            if (is_file($b . '/PHPMailer.php')) {
                require_once $b . '/Exception.php';
                require_once $b . '/PHPMailer.php';
                require_once $b . '/SMTP.php';
                return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
            }
        }
        return false;
    }
}

if (!function_exists('rr_envoyer_mail')) {
    /** Envoi d'un email HTML via SMTP. @return ['ok'=>bool,'err'=>?string] */
    function rr_envoyer_mail(array $cfg, string $toEmail, string $toName, string $subject, string $html): array
    {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'err' => 'Adresse invalide'];
        if (!rr_charger_phpmailer()) return ['ok' => false, 'err' => 'PHPMailer introuvable'];

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = $cfg['host'] ?? 'localhost';
            $mail->SMTPAuth   = true;
            $mail->Username   = $cfg['username'] ?? '';
            $mail->Password   = $cfg['password'] ?? '';
            $mail->Port       = (int)($cfg['port'] ?? 465);
            $mail->SMTPSecure = (($cfg['encryption'] ?? 'ssl') === 'tls')
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            $mail->CharSet  = 'UTF-8';
            $mail->Encoding = 'base64';
            $mail->setFrom($cfg['from_email'] ?? $cfg['username'] ?? 'no-reply@anac-gabon.com', $cfg['from_name'] ?? 'QLOG SMQ');
            $mail->addAddress($toEmail, $toName !== '' ? $toName : $toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = trim(preg_replace('/\n{3,}/', "\n\n", strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>', '</tr>'], "\n", $html))));
            $mail->send();
            return ['ok' => true, 'err' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'err' => $mail->ErrorInfo ?: $e->getMessage()];
        }
    }
}

if (!function_exists('rr_corps_mail')) {
    /** Corps HTML du rappel pour un processus. Toutes les valeurs sont echappees. */
    function rr_corps_mail(array $p, array $items, DateTime $today, string $destNom = '', string $destRole = ''): string
    {
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $proc = trim(($p['codeprocessus'] ?? '') . ' ' . ($p['nomprocessus'] ?? ''));

        $nom = trim($destNom);
        $bonjour = $nom !== '' ? 'Bonjour ' . $h($nom) . ',' : 'Bonjour,';

        if (stripos($destRole, 'sponsor') !== false) {
            $intro = 'En tant que sponsor du processus <b>' . $h($proc) . '</b>, vous êtes informé que la période de collecte est arrivée à échéance et que les indicateurs ci-dessous n\'ont pas encore été renseignés par le pilote.';
        } else {
            $intro = 'La période de collecte des indicateurs du processus <b>' . $h($proc) . '</b> est arrivée à échéance. Les indicateurs ci-dessous n\'ont pas encore été renseignés. Merci de procéder à leur reporting dans l\'application QLOG SMQ.';
        }

        $lignes = '';
        foreach ($items as $it) {
            $per = implode(', ', array_map($h, $it['periodes'] ?? []));
            $lignes .= '<tr>'
                . '<td style="padding:8px 10px;border:1px solid #e3e6ea;">' . $h($it['libelle']) . '</td>'
                . '<td style="padding:8px 10px;border:1px solid #e3e6ea;color:#b02a37;font-weight:600;">' . $per . '</td>'
                . '</tr>';
        }

        return '
<div style="font-family:Candara,Calibri,\'Segoe UI\',Arial,Helvetica,sans-serif;max-width:640px;margin:auto;color:#1b2a4a;">
  <div style="background:#03224c;color:#fff;padding:16px 20px;border-radius:10px 10px 0 0;">
    <div style="font-size:18px;font-weight:700;">QLOG SMQ - Rappel de reporting</div>
    <div style="font-size:13px;opacity:.9;">Agence Nationale de l\'Aviation Civile du Gabon</div>
  </div>
  <div style="border:1px solid #e3e6ea;border-top:none;padding:18px 20px;border-radius:0 0 10px 10px;">
    <p>' . $bonjour . '</p>
    <p>' . $intro . '</p>
    <table style="border-collapse:collapse;width:100%;font-size:13px;margin:12px 0;">
      <thead>
        <tr style="background:#f4f7fb;">
          <th style="text-align:left;padding:8px 10px;border:1px solid #e3e6ea;">Indicateur</th>
          <th style="text-align:left;padding:8px 10px;border:1px solid #e3e6ea;">Période(s) à renseigner</th>
        </tr>
      </thead>
      <tbody>' . $lignes . '</tbody>
    </table>
    <p style="font-size:12px;color:#6b7a90;">Rappel généré le ' . $h($today->format('d/m/Y')) . '. Ce message est automatique, merci de ne pas y répondre.</p>
  </div>
</div>';
    }
}

if (!function_exists('rr_log')) {
    /** Journalise un envoi (ou un echec) dans tdb_rappel_reporting_smq. Best-effort. */
    function rr_log(PDO $pdo, int $idprocessus, string $dest, int $nbInd, string $periode, string $statut, ?string $err, $numat): void
    {
        try {
            $st = $pdo->prepare("INSERT INTO tdb_rappel_reporting_smq
                    (idprocessus, destinataires, nb_indicateurs, periode_reference, statut, message_erreur, numat, datesaizi)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            $st->execute([
                $idprocessus,
                mb_substr($dest, 0, 255),
                $nbInd,
                mb_substr($periode, 0, 50),
                mb_substr($statut, 0, 10),
                $err !== null ? mb_substr($err, 0, 2000) : null,
                ($numat !== null && $numat !== '') ? (int)$numat : null,
            ]);
        } catch (Throwable $e) {
            // journalisation best-effort : on n'interrompt pas l'envoi.
        }
    }
}