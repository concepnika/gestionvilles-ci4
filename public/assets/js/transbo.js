'use strict';

const transboBaseUrl = document.body.dataset.baseUrl || '';
const transboHasWeight = document.body.dataset.hasWeight === '1';

async function transboRequest(path, method = 'GET', data = null) {
    const options = { method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (data !== null) {
        options.headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8';
        options.body = new URLSearchParams(data);
    }
    const response = await fetch(transboBaseUrl + path, options);
    // Session expirée : compatauth redirige vers /login et fetch suit la
    // redirection -> réponse HTML 200 au lieu de JSON.
    if (response.redirected) {
        throw new Error('Session expirée — rechargez la page pour vous reconnecter.');
    }
    const contentType = response.headers.get('content-type') || '';
    if (!contentType.includes('application/json')) {
        const where = response.url ? ' [' + new URL(response.url).pathname + ']' : '';
        const status = ' (HTTP ' + response.status + ')';
        throw new Error((response.ok ? 'Réponse serveur invalide' : 'Réponse serveur refusée') + status + where + '.');
    }
    const result = await response.json();
    if (!response.ok || result.ok !== true) {
        throw new Error(result.error || 'La requête a échoué.');
    }
    return result;
}

function closeDialog(id) {
    document.getElementById(id).close();
}

// Ouvre le formulaire de commande complet RdfRoutes pour le transfert
// (client transbordement 12958, pré-rempli du prix, type et boîte).
// Son enregistrement crée la commande RollOff et ferme le transbordement.
function openCommandeForm() {
    const transferId = document.getElementById('editTransferId').value;
    const win = window.open(
        document.body.dataset.commandeUrl + transferId,
        'transboCommande',
        'width=1200,height=900,scrollbars=yes,resizable=yes'
    );
    if (!win) {
        window.alert('Le popup a été bloqué. Autorisez les fenêtres popup pour ce site.');
    }
}

function showRequestError(error) {
    window.alert(error.message || 'Une erreur est survenue.');
}

async function createTransfer() {
    const type = document.getElementById('newWasteType').value;
    if (!type) return;
    try {
        await transboRequest('rolloff/transbo/create', 'POST', { type });
        window.location.reload();
    } catch (error) {
        showRequestError(error);
    }
}

async function setDedicatedBox(id, box) {
    try {
        await transboRequest('rolloff/transbo/' + id + '/box', 'POST', { box });
        window.location.reload();
    } catch (error) {
        showRequestError(error);
        window.location.reload();
    }
}

async function updateTransferType() {
    const id = document.getElementById('editTransferId').value;
    const type = document.getElementById('editWasteType').value;
    try {
        await transboRequest('rolloff/transbo/' + id + '/type', 'POST', { type });
        window.location.reload();
    } catch (error) {
        showRequestError(error);
    }
}

async function addTruck() {
    const select = document.getElementById('newTruck');
    if (!select.value) return;
    try {
        await transboRequest('rolloff/transbo/trucks', 'POST', { truck: select.value });
        window.location.reload();
    } catch (error) {
        showRequestError(error);
    }
}

async function deletePendingTruck(lineId) {
    if (!window.confirm('Retirer ce camion de la liste des camions à vider?')) return;
    try {
        await transboRequest('rolloff/transbo/trucks/' + lineId + '/delete', 'POST');
        window.location.reload();
    } catch (error) {
        showRequestError(error);
    }
}

function dragTransferBox(event) {
    const item = event.currentTarget;
    event.dataTransfer.setData('application/json', JSON.stringify({
        box: item.dataset.box,
        materiau: item.dataset.materiau || '',
        commandId: item.dataset.commandId,
        commandNumber: item.dataset.commandNumber,
        weight: item.dataset.weight
    }));
    event.dataTransfer.effectAllowed = 'move';
}

function allowTransferDrop(event) {
    event.preventDefault();
    event.currentTarget.classList.add('drag-over');
}

function leaveTransferDrop(event) {
    event.currentTarget.classList.remove('drag-over');
}

function transboNormalize(str) {
    return String(str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
}

async function dropToTransfer(event, transferId) {
    event.preventDefault();
    event.currentTarget.classList.remove('drag-over');
    let item;
    try {
        item = JSON.parse(event.dataTransfer.getData('application/json'));
    } catch (error) {
        return;
    }
    // Même garde que dropTransBO (RdfRoutes) : matériau incompatible avec
    // le type du transbordement -> confirmation avant d'accepter le drop.
    // Vide ou '99' = type inconnu, pas d'avertissement.
    const transferType = transboNormalize(event.currentTarget.dataset.transferType);
    const itemType = transboNormalize(item.materiau);
    if (itemType !== '' && itemType !== '99' && itemType !== transferType) {
        if (!window.confirm('Ce type de REBUT est incompatible.\nVoulez-vous TRANSBORDER ce REBUT pareil?')) {
            return;
        }
    }
    document.getElementById('dropTransferId').value = transferId;
    document.getElementById('dropBox').value = item.box;
    document.getElementById('dropBoxLabel').value = item.box;
    document.getElementById('dropCommandId').value = item.commandId || 0;
    document.getElementById('dropCommandLabel').value = item.commandNumber || '';
    const dropWeightEl = document.getElementById('dropWeight');
    dropWeightEl.value = item.weight && item.weight !== '0' ? item.weight : '';
    document.getElementById('dropAmount').value = '150,00';
    document.getElementById('dropType').textContent = event.currentTarget.dataset.transferType || '';
    await fillDropVilles(item.box);
    document.getElementById('dropDialog').showModal();
}

// Camion de ramassage (CAM-x) : affiche un poids par ville de sa journée
// de ramassage (suivi MAT ouvert sinon dernier jour réel — camion
// accidenté sans suivi confirmé). Boîte ou villes introuvables : champ
// poids unique conservé.
async function fillDropVilles(box) {
    const villesBlock = document.getElementById('dropVillesBlock');
    const villesList = document.getElementById('dropVillesList');
    const weightBlock = document.getElementById('dropWeightBlock');
    villesList.innerHTML = '';
    villesBlock.style.display = 'none';
    weightBlock.style.display = '';
    const camMatch = /^CAM-(.+)$/i.exec(box || '');
    if (!camMatch) return;
    let ram;
    try {
        ram = await transboRequest('rolloff/transbo/camvilles/' + encodeURIComponent(camMatch[1]));
    } catch (error) {
        return;
    }
    if (!ram.villes || ram.villes.length === 0) return;
    weightBlock.style.display = 'none';
    villesBlock.style.display = '';
    document.getElementById('dropVillesDate').textContent = ram.dteramassage || '';
    for (const ville of ram.villes) {
        const row = document.createElement('div');
        row.className = 'd-flex align-items-center gap-2 mb-1';
        const label = document.createElement('span');
        label.className = 'flex-grow-1';
        label.textContent = ville;
        const input = document.createElement('input');
        input.className = 'form-control transbo-ville-poids';
        input.style.maxWidth = '120px';
        input.inputMode = 'decimal';
        input.dataset.ville = ville;
        input.placeholder = '0,00';
        row.appendChild(label);
        row.appendChild(input);
        villesList.appendChild(row);
    }
}

async function saveTransferLine() {
    let weight;
    const villes = [];
    const villeInputs = document.querySelectorAll('#dropVillesList .transbo-ville-poids');
    if (document.getElementById('dropVillesBlock').style.display !== 'none' && villeInputs.length > 0) {
        let total = 0;
        let hasValue = false;
        for (const input of villeInputs) {
            const raw = input.value.trim().replace(',', '.');
            if (raw === '') {
                villes.push({ ville: input.dataset.ville, poids: null });
                continue;
            }
            if (!Number.isFinite(Number(raw)) || Number(raw) < 0) {
                window.alert('Veuillez entrer un poids valide pour ' + input.dataset.ville + '.');
                return;
            }
            hasValue = true;
            total += Number(raw);
            villes.push({ ville: input.dataset.ville, poids: Number(raw) });
        }
        if (!hasValue) {
            window.alert('Veuillez entrer un poids pour au moins une ville.');
            return;
        }
        weight = String(total);
    } else {
        weight = document.getElementById('dropWeight').value.trim().replace(',', '.');
        if (weight === '' || !Number.isFinite(Number(weight)) || Number(weight) < 0) {
            window.alert('Veuillez entrer un poids approximatif valide.');
            return;
        }
    }
    const amount = document.getElementById('dropAmount').value.trim().replace(',', '.');
    if (amount === '' || !Number.isFinite(Number(amount)) || Number(amount) < 0) {
        window.alert('Veuillez entrer un montant valide.');
        return;
    }
    try {
        await transboRequest('rolloff/transbo/lines', 'POST', {
            transfer: Number(document.getElementById('dropTransferId').value),
            box: document.getElementById('dropBox').value,
            command: Number(document.getElementById('dropCommandId').value),
            weight,
            amount,
            villes: JSON.stringify(villes)
        });
        closeDialog('dropDialog');
        // Rouvre automatiquement la grande fenêtre du transfert après
        // le rechargement (comme le modalEditTrans de RdfRoutes).
        sessionStorage.setItem('transboOpenEdit', String(document.getElementById('dropTransferId').value));
        window.location.reload();
    } catch (error) {
        showRequestError(error);
    }
}

async function editTransfer(id) {
    try {
        const result = await transboRequest('rolloff/transbo/' + id + '/lines');
        document.getElementById('editTransferId').value = id;
        const boxSelect = document.getElementById('editDedicatedBox');
        const currentBox = result.transfer && result.transfer.boite ? result.transfer.boite : '';
        if (currentBox && !boxSelect.querySelector('option[value="' + currentBox + '"]')) {
            const currentOption = document.createElement('option');
            currentOption.value = currentBox;
            currentOption.textContent = currentBox + ' (actuel)';
            boxSelect.add(currentOption);
        }
        boxSelect.value = currentBox;
        const typeSelect = document.getElementById('editWasteType');
        const currentType = result.transfer ? result.transfer.typedechet : '';
        const matchingType = Array.from(typeSelect.options).find(option => option.textContent === currentType);
        if (matchingType) typeSelect.value = matchingType.value;
        document.getElementById('transferLines').replaceChildren();
        for (const line of result.lines) {
            const row = document.createElement('tr');
            const box = document.createElement('td');
            box.textContent = line.boite;
            const material = document.createElement('td');
            material.textContent = line.materiau || '';
            row.append(box, material);
            row.append(createEditableCell(line.id, 'amount', line.montant));
            if (result.hasWeight) row.append(createEditableCell(line.id, 'weight', line.poids));
            const action = document.createElement('td');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-outline-danger';
            remove.textContent = 'Retirer';
            remove.addEventListener('click', () => deleteTransferLine(line.id, id));
            action.append(remove);
            row.append(action);
            document.getElementById('transferLines').append(row);
        }
        const totals = result.totals || {};
        const footer = document.getElementById('transferTotals');
        footer.replaceChildren();
        const totalRow = document.createElement('tr');
        const title = document.createElement('th');
        title.colSpan = 2;
        title.textContent = 'Total (' + (totals.nb_lignes || 0) + ' items)';
        const amount = document.createElement('th');
        amount.textContent = Number(totals.montant || 0).toFixed(2);
        totalRow.append(title, amount);
        if (result.hasWeight) {
            const weight = document.createElement('th');
            weight.textContent = Number(totals.tonnage || 0).toFixed(2);
            totalRow.append(weight);
        }
        totalRow.append(document.createElement('th'));
        footer.append(totalRow);
        const dialog = document.getElementById('editDialog');
        if (!dialog.open) dialog.showModal();
    } catch (error) {
        showRequestError(error);
    }
}

function createEditableCell(lineId, field, value) {
    const cell = document.createElement('td');
    const wrapper = document.createElement('div');
    wrapper.className = 'input-group input-group-sm';
    const input = document.createElement('input');
    input.className = 'form-control';
    input.inputMode = 'decimal';
    input.value = value ?? '';
    const save = document.createElement('button');
    save.type = 'button';
    save.className = 'btn btn-outline-success';
    save.textContent = 'OK';
    save.addEventListener('click', () => updateTransferLine(lineId, field, input.value));
    wrapper.append(input, save);
    cell.append(wrapper);
    return cell;
}

async function updateTransferLine(lineId, field, value) {
    const number = value.trim().replace(',', '.');
    if (number === '' || !Number.isFinite(Number(number)) || Number(number) < 0) {
        window.alert(field === 'weight' ? 'Poids invalide.' : 'Montant invalide.');
        return;
    }
    const route = field === 'weight' ? 'weight' : 'amount';
    const key = field === 'weight' ? 'weight' : 'amount';
    try {
        await transboRequest('rolloff/transbo/lines/' + lineId + '/' + route, 'POST', { [key]: number });
        await editTransfer(Number(document.getElementById('editTransferId').value));
    } catch (error) {
        showRequestError(error);
    }
}

async function deleteTransferLine(lineId, transferId) {
    if (!window.confirm('Retirer cette ligne du transfert?')) return;
    try {
        await transboRequest('rolloff/transbo/lines/' + lineId + '/delete', 'POST');
        await editTransfer(transferId);
    } catch (error) {
        showRequestError(error);
    }
}

async function deleteTransfer(id) {
    if (!window.confirm('Supprimer ce transfert? Les lignes doivent d’abord être retirées.')) return;
    try {
        await transboRequest('rolloff/transbo/' + id + '/delete', 'POST');
        window.location.reload();
    } catch (error) {
        showRequestError(error);
    }
}

// Recharge la liste des camions à vider sans toucher au reste de la
// page (les camions avec matériel apparaissent automatiquement).
// Suspendu tant qu'un dialogue est ouvert.
async function refreshTruckRows() {
    if (document.querySelector('dialog[open]')) return;
    try {
        const response = await fetch(window.location.href, { headers: { Accept: 'text/html' } });
        if (!response.ok) return;
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fresh = doc.getElementById('truckRows');
        const current = document.getElementById('truckRows');
        if (fresh && current) current.replaceChildren(...fresh.childNodes);
    } catch (error) {
        // Silencieux : la prochaine passe réessaiera.
    }
}

setInterval(refreshTruckRows, 30000);

// Après un drop, la page se recharge et la grande fenêtre du transfert
// se rouvre automatiquement sur ses lignes.
document.addEventListener('DOMContentLoaded', () => {
    const openId = sessionStorage.getItem('transboOpenEdit');
    if (openId) {
        sessionStorage.removeItem('transboOpenEdit');
        editTransfer(Number(openId));
    }
});
