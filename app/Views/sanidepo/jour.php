<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Punch camion — Robert Daoust</title>
  <link rel="stylesheet" href="/assets/vendor5/bootstrap.min.css" />
  <style>
    body { background:#f4f6f9; padding:20px; }
    .wrap { max-width:860px; margin:0 auto; }
    .card { margin-bottom:16px; }
    .lbl { font-weight:bold; font-size:small; margin-bottom:2px; }
    .dep-row td { padding:4px; }
    .mat-badge { font-weight:bold; }
  </style>
</head>
<body>
<div class="wrap">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <img src="/assets/img/logo.png" alt="Robert Daoust" style="max-height:46px" />
    </div>
    <div class="text-end">
      <div class="fw-bold"><?= esc($nom ?? '') ?></div>
      <small><?= esc($ActiveDate ?? '') ?> &nbsp;|&nbsp; <a href="/sanidepo/logout">D&eacute;connexion</a></small>
    </div>
  </div>

  <!-- Camion : départ / retour -->
  <div class="card">
    <div class="card-header fw-bold">Camion</div>
    <div class="card-body">
      <div class="d-flex gap-2 align-items-end flex-wrap">
        <div style="min-width:220px">
          <div class="lbl">Camion</div>
          <select class="form-select fw-bold" id="selCamion">
            <?= $camions ?? '' ?>
          </select>
        </div>
        <div>
          <div class="lbl">H/d&eacute;b</div>
          <input type="time" class="form-control" id="hreDeb" style="width:110px" />
        </div>
        <div>
          <div class="lbl">H/fin</div>
          <input type="time" class="form-control" id="hreFin" style="width:110px" />
        </div>
        <div>
          <button class="btn btn-primary" onclick="saveCamion()">Enregistrer</button>
        </div>
      </div>
      <div id="camMsg" class="mt-2 text-success fw-bold"></div>
    </div>
  </div>

  <!-- MAT à domper -->
  <div class="card border-danger" id="matCard" style="display:none">
    <div class="card-header fw-bold bg-danger text-white">MAT &agrave; domper</div>
    <div class="card-body">
      <div id="matInfo" class="mb-2 fw-bold text-danger"></div>
      <div class="d-flex gap-2 align-items-end flex-wrap">
        <div style="min-width:200px">
          <div class="lbl">D&eacute;potoir</div>
          <select class="form-select" id="matDep"></select>
        </div>
        <div>
          <div class="lbl">Poids (Ton.)</div>
          <input type="text" class="form-control" id="matTon" style="width:90px" />
        </div>
        <div>
          <div class="lbl">Photo du billet</div>
          <input type="file" class="form-control" id="matPhoto" accept="image/*" capture="environment" style="width:240px" />
        </div>
        <div>
          <button class="btn btn-danger fw-bold" onclick="saveDump()">Domper + ticket PDF</button>
        </div>
      </div>
      <div id="matMsg" class="mt-2 fw-bold"></div>
    </div>
  </div>

  <!-- Dépotoirs -->
  <div class="card">
    <div class="card-header fw-bold">D&eacute;potoirs</div>
    <div class="card-body" id="depBody">
      <em class="text-muted">Choisissez un camion.</em>
    </div>
  </div>
</div>

<script>
const DTE = <?= json_encode($ActiveDate ?? '') ?>;
let DEPS = [], DEPOTOIRES = [], MAT = null;

const matColor = { 'ORGANIQUE':'#b3e08e', 'RECYCLAGE':'#8ec9e0', 'CENDRES':'#d0d0d0' };

async function loadCam() {
  const cam = document.getElementById('selCamion').value;
  document.getElementById('camMsg').textContent = '';
  const body = document.getElementById('depBody');
  if (!cam) { body.innerHTML = '<em class="text-muted">Choisissez un camion.</em>'; return; }
  const r = await fetch('/sanidepo/getCam/' + encodeURIComponent(cam) + '?dte=' + DTE);
  const j = await r.json();
  document.getElementById('hreDeb').value = (j.camionjour && j.camionjour.HreDeb !== '00:00:00') ? (j.camionjour.HreDeb || '').substr(0,5) : '';
  document.getElementById('hreFin').value = (j.camionjour && j.camionjour.HreFin !== '00:00:00') ? (j.camionjour.HreFin || '').substr(0,5) : '';
  DEPS = j.deps || [];
  MAT = j.mat || null;
  renderDeps();
  renderMat();
}

async function renderMat() {
  const card = document.getElementById('matCard');
  const msg = document.getElementById('matMsg');
  msg.textContent = '';
  if (!MAT) { card.style.display = 'none'; return; }
  await ensureDepotoires();
  document.getElementById('matDep').innerHTML = '<option value="">Choisir</option>' +
    DEPOTOIRES.map(n => `<option>${n}</option>`).join('');
  const since = (MAT.datestart || '').substr(0, 10);
  document.getElementById('matInfo').textContent =
    'Ce camion transporte du ' + (MAT.TypeDechet || 'matériel') + ' depuis le ' + since +
    ' — dernier ramassage non dompé. Il doit aller le vider.';
  card.style.display = 'block';
}

async function saveDump() {
  const cam = document.getElementById('selCamion').value;
  const msg = document.getElementById('matMsg');
  if (!cam || !MAT) return;
  if (!document.getElementById('matDep').value) { msg.textContent = 'Choisissez un dépotoir.'; return; }
  const fd = new FormData();
  fd.append('camion', cam);
  fd.append('idsuivi', MAT.id);
  fd.append('depotoire', document.getElementById('matDep').value);
  fd.append('tonnage', document.getElementById('matTon').value);
  const ph = document.getElementById('matPhoto');
  if (ph.files[0]) fd.append('photo', ph.files[0]);
  const r = await fetch('/sanidepo/saveDump', { method:'POST', body: fd });
  const j = await r.json();
  if (j.ok) {
    msg.className = 'mt-2 fw-bold text-success';
    msg.innerHTML = 'Enregistré — ticket PDF : <a href="' + j.ticket + '" target="_blank">voir le billet</a>';
    MAT = null;
    setTimeout(loadCam, 1200);
  } else {
    msg.className = 'mt-2 fw-bold text-danger';
    msg.textContent = j.error || 'Erreur';
  }
}

async function ensureDepotoires() {
  if (DEPOTOIRES.length) return;
  const r = await fetch('/sanidepo/depotoires');
  DEPOTOIRES = await r.json();
}

async function renderDeps() {
  await ensureDepotoires();
  const body = document.getElementById('depBody');
  if (!DEPS.length) { body.innerHTML = '<em class="text-muted">Aucun d&eacute;potoir ce jour pour ce camion.</em>'; return; }
  let h = '<table class="w-100"><tr class="lbl"><td>D&eacute;potoir</td><td>Ville</td><td>H/d&eacute;b</td><td>H/fin</td><td>Ton.</td><td>Mat.</td><td></td></tr>';
  for (const d of DEPS) {
    h += `<tr class="dep-row">
      <td><select class="form-select form-select-sm" id="dep_${d.id}">` +
      `<option value="">Choisir</option>` +
      DEPOTOIRES.map(n => `<option ${d.Depotoire===n?'selected':''}>${n}</option>`).join('') +
      `</select></td>
      <td class="small">${d.NomVille || ''}</td>
      <td><input type="time" class="form-control form-control-sm" id="dd_${d.id}" value="${(d.debut||'').substr(0,5)}" /></td>
      <td><input type="time" class="form-control form-control-sm" id="df_${d.id}" value="${(d.fin||'').substr(0,5)}" /></td>
      <td><input type="text" class="form-control form-control-sm" id="tn_${d.id}" value="${(d.Tonnage||'').toString().replace('.',',')}" style="width:80px" /></td>
      <td><span class="mat-badge" style="background-color:${matColor[d.TypeDeProduit]||'#eee'};padding:4px 8px">${d.TypeDeProduit||''}</span></td>
      <td><button class="btn btn-success btn-sm" onclick="saveDep(${d.id})">✓</button></td>
    </tr>`;
  }
  body.innerHTML = h + '</table>';
}

async function saveCamion() {
  const cam = document.getElementById('selCamion').value;
  if (!cam) return;
  const r = await fetch('/sanidepo/saveCamion', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({ camion: cam, dte: DTE, HreDeb: document.getElementById('hreDeb').value, HreFin: document.getElementById('hreFin').value }) });
  const j = await r.json();
  document.getElementById('camMsg').textContent = j.ok ? 'Enregistré.' : (j.error || 'Erreur');
}

async function saveDep(id) {
  const r = await fetch('/sanidepo/saveDep', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({ id: id, debut: document.getElementById('dd_'+id).value, fin: document.getElementById('df_'+id).value,
      tonnage: document.getElementById('tn_'+id).value, depotoire: document.getElementById('dep_'+id).value }) });
  const j = await r.json();
  if (j.ok) { const b = document.querySelector(`#dep_${id}`); if (b) b.classList.add('border-success'); setTimeout(()=>b && b.classList.remove('border-success'), 1500); }
  else alert(j.error || 'Erreur');
}

document.getElementById('selCamion').addEventListener('change', loadCam);
if (document.getElementById('selCamion').value) loadCam();
</script>
</body>
</html>
