<?php

?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN">
<html>
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
  <meta name="description" content="" />
  <meta name="author" content="" />
  <title>Robert Daoust</title>

  <script type="text/javascript" src="https://code.jquery.com/jquery-1.9.1.js" ie.="" data-type=""></script>
  <script type="text/javascript" src="https://code.jquery.com/ui/1.9.2/jquery-ui.js"></script>
  <link rel="stylesheet" type="text/css" href="https://code.jquery.com/ui/1.9.2/themes/base/jquery-ui.css" />
  <link rel="stylesheet" type="text/css" href="https://cdnjs.cloudflare.com/ajax/libs/fullcalendar/2.3.0/fullcalendar.min.css" />
  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.9.0/moment.min.js"></script>
  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/fullcalendar/2.3.0/fullcalendar.min.js "></script>
  <script type="text/javascript" src="/assets/vendor5/bootstrap.bundle.min.js"></script>
  <link rel="stylesheet" type="text/css" href="/assets/vendor5/bootstrap.min.css" />
  <script type="text/javascript" src="https://unpkg.com/popper.js/dist/umd/popper.min.js"></script>
  <script type="text/javascript" src="https://unpkg.com/tooltip.js/dist/umd/tooltip.min.js"></script>
  <!-- Bootstrap 3.3.7 -->
  <link rel="stylesheet" href="/assets/vendor5/bootstrap.min.css" />
  <!-- Font Awesome -->
  <link rel="stylesheet" href="/assets/font-awesome/css/font-awesome.min.css" />
  <link rel="stylesheet" href="/assets/bower_components/font-awesome/css/font-awesome.min.css" />
  <!-- Ionicons -->
  <link rel="stylesheet" href="/assets/Ionicons/css/ionicons.min.css" />
  <!-- fullCalendar -->
  <link rel="stylesheet" href="/assets/fullcalendar/dist/fullcalendar.min.css" />
  <link rel="stylesheet" href="/assets/fullcalendar/dist/fullcalendar.print.min.css" media="print" />
  <!-- Theme style -->
  <link rel="stylesheet" href="/assets/css/AdminLTE.css" />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,600,700,300italic,400italic,600italic" />
  <!-- Bootstrap 3.3.7 -->
  <link rel="stylesheet" href="/assets/vendor5/bootstrap.min.css" />
  <!-- Font Awesome -->
  <link rel="stylesheet" href="/assets/bower_components/font-awesome/css/font-awesome.min.css" />
  <!-- Ionicons -->
  <link rel="stylesheet" href="/assets/bower_components/Ionicons/css/ionicons.min.css" />
  <!-- AdminLTE Skins. Choose a skin from the css/skins
       folder instead of downloading all of them to reduce the load. -->
  <!-- Morris chart -->
  <link rel="stylesheet" href="/assets/bower_components/morris.js/morris.css" />
  <!-- jvectormap -->
  <link rel="stylesheet" href="/assets/bower_components/jvectormap/jquery-jvectormap.css" />
  <!-- Date Picker -->
  <link rel="stylesheet" href="/assets/bower_components/bootstrap-datepicker/dist/css/bootstrap-datepicker.min.css" />
  <!-- Daterange picker -->
  <link rel="stylesheet" href="/assets/bower_components/bootstrap-daterangepicker/daterangepicker.css" />
  <!-- bootstrap wysihtml5 - text editor -->
  <link rel="stylesheet" href="/assets/plugins/bootstrap-wysihtml5/bootstrap3-wysihtml5.min.css" />
  <link rel="stylesheet" href="/assets/plugins/iCheck/all.css" />
  <style>
    .popover-title{
      background: darkblue;
      color: white;
      font-weight:bold;
      min-width: 200px;
    }
    .popover-content{
      background: lightgray;
      color: darkblue;
      min-width: 200px;
    }
    /* Infobulle « mot de passe sécurisé » du champ nouveau mot de passe */
    .mdp-regles { list-style: none; margin: 0; padding-left: 0; text-align: left; font-size: 14px; }
    .mdp-regles li { padding: 2px 0; color: #333; }
    .mdp-regles li::before { content: "\2717\00a0"; color: #c62828; font-weight: bold; }
    .mdp-regles li.ok::before { content: "\2713\00a0"; color: #2e7d32; }
    .popover-header.mdp-ok { color: #2e7d32; font-weight: bold; }
    .mdp-genere { margin-top: 8px; }
    .mdp-genere code { display: block; font-size: 15px; letter-spacing: 1px; word-break: break-all; background: #f5f5f5; padding: 6px 8px; border-radius: 4px; color: #111; }
    .mdp-outils { margin-top: 8px; display: flex; gap: 6px; }
    .mdp-note { margin-top: 4px; font-size: 12px; color: #666; }
        /* AdminLTE centre .login-box (margin:auto) a 360px — on
           elargit le conteneur et le corps ensemble pour la mise en
           page libelle + champ sur deux colonnes. */
        .login-box {
  width: 700px;
  max-width: 95%;
}
        .login-box-body,
.register-box-body {
  background: #fff;
  padding: 20px;
  border-top: 0;
  color: #666;
  width:700px;
  max-width: 100%;
}
.login-box-body .form-control-feedback,
.register-box-body .form-control-feedback {
  color: #777;
}
  </style>
  <script type='text/javascript'>
    function ConfirmeLoad(Route)
    {
        $("#td_" + Route).css("background-color","#80FF9F");
        $("#chk_" + Route).css("background-color","#80FF9F");
    }
    $(document).ready(function () {
        $('[data-bs-toggle="popover"]').popover();
    });
  </script>
</head>
<body class="hold-transition login-page">
  <div class="login-box">
    <div class="login-logo" style="margin-left: 0; text-align: center;">
      <img src="/assets/img/logo.png" width="250" style="display: block; margin: 0 auto;" />
    </div>
    <!-- /.login-logo -->
    <div class="login-box-body">
      <p class="login-box-msg"><?php echo gv_lang('changepass_reinitialise');?></p>
      <?php if (! empty($erreur)): ?>
        <p style="color:red; text-align:center;"><?= esc($erreur) ?></p>
      <?php endif; ?>

      <form  method="post">
        <div class="form-group  has-feedback"></div>
        <div style="display:<?php echo (($from == 2)? 'none' : 'block');?>"  class="form-group">
          <div class="col-sm-4 col-12 control-label">
            <?php echo gv_lang('inscription_adresse_courriel');?>
          </div>
          <div class="col-sm-7 col-12 input-group champ-acces">
            <span class="input-group-text" style="width:50px; background-color:#009ddc; color:#FFF;">@</span>
            <input type="email" class="form-control" name="email" id="email" value="<?php echo ($email ?? '');?>" placeholder="<?php echo gv_lang('inscription_adresse_courriel');?>" />
          </div>

        </div>
        <div style="display:<?php echo (($from == 2)? 'none' : 'block');?>" class="form-group">
          <div class="col-sm-4 col-12 control-label">
            <?php echo gv_lang('changepass_passw_now');?>
          </div>
          <div class="col-sm-7 col-12 input-group champ-acces">
            <span class="input-group-text" style="width:50px; background-color:#009ddc; color:#FFF;">?</span>
            <input type="password" class="form-control" name="passchange" onblur="ValidOldPassW()" id="passchange" value="" placeholder="<?php echo gv_lang('changepass_passw_now');?>" autocomplete="new-password" />
            <div class="col-sm-4 col-12 control-label"></div>
            <div class="col-sm-7 col-12 input-group">

              <div id="divValidOld" style="display:none;">
                <p style="font-size:small;color:red; ">
                  <?php echo gv_lang('changepass_infovalidoldpass');?>
                </p>
              </div>
            </div>
          </div>

        </div>
        <div class="form-group">
          <div class="col-sm-4 col-12 control-label">
            <?php echo gv_lang('changepass_passw_new');?>
          </div>
          <div class="col-sm-7 col-12 input-group champ-acces">
            <span class="input-group-text" style="width:50px; background-color:#009ddc; color:#FFF;">?</span>
            <input type="password" class="form-control" name="passnew" id="passnew" onblur="ValidStrongPassW()" value="" placeholder="<?php echo gv_lang('changepass_passw_new');?>" autocomplete="new-password" />
            <div class="help-block with-errors"></div>
          </div>
          <div class="col-sm-4 col-12 control-label"></div>
          <div class="col-sm-7 col-12" style="margin-top:4px;">
            <p style="font-size:small; color:#777; margin-bottom:4px;">
              <?php echo gv_lang('changepass_infovalidpass');?>
            </p>
          </div>
          <div class="col-sm-4 col-12 control-label"></div>
          <div class="col-sm-7 col-12 input-group">

            <div id="divValidStrong" style="display:none;">
              <p style="font-size:small;color:red; ">
                <?php echo gv_lang('changepass_infovalidpass');?>
              </p>
            </div>
          </div>
        </div>
        <div class="form-group">
          <div class="col-sm-4 col-12 control-label">
            <?php echo gv_lang('inscription_valide_passw');?>
          </div>
          <div class="col-sm-7 col-12 input-group champ-acces">
            <span class="input-group-text" style="width:50px; background-color:#009ddc; color:#FFF;">!</span>
            <input type="password" class="form-control" name="passconf" id="passconf" placeholder="<?php echo gv_lang('inscription_valide_passw');?>" onblur="VerifIsSame()" data-match="#passnew" data-match-error="<?php echo gv_lang('inscription_erreur_passw');?>" autocomplete="new-password" />
          </div>
          <div class="col-sm-4 col-12 control-label"></div>
          <div class="col-sm-7 col-12 input-group">

            <div id="divValidSame" style="display:none;">
              <p style="font-size:small;color:red; ">
                <?php echo gv_lang('changepass_nonidentique');?>
              </p>
            </div>
          </div>
        </div>
        <div class="form-group">
          <div class="col-sm-4 col-12 control-label"></div>
          <div class="col-sm-7 col-12 input-group champ-acces">

            <button type="button" id="btnSubmit" onclick="SubmitChangePass()" class="btn btn-primary d-block w-100 btn-flat" style="width:300px;" disabled>
              <?php echo gv_lang('changepass_send');?>
            </button>
          </div>
        </div>
      </form>

    </div>
    <!-- /.login-box-body -->
  </div>
  <!-- /.login-box -->

  <!-- jQuery 3 -->
  <script src="/assets/bower_components/jquery/dist/jquery.min.js"></script>
  <!-- Bootstrap 3.3.7 -->
  <script src="/assets/vendor5/bootstrap.bundle.min.js"></script>
  <!-- iCheck -->
  <script src="/assets/plugins/iCheck/icheck.min.js"></script>
  <script>
    $(document).ready(function() {
        $('input').attr('autocomplete', 'off');
      });
		$(function () {
			$('input').iCheck({
				checkboxClass: 'icheckbox_square-blue',
				radioClass: 'iradio_square-blue',
				increaseArea: '20%' /* optional */
			});
    });
    // Infobulle « mot de passe sécurisé » : les règles sont vérifiées au fil
    // de la saisie (même règle que le serveur : au moins 10 caractères,
    // un chiffre, un caractère spécial).
    (function () {
      var champ = document.getElementById('passnew');
      if (!champ || !window.bootstrap) { return; }
      var genere = null;
      var regles = [
        ['au moins 10 caractères', function (v) { return v.length >= 10; }],
        ['au moins un chiffre', function (v) { return /[0-9]/.test(v); }],
        ['au moins un caractère spécial', function (v) { return /[^A-Za-z0-9]/.test(v); }]
      ];
      function hasardIndex(n) {
        var t = new Uint32Array(1);
        window.crypto.getRandomValues(t);
        return t[0] % n;
      }
      function hasard(choix) { return choix[hasardIndex(choix.length)]; }
      function creer() {
        // 16 caractères pris dans les 4 classes (sans les caractères
        // ambigus O/0, I/l) : toujours conforme aux trois règles.
        var classes = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '!@%*+-?_='];
        var tous = classes.join(''), mdp = classes.map(hasard);
        while (mdp.length < 16) { mdp.push(hasard(tous)); }
        for (var i = mdp.length - 1; i > 0; i--) {
          var j = hasardIndex(i + 1), tmp = mdp[i];
          mdp[i] = mdp[j]; mdp[j] = tmp;
        }
        return mdp.join('');
      }
      function etat() {
        var v = champ.value, tout = true, html = '<ul class="mdp-regles">';
        regles.forEach(function (r) {
          var ok = r[1](v);
          tout = tout && ok;
          html += '<li class="' + (ok ? 'ok' : 'ko') + '">' + r[0] + '</li>';
        });
        html += '</ul>';
        if (genere !== null && v === genere) {
          html += '<div class="mdp-genere"><code>' + genere + '</code>' +
            '<div class="mdp-note">Notez-le maintenant : il ne sera plus affiché.</div></div>';
        }
        html += '<div class="mdp-outils"><button type="button" class="btn btn-sm btn-secondary mdp-generer">Générer</button>';
        if (genere !== null && v === genere) {
          html += '<button type="button" class="btn btn-sm btn-outline-primary mdp-copier">Copier</button>';
        }
        return { html: html + '</div>', tout: tout };
      }
      var pop = new bootstrap.Popover(champ, {
        html: true,
        trigger: 'manual',
        placement: 'right',
        container: 'body',
        title: 'Mot de passe sécurisé',
        content: function () { return etat().html; }
      });
      // Ce build de Bootstrap ne fournit pas getTipElement() publique :
      // l'élément est accessible via pop.tip une fois l'infobulle ouverte.
      function tipEl() { return pop.tip || document.querySelector('.popover'); }
      function rafraichir() {
        var e = etat(), tip = tipEl();
        if (!tip) { return; }
        var corps = tip.querySelector('.popover-body'), tete = tip.querySelector('.popover-header');
        if (corps) { corps.innerHTML = e.html; }
        if (tete) {
          tete.textContent = e.tout ? 'Mot de passe sécurisé' : 'Mot de passe à renforcer';
          tete.classList.toggle('mdp-ok', e.tout);
        }
      }
      function appliquer() {
        genere = creer();
        champ.value = genere;
        var conf = document.getElementById('passconf');
        if (conf) { conf.value = genere; }
        rafraichir();
        if (typeof ValidStrongPassW === 'function') { ValidStrongPassW(); }
        if (typeof VerifIsSame === 'function') { VerifIsSame(); }
      }
      function copier(bouton) {
        var fin = function () {
          bouton.textContent = 'Copié !';
          setTimeout(function () { bouton.textContent = 'Copier'; }, 1500);
        };
        var secours = function () {
          var zone = document.createElement('textarea');
          zone.value = genere;
          document.body.appendChild(zone);
          zone.select();
          document.execCommand('copy');
          document.body.removeChild(zone);
          fin();
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(genere).then(fin, secours);
        } else {
          secours();
        }
      }
      var cacheTimer = null;
      // ValidStrongPassW (onblur du champ) redonne le focus quand le mot
      // de passe est invalide : le focus annule le hide différé par blur.
      champ.addEventListener('focus', function () { clearTimeout(cacheTimer); pop.show(); rafraichir(); });
      champ.addEventListener('input', rafraichir);
      champ.addEventListener('blur', function () { cacheTimer = setTimeout(function () { pop.hide(); }, 150); });
      // L'élément de l'infobulle n'existe qu'après son insertion dans le
      // DOM : les gestionnaires s'y attachent à l'événement « inserted ».
      champ.addEventListener('inserted.bs.popover', function () {
        var tip = tipEl();
        if (!tip || tip._mdpLie) { return; }
        tip._mdpLie = true;
        // Empêche le clic dans l'infobulle de faire perdre le focus au
        // champ (ce qui la refermerait avant le clic sur le bouton).
        tip.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
        tip.addEventListener('click', function (ev) {
          var b = ev.target.closest ? ev.target.closest('button') : null;
          if (!b) { return; }
          if (b.classList.contains('mdp-generer')) { appliquer(); }
          else if (b.classList.contains('mdp-copier')) { copier(b); }
        });
      });
    })();

    function VerifIsSame() {
      if ($('#passnew').val() != $('#passconf').val()) {
        $('#divValidSame').show();
      }
      else {
        $('#divValidSame').hide();
        var from = '<?php echo ($from ?? '');?>';
        if (from == '2') {
          $('#btnSubmit').prop("disabled", false);
        }
        else  if (($('#passchange').val() != '') && ($('#email').val() != '') && ($('#passnew').val() != '')) {
          $('#btnSubmit').prop("disabled", false);
        }
      }
    }
    function ValidStrongPassW() {
      var urlName = "/login/validstrong?password=" + encodeURIComponent($('#passnew').val());
		  $.ajax({
		  	async: false,
		  	type: "POST",
		  	url: urlName
      }).done(function (msg) {
        if (parseInt( msg ) == 0) {
          $('#divValidStrong').show();
          $('#passnew').focus();
          $('#passnew').select(); 
		  	}
        else {
          $('#divValidStrong').hide();
		  		//-------------------
		  	}
		  });
    }
    function ValidOldPassW() {
      var urlName = "/login/validold?password=" + encodeURIComponent($('#passchange').val()) + '&email=' + encodeURIComponent($('#email').val());
		  $.ajax({
		  	async: false,
		  	type: "POST",
		  	url: urlName
      }).done(function (msg) {
        if (parseInt( msg ) == 0) {
          $('#divValidOld').show();
          $('#passchange').focus();
          $('#passcha nge').select(); 
		  	}
        else {
          $('#divValidOld').hide();
          $('#passnew').focus();
          $('#passnew').select(); 
		  		//-------------------
		  	}
		  });
    }
    function SubmitChangePass() {
      var from = '<?php echo ($from ?? '');?>';
      var urlName = ''
      if (from == '2') {
        urlName = "/login/postchange?passnew=" + encodeURIComponent($('#passnew').val()) + '&email=' + encodeURIComponent($('#email').val());
      }
      else {
        urlName = "/login/postchange?passnew=" + encodeURIComponent($('#passnew').val()) + '&passchange=' + encodeURIComponent($('#passchange').val()) +
                          '&email=' + encodeURIComponent($('#email').val());
      }
      
      document.location = urlName;
    }
  </script>
</body>
</html>
