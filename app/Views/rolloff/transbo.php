<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Transbordements</title>
  <link rel="stylesheet" href="<?= esc(base_url('assets/vendor5/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= esc(base_url('assets/vendor5/glyphicons.css')) ?>">
  <link rel="stylesheet" href="<?= esc(base_url('assets/font-awesome/css/font-awesome.min.css')) ?>">
  <style>
    body { padding: 118px 18px 24px; background: #f4f6f9; }
    .transbo-header { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:18px; }
    .transbo-grid { display:grid; grid-template-columns: minmax(0, 1fr) minmax(320px, .9fr); gap:18px; }
    .transbo-card { background:#fff; border:1px solid #d5d9de; border-radius:5px; padding:16px; overflow-x:auto; }
    .transbo-card h2 { font-size:1.35rem; margin:0 0 16px; }
    .drop-target { min-width:155px; padding:8px; border:1px dashed transparent; border-radius:4px; }
    .drop-target.drag-over { border-color:#198754; background:#e8f5ed; }
    .draggable-box { cursor:grab; white-space:nowrap; }
    tr.draggable-row { cursor:grab; user-select:none; }
    tr.draggable-row:active { cursor:grabbing; }
    .transbo-actions { display:flex; gap:6px; flex-wrap:wrap; }
    dialog { border:0; border-radius:6px; box-shadow:0 8px 32px #0005; width:min(760px, calc(100vw - 24px)); max-height:calc(100vh - 32px); padding:0; }
    dialog::backdrop { background:#0007; }
    .dialog-content { padding:20px; overflow:auto; max-height:calc(100vh - 32px); }
    .dialog-header { display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #ddd; margin-bottom:16px; }
    .dialog-header h2 { font-size:1.35rem; }
    @media (max-width: 900px) { .transbo-grid { grid-template-columns:1fr; } }
  </style>
</head>
<body data-base-url="<?= esc(rtrim(base_url(), '/')) ?>/" data-has-weight="<?= $hasWeight ? '1' : '0' ?>"
      data-commande-url="<?= esc('https://' . env('database.remote.hostname', 'www.rdfroutes.com') . '/bureau/commandes/rolloff?idcommande=0&idclient=12958&dateactive=' . $ActiveDate . '&idtransbo=', 'attr') ?>">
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
    <span class="navbar-text text-white ms-3">Transbordements</span>
  </nav>

  <main class="container-fluid">
    <div class="transbo-header">
      <h1 class="h3 mb-0">Gestion des transbordements</h1>
      <a class="btn btn-outline-secondary" href="<?= esc(base_url('admin')) ?>">Retour au tableau de bord</a>
    </div>
    <p class="text-muted">Base de données : rdfroutes_daoust — <span id="activeDate"><?= esc($ActiveDate) ?></span></p>
    <?php if (! $hasWeight): ?><div class="alert alert-info" role="alert">Le tonnage est conservé localement (colonne <code>transbo_lignes.poids</code> absente de la base distante). Les transferts, montants et tonnages restent utilisables.</div><?php endif; ?>

    <div class="transbo-grid">
      <section class="transbo-card">
        <h2>Transferts actifs</h2>
        <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
          <label for="newWasteType" class="form-label mb-0">Ajouter un type de déchet</label>
          <select class="form-select" id="newWasteType" style="max-width:280px">
            <option value="">Choisir un type de déchet</option>
            <?php foreach ($wasteTypes as $key => $label): ?>
              <option value="<?= esc($key) ?>"><?= esc($label) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="btn btn-primary" onclick="createTransfer()">Ajouter</button>
        </div>
        <div class="table-responsive">
          <table class="table table-bordered table-striped align-middle">
            <thead><tr><th>Type de déchet</th><th>Contenant dédié</th><th>Items</th><?php if ($hasWeight): ?><th>Tonnage (t)</th><?php endif; ?><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($transfers as $transfer): ?>
              <tr>
                <td class="drop-target" data-transfer-id="<?= (int) $transfer['id'] ?>" data-transfer-type="<?= esc($transfer['typedechet'], 'attr') ?>" ondragover="allowTransferDrop(event)" ondragleave="leaveTransferDrop(event)" ondrop="dropToTransfer(event, <?= (int) $transfer['id'] ?>)">
                  <strong><?= esc($transfer['typedechet']) ?></strong>
                </td>
                <td>
                  <select class="form-select form-select-sm" onchange="setDedicatedBox(<?= (int) $transfer['id'] ?>, this.value)">
                    <option value="" <?= empty($transfer['boite']) ? 'selected' : '' ?>>Assigner un contenant</option>
                    <?php if (! empty($transfer['boite'])): ?>
                      <option value="<?= esc($transfer['boite'], 'attr') ?>" selected><?= esc($transfer['boite']) ?> (actuel)</option>
                    <?php endif; ?>
                    <?php foreach ($availableBoxes as $box): ?>
                      <option value="<?= esc($box['NoBoite'], 'attr') ?>"><?= esc($box['NoBoite']) ?> (<?= esc($box['TypeBoite']) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </td>
                <td class="text-center"><?= (int) $transfer['nb_lignes'] ?></td>
                <?php if ($hasWeight): ?><td class="text-end"><?= number_format((float) $transfer['tonnage'], 2, ',', ' ') ?></td><?php endif; ?>
                <td><div class="transbo-actions">
                  <button type="button" class="btn btn-sm btn-outline-primary" onclick="editTransfer(<?= (int) $transfer['id'] ?>)">Détails</button>
                  <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteTransfer(<?= (int) $transfer['id'] ?>)">Supprimer</button>
                </div></td>
              </tr>
            <?php endforeach; ?>
            <?php if ($transfers === []): ?><tr><td colspan="<?= $hasWeight ? 5 : 4 ?>" class="text-center text-muted">Aucun transfert actif.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="transbo-card">
        <h2>Camions à vider</h2>
        <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
          <label for="newTruck" class="form-label mb-0">Ajouter un camion</label>
          <select class="form-select" id="newTruck" style="max-width:280px">
            <option value="">Choisir un camion</option>
            <?php foreach ($trucks as $truck): ?>
              <option value="<?= esc($truck['NoCamion'], 'attr') ?>"><?= esc($truck['NoCamion']) ?> (<?= esc($truck['type_nom']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="btn btn-primary" onclick="addTruck()">Ajouter</button>
        </div>
        <div class="table-responsive">
          <table class="table table-bordered align-middle">
            <thead><tr><th>Camion</th><th>Matériau</th><th>Détail</th></tr></thead>
            <tbody id="truckRows">
              <?php foreach ($pendingTrucks as $truck): ?>
                <tr class="draggable-row" draggable="true" data-box="<?= esc($truck['boite'], 'attr') ?>" data-materiau="<?= esc((string) $truck['materiau'], 'attr') ?>" data-command-id="0" data-command-number="" data-weight="0" ondragstart="dragTransferBox(event)">
                  <td><span class="btn btn-info"><?= esc($truck['boite']) ?></span></td>
                  <td>Camion <?= esc($truck['type_nom']) ?><?= trim((string) $truck['materiau']) !== '' ? ' — ' . esc($truck['materiau']) : '' ?></td>
                  <td><button class="btn btn-sm btn-outline-danger" type="button" onclick="deletePendingTruck(<?= (int) $truck['id'] ?>)">Retirer</button></td>
                </tr>
              <?php endforeach; ?>
              <?php foreach ($matTrucks as $truck): ?>
                <tr class="draggable-row" draggable="true" data-box="CAM-<?= esc($truck['nocamion'], 'attr') ?>" data-materiau="<?= esc((string) $truck['TypeDechet'], 'attr') ?>" data-command-id="0" data-command-number="" data-weight="<?= esc((string) $truck['QteDechet'], 'attr') ?>" ondragstart="dragTransferBox(event)">
                  <td><span class="btn btn-warning"><?= esc($truck['nocamion']) ?></span></td>
                  <td>Camion <?= esc($truck['type_nom']) ?><?= trim((string) $truck['TypeDechet']) !== '' ? ' — ' . esc($truck['TypeDechet']) : '' ?></td>
                  <td>depuis <?= esc(substr((string) $truck['datestart'], 0, 10)) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if ($pendingTrucks === [] && $matTrucks === []): ?><tr><td colspan="3" class="text-center text-muted">Aucun camion à vider.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
        <p class="small text-muted mb-0">Glissez un camion sur le type de déchet correspondant. <?= $hasWeight ? 'Le poids et le montant seront demandés.' : 'Le montant sera demandé.' ?></p>
      </section>
    </div>
  </main>

  <dialog id="dropDialog">
    <div class="dialog-content">
      <div class="dialog-header"><h2>Ajouter au transfert : <span id="dropType"></span></h2><button class="btn-close" type="button" onclick="closeDialog('dropDialog')" aria-label="Fermer"></button></div>
      <input type="hidden" id="dropTransferId"><input type="hidden" id="dropBox"><input type="hidden" id="dropCommandId">
      <div class="mb-3"><label class="form-label">Contenant</label><input id="dropBoxLabel" class="form-control" readonly></div>
      <input type="hidden" id="dropCommandLabel">
      <div class="mb-3" id="dropVillesBlock" style="display:none">
        <label class="form-label">Poids par ville (tonnes) — ramassage du <span id="dropVillesDate"></span></label>
        <div id="dropVillesList"></div>
      </div>
      <div class="mb-3" id="dropWeightBlock"><label class="form-label">Poids approximatif (tonnes)</label><input id="dropWeight" class="form-control" inputmode="decimal"></div>
      <div class="mb-3"><label class="form-label">Montant ($) pour cette boîte</label><input id="dropAmount" class="form-control" value="150,00" inputmode="decimal"></div>
      <div class="d-flex justify-content-end gap-2"><button class="btn btn-secondary" type="button" onclick="closeDialog('dropDialog')">Annuler</button><button class="btn btn-primary" type="button" onclick="saveTransferLine()">Confirmer</button></div>
    </div>
  </dialog>

  <dialog id="editDialog">
    <div class="dialog-content">
      <div class="dialog-header"><h2>Détails du transfert</h2><button class="btn-close" type="button" onclick="closeDialog('editDialog')" aria-label="Fermer"></button></div>
      <input type="hidden" id="editTransferId">
      <div class="row g-2 mb-3">
        <div class="col-md-6"><label class="form-label" for="editDedicatedBox">Boîte TRANS_BO</label><select class="form-select" id="editDedicatedBox" onchange="setDedicatedBox(Number(document.getElementById('editTransferId').value), this.value)"><option value="">Assigner un contenant</option><?php foreach ($availableBoxes as $box): ?><option value="<?= esc($box['NoBoite'], 'attr') ?>"><?= esc($box['NoBoite']) ?> (<?= esc($box['TypeBoite']) ?>)</option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label" for="editWasteType">Déchets TRANS_BO</label><select class="form-select" id="editWasteType" onchange="updateTransferType()"><?php foreach ($wasteTypes as $key => $label): ?><option value="<?= esc($key) ?>"><?= esc($label) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="table-responsive"><table class="table table-bordered align-middle"><thead><tr><th>Contenant</th><th>Matériau</th><th>Montant ($)</th><?php if ($hasWeight): ?><th>Poids (t)</th><?php endif; ?><th></th></tr></thead><tbody id="transferLines"></tbody><tfoot id="transferTotals"></tfoot></table></div>
      <p class="text-center mb-2">Après avoir validé vos informations :<br>
        <button class="btn btn-success btn-lg" type="button" onclick="openCommandeForm()">Cliquez pour créer la commande</button></p>
      <div class="border border-danger rounded p-2 mb-2">
        <strong class="text-danger">Supprimer ce transbordement</strong>
        <p class="small mb-2">Vous devez retirer toutes les lignes avant de pouvoir le supprimer.</p>
        <button class="btn btn-danger btn-sm" type="button" onclick="deleteTransfer(Number(document.getElementById('editTransferId').value))">Supprimer</button>
      </div>
      <div class="d-flex justify-content-end"><button class="btn btn-secondary" type="button" onclick="closeDialog('editDialog')">Fermer</button></div>
    </div>
  </dialog>

  <script src="<?= esc(base_url('assets/vendor5/bootstrap.bundle.min.js')) ?>"></script>
  <script src="<?= esc(base_url('assets/js/transbo.js?v=' . (string) filemtime(FCPATH . 'assets/js/transbo.js'))) ?>"></script>
</body>
</html>
