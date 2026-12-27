<?php

// Double authentification du compte connecté.
// $actif, $secret?, $uriQr?, $nom, $erreur, $succes, $codesSecours, $privilege?
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Double authentification</title>
  <link rel="stylesheet" href="<?= esc(base_url('assets/vendor5/bootstrap.min.css')) ?>">
  <style>
    body { padding: 118px 18px 24px; background: #f4f6f9; }
    .code-saisie { text-align: center; font-size: 24px; letter-spacing: .3em; font-family: monospace; }
    @media (max-width: 575px) { body { padding-top: 190px; } }
  </style>
</head>
<body>
  <nav class="navbar navbar-dark bg-dark fixed-top">
    <button type="button" class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#myNavbar">
      <span class="navbar-toggler-icon"></span>
    </button>
    <?php
    switch ($privilege ?? 0)
    {
      case 1:
      case 6:
        echo view('sections/menu_bureau');
        break;
      default:
        echo view('sections/menu');
    }
    ?>
    <span class="navbar-text text-white ms-3">Double authentification</span>
  </nav>

  <main class="container" style="max-width: 880px;">
    <h1 class="h3 mb-1">Double authentification</h1>
    <p class="text-muted mb-4">
      Compte : <strong><?= esc($nom) ?></strong>
      &nbsp;—&nbsp;
      <a href="<?= esc(base_url('admin')) ?>">Retour au tableau de bord</a>
    </p>

    <?php if ($erreur !== ''): ?>
      <div class="alert alert-danger" role="alert"><?= esc($erreur) ?></div>
    <?php endif; ?>
    <?php if ($succes !== ''): ?>
      <div class="alert alert-success" role="alert"><?= esc($succes) ?></div>
    <?php endif; ?>
    <?php if ($codesSecours !== []): ?>
      <div class="alert alert-warning" role="alert">
        <strong>Vos codes de secours — conservez-les hors de ce téléphone.</strong>
        Chacun ne fonctionne qu'une seule fois, si vous perdez l'accès à votre application d'authentification.
        Ils ne seront plus affichés.
        <div class="row g-2 mt-2">
          <?php foreach ($codesSecours as $code): ?>
            <div class="col-6 col-sm-3"><code class="d-block bg-white border rounded px-2 py-1 text-center fs-5"><?= esc($code) ?></code></div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if (! $actif && $secret !== ''): ?>
      <div class="alert alert-info" role="alert">
        Votre compte demande déjà un <strong>code envoyé par courriel</strong> à chaque connexion.
        Enregistrez une application d'authentification pour recevoir le code sur votre téléphone à la place —
        plus rapide et fonctionne même sans accès à votre boîte courriel.
      </div>

      <section class="card mb-3">
        <div class="card-body">
          <h2 class="h5 card-title">1. Enregistrer l'application</h2>
          <p class="card-text">Sur votre téléphone, ouvrez Google Authenticator, Microsoft Authenticator, Aegis ou FreeOTP,
            puis choisissez « Ajouter un compte » et « Scanner un code QR ».</p>
          <div class="d-flex flex-wrap align-items-center gap-3">
            <div id="qr2fa" class="bg-white p-2 border rounded align-self-center"></div>
            <div class="flex-grow-1">
              <p class="small text-muted mb-1">Impossible de scanner ? Saisissez cette clé manuellement
                (mode « basé sur le temps », 6 chiffres) :</p>
              <code class="d-block bg-light border rounded px-3 py-2 break-all user-select-all"><?= esc($secret) ?></code>
            </div>
          </div>
        </div>
      </section>

      <section class="card">
        <div class="card-body">
          <h2 class="h5 card-title">2. Valider</h2>
          <form action="<?= esc(gv_url() . 'admin/securite') ?>" method="post" autocomplete="off">
            <input type="hidden" name="action" value="activer">
            <p class="card-text">Saisissez le code à 6 chiffres affiché par l'application pour confirmer.</p>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <input type="text" class="form-control code-saisie" style="max-width: 220px" name="code" id="code"
                     inputmode="numeric" autocomplete="one-time-code" placeholder="123 456" required autofocus>
              <button type="submit" class="btn btn-primary">Utiliser l'application pour les codes</button>
            </div>
          </form>
        </div>
      </section>
    <?php else: ?>
      <section class="card">
        <div class="card-body">
          <p class="fs-5 mb-1"><span class="badge bg-success me-1">Actif</span> Double authentification active sur votre compte</p>
          <p class="card-text">Un code à 6 chiffres de votre application d'authentification est demandé à chaque connexion.</p>

          <form action="<?= esc(gv_url() . 'admin/securite') ?>" method="post" autocomplete="off"
                class="d-flex flex-wrap align-items-center gap-2 border-top pt-3 mt-3">
            <input type="hidden" name="action" value="codes">
            <label class="flex-grow-1" for="code-codes">Générer de nouveaux codes de secours <span class="text-muted small">(les anciens sont annulés)</span></label>
            <input type="text" class="form-control code-saisie" style="max-width: 200px" name="code" id="code-codes"
                   inputmode="numeric" autocomplete="off" placeholder="Code actuel" required>
            <button type="submit" class="btn btn-outline-secondary">Régénérer</button>
          </form>

          <form action="<?= esc(gv_url() . 'admin/securite') ?>" method="post" autocomplete="off"
                class="d-flex flex-wrap align-items-center gap-2 border-top pt-3 mt-3"
                onsubmit="return confirm('Revenir aux codes envoyés par courriel ? Votre application ne servira plus. Continuer ?');">
            <input type="hidden" name="action" value="desactiver">
            <label class="flex-grow-1" for="code-desactiver">Revenir aux codes par courriel</label>
            <input type="text" class="form-control code-saisie" style="max-width: 200px" name="code" id="code-desactiver"
                   inputmode="numeric" autocomplete="off" placeholder="Code actuel" required>
            <button type="submit" class="btn btn-outline-danger">Désactiver</button>
          </form>
        </div>
      </section>
    <?php endif; ?>
  </main>

  <?php if ($uriQr !== null): ?>
    <script src="<?= esc(base_url('assets/vendor/qrcodejs/qrcode.min.js')) ?>"></script>
    <script>
      new QRCode(document.getElementById('qr2fa'), {
        text: <?= json_encode($uriQr) ?>,
        width: 180,
        height: 180,
        correctLevel: QRCode.CorrectLevel.M
      });
    </script>
  <?php endif; ?>
  <script src="<?= esc(base_url('assets/vendor5/bootstrap.bundle.min.js')) ?>"></script>
</body>
</html>
