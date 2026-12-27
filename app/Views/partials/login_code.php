<?php

// $destination : courriel masqué (s••••@domaine.tld)
// $error       : message d'erreur de la dernière saisie ('' si aucun)
// $succes      : message de confirmation d'un renvoi ('' si aucun)
?>
<!DOCTYPE HTML>
<html lang="fr">
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Robert Daoust</title>
  <link rel="stylesheet" type="text/css" href="/assets/vendor5/bootstrap.min.css" />
  <link rel="stylesheet" type="text/css" href="/assets/vendor5/glyphicons.css" />
  <link rel="stylesheet" type="text/css" href="/assets/css/AdminLTE.css" />
</head>
<body class="hold-transition login-page">
  <div class="login-box" style="width:400px;">
    <div class="login-logo">
      <img width="400" src="/assets/img/logo.png" alt="Robert Daoust" />
    </div>
    <div class="login-box-body">
      <h2 style="text-align:center;color:orange;font-weight:900">Gestion des villes</h2>
      <p class="login-box-msg" style="margin-top:10px; font-weight:bold">Vérification en deux étapes</p>
      <p class="login-box-msg">Nous venons de vous envoyer un <strong>code à 6 chiffres</strong>
        dans votre courriel <strong><?php echo esc($destination); ?></strong>.
        Entrez-le ci-dessous pour terminer votre connexion.</p>

      <form action="/login/code" method="post" autocomplete="off">
        <div class="form-group has-feedback">
          <input type="text" class="form-control" id="code" name="code" inputmode="numeric"
                 autocomplete="one-time-code" placeholder="123 456" required autofocus maxlength="6"
                 style="text-align:center;font-size:26px;letter-spacing:0.35em;font-family:monospace" />
          <span class="glyphicon glyphicon-lock form-control-feedback"></span>
        </div>
        <div style="border-color:red; border:double;padding-left:4px;display:<?php echo ($error !== '') ? 'block' : 'none'; ?>;">
          <label style="font-size:small;color:darksalmon;"><?php echo esc($error); ?></label>
        </div>
        <div style="border-color:green; border:double;padding-left:4px;display:<?php echo ($succes !== '') ? 'block' : 'none'; ?>;">
          <label style="font-size:small;color:seagreen;"><?php echo esc($succes); ?></label>
        </div>
        <div class="row" style="margin-top:10px;">
          <div class="col-12">
            <button type="submit" class="btn btn-primary d-block w-100 btn-flat">Vérifier</button>
          </div>
        </div>
      </form>

      <form action="/login/code/renvoyer" method="post" style="margin-top:12px;">
        <p class="text-center">
          <button type="submit" class="btn btn-link">Je n'ai rien reçu — envoyer un nouveau code</button>
        </p>
      </form>

      <p class="text-muted" style="font-size:small;text-align:center;">
        Le code est valide 10 minutes.
      </p>
      <p class="text-center">
        <a href="/admin/quitter">Annuler et revenir à la connexion</a>
      </p>
    </div>
  </div>
</body>
</html>
