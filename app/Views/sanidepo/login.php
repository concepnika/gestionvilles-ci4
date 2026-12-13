<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Robert Daoust — Punch</title>
  <link rel="stylesheet" href="/assets/vendor5/bootstrap.min.css" />
  <style>
    body { background:#f4f6f9; display:flex; align-items:center; justify-content:center; min-height:100vh; }
    .login-card { background:#fff; border-radius:8px; box-shadow:0 2px 12px rgba(0,0,0,.15); padding:30px; width:100%; max-width:420px; }
    .login-logo { text-align:center; margin-bottom:20px; }
    .login-logo img { max-width:100%; height:auto; }
    .msg-err { border:2px solid red; color:#c0392b; padding:6px 10px; margin-bottom:12px; font-size:small; }
  </style>
</head>
<body>
  <div class="login-card">
    <div class="login-logo">
      <img src="/assets/img/logo.png" alt="Robert Daoust" />
    </div>
    <?php if (($msgerror ?? '') !== '') : ?>
      <div class="msg-err"><?= $msgerror ?></div>
    <?php endif; ?>
    <p class="text-center mb-3">Connectez-vous pour d&eacute;buter votre session</p>
    <form action="/sanidepo/login" method="post">
      <div class="mb-3">
        <label class="form-label fw-bold" for="code">Code usager</label>
        <select class="form-select" id="code" name="code" required>
          <option value="" selected>Choisir</option>
          <?= $chauffeurs ?? '' ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label fw-bold" for="password">Mot de passe</label>
        <input type="password" class="form-control" id="password" name="password" autocomplete="off" required />
      </div>
      <button type="submit" class="btn btn-primary w-100 fw-bold">Se connecter</button>
    </form>
  </div>
</body>
</html>
