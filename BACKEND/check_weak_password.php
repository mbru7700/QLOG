<?php
/**
 * check_weak_password.php
 * À INCLURE dans une page après connexion (ex: dashboard.php, en bas avant pied.php).
 * Détecte si l'utilisateur connecté a encore le mot de passe faible "1234" (MD5)
 * et, le cas échéant, affiche automatiquement une modale l'obligeant à le changer.
 *
 * Prérequis : $pdo (connexion PDO) et $_SESSION['numat'] disponibles.
 * Sécurité : requête préparée, CSRF token, politique forte (voir update_weak_password.php).
 */
if (session_status() === PHP_SESSION_NONE) session_start();

$__weak = false;
if (isset($_SESSION['numat']) && $_SESSION['numat'] !== '' && isset($pdo)) {
    try {
        $__st = $pdo->prepare("SELECT pwd FROM user_smq WHERE numat = ?");
        $__st->execute([$_SESSION['numat']]);
        $__r = $__st->fetch(PDO::FETCH_ASSOC);
        if ($__r && $__r['pwd'] === md5('1234')) { $__weak = true; }
    } catch (Exception $e) { $__weak = false; }
}
// CSRF token
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$__csrf = $_SESSION['csrf_token'];

if ($__weak):
?>
<!-- ════ MODALE : Changement de mot de passe obligatoire (mot de passe faible détecté) ════ -->
<div class="modal fade" id="modalWeakPwd" tabindex="-1" role="dialog"
     data-backdrop="static" data-keyboard="false">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.3);">
      <div class="modal-header" style="background:linear-gradient(135deg,#c0392b,#e74c3c);color:#fff;border:none;padding:22px 26px;">
        <div>
          <h5 class="modal-title mb-1" style="font-weight:700;"><i class="fas fa-shield-alt mr-2"></i>Sécurité : changez votre mot de passe</h5>
          <small style="opacity:.9;font-size:12px;">Action obligatoire pour continuer</small>
        </div>
      </div>
      <div class="modal-body" style="padding:24px 26px;">
        <div style="background:#fff3e6;border-left:4px solid #e67e22;border-radius:10px;padding:14px 16px;margin-bottom:18px;font-size:13px;line-height:1.6;color:#7a3d00;">
          <i class="fas fa-exclamation-triangle mr-1"></i>
          Votre compte utilise encore le <strong>mot de passe par défaut « 1234 »</strong>, connu et non sécurisé.
          Pour protéger vos données et celles de l'ANAC, vous devez le remplacer par un mot de passe
          <strong>fort et personnel</strong>. Un mot de passe robuste réduit fortement le risque d'intrusion,
          d'usurpation d'identité et d'accès non autorisé à l'application.
        </div>

        <form id="formWeakPwd" autocomplete="off">
          <input type="hidden" id="wpCsrf" value="<?php echo $__csrf;?>">

          <div class="form-group">
            <label class="small font-weight-bold">Mot de passe actuel</label>
            <div style="position:relative;">
              <input type="password" id="wpActuel" class="form-control" value="1234" required
                     style="border-radius:8px;padding-right:40px;">
              <i class="fas fa-eye" onclick="wpToggle('wpActuel',this)" style="position:absolute;right:14px;top:11px;color:#888;cursor:pointer;"></i>
            </div>
          </div>

          <div class="form-group">
            <label class="small font-weight-bold">Nouveau mot de passe</label>
            <div style="position:relative;">
              <input type="password" id="wpNouveau" class="form-control" required oninput="wpForce()"
                     placeholder="Min. 8 caractères, majuscule, minuscule, chiffre, spécial"
                     style="border-radius:8px;padding-right:40px;">
              <i class="fas fa-eye" onclick="wpToggle('wpNouveau',this)" style="position:absolute;right:14px;top:11px;color:#888;cursor:pointer;"></i>
            </div>
            <!-- Jauge de force -->
            <div style="height:6px;border-radius:6px;background:#eee;margin-top:8px;overflow:hidden;">
              <div id="wpBar" style="height:100%;width:0;transition:.3s;background:#c0392b;"></div>
            </div>
            <small id="wpForceTxt" class="text-muted">Force : -</small>
            <!-- Checklist critères -->
            <ul style="list-style:none;padding-left:0;margin:8px 0 0;font-size:12px;" id="wpCriteres">
              <li data-c="len"><i class="far fa-circle mr-1"></i>Au moins 8 caractères</li>
              <li data-c="maj"><i class="far fa-circle mr-1"></i>Une lettre majuscule</li>
              <li data-c="min"><i class="far fa-circle mr-1"></i>Une lettre minuscule</li>
              <li data-c="num"><i class="far fa-circle mr-1"></i>Un chiffre</li>
              <li data-c="spe"><i class="far fa-circle mr-1"></i>Un caractère spécial (!@#$...)</li>
            </ul>
          </div>

          <div class="form-group mb-0">
            <label class="small font-weight-bold">Confirmer le nouveau mot de passe</label>
            <div style="position:relative;">
              <input type="password" id="wpConfirm" class="form-control" required
                     style="border-radius:8px;padding-right:40px;">
              <i class="fas fa-eye" onclick="wpToggle('wpConfirm',this)" style="position:absolute;right:14px;top:11px;color:#888;cursor:pointer;"></i>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer" style="border:none;padding:0 26px 24px;">
        <button type="button" class="btn btn-block" id="wpBtn" onclick="wpSubmit()"
                style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;font-weight:700;border-radius:10px;padding:12px;border:none;">
          <i class="fas fa-check-circle mr-1"></i>Confirmer et sécuriser mon compte
        </button>
      </div>
    </div>
  </div>
</div>

<script>
// Charger SweetAlert2 si absent
if (typeof Swal === 'undefined') {
  var __sa = document.createElement('script');
  __sa.src = 'https://cdn.jsdelivr.net/npm/sweetalert2@11';
  document.head.appendChild(__sa);
}
document.addEventListener('DOMContentLoaded', function(){
  if (window.jQuery && $('#modalWeakPwd').length) {
    $('#modalWeakPwd').modal('show');
  }
});
function wpToggle(id,ic){
  var el=document.getElementById(id);
  if(el.type==='password'){ el.type='text'; ic.classList.replace('fa-eye','fa-eye-slash'); }
  else { el.type='password'; ic.classList.replace('fa-eye-slash','fa-eye'); }
}
function wpForce(){
  var v=document.getElementById('wpNouveau').value;
  var c={len:v.length>=8,maj:/[A-Z]/.test(v),min:/[a-z]/.test(v),num:/[0-9]/.test(v),spe:/[^A-Za-z0-9]/.test(v)};
  var score=0; Object.keys(c).forEach(function(k){ if(c[k]) score++;
    var li=document.querySelector('#wpCriteres li[data-c="'+k+'"] i');
    if(li){ if(c[k]){li.className='fas fa-check-circle mr-1'; li.style.color='#28a745';}
            else{li.className='far fa-circle mr-1'; li.style.color='';} }
  });
  var bar=document.getElementById('wpBar'), txt=document.getElementById('wpForceTxt');
  var pct=score*20;
  var col=pct<=40?'#c0392b':(pct<=60?'#e67e22':(pct<=80?'#f1c40f':'#28a745'));
  var lbl=pct<=40?'Faible':(pct<=60?'Moyen':(pct<=80?'Bon':'Excellent'));
  bar.style.width=pct+'%'; bar.style.background=col;
  txt.textContent='Force : '+lbl; txt.style.color=col;
}
function wpSubmit(){
  var actuel=document.getElementById('wpActuel').value;
  var nouveau=document.getElementById('wpNouveau').value;
  var confirm=document.getElementById('wpConfirm').value;
  if(!nouveau||!confirm){ Swal.fire({icon:'warning',title:'Champs requis',text:'Remplissez tous les champs.',confirmButtonColor:'#03224c'}); return; }
  if(nouveau!==confirm){ Swal.fire({icon:'warning',title:'Confirmation',text:'Les mots de passe ne correspondent pas.',confirmButtonColor:'#03224c'}); return; }
  var ok=nouveau.length>=8 && /[A-Z]/.test(nouveau) && /[a-z]/.test(nouveau) && /[0-9]/.test(nouveau) && /[^A-Za-z0-9]/.test(nouveau);
  if(!ok){ Swal.fire({icon:'warning',title:'Mot de passe trop faible',text:'Respectez tous les critères de sécurité.',confirmButtonColor:'#03224c'}); return; }
  var btn=document.getElementById('wpBtn'); btn.disabled=true;
  var fd=new URLSearchParams();
  fd.append('csrf',document.getElementById('wpCsrf').value);
  fd.append('actuel',actuel); fd.append('nouveau',nouveau); fd.append('confirm',confirm);
  fetch('update_weak_password.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:fd.toString()})
    .then(function(r){return r.json();})
    .then(function(d){
      btn.disabled=false;
      if(d.success){
        Swal.fire({icon:'success',title:'Mot de passe sécurisé',text:d.message,confirmButtonColor:'#03224c'})
          .then(function(){ $('#modalWeakPwd').modal('hide'); location.reload(); });
      } else { Swal.fire({icon:'error',title:'Erreur',text:d.message,confirmButtonColor:'#03224c'}); }
    })
    .catch(function(){ btn.disabled=false; Swal.fire({icon:'error',title:'Erreur réseau',confirmButtonColor:'#03224c'}); });
}
</script>
<?php endif; /* fin $__weak */ ?>