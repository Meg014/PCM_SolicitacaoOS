'use strict';

const serviceDetail = document.getElementById('service-detail');
if (serviceDetail) {
    const counter = document.getElementById('service-detail-count');
    const updateDetail = () => {
        const value = serviceDetail.value;
        const upper = Array.from(value.toUpperCase()).slice(0, serviceDetail.maxLength).join('');
        if (upper !== value) {
            const cursor = value.slice(0, serviceDetail.selectionStart).toUpperCase().length;
            serviceDetail.value = upper;
            serviceDetail.setSelectionRange(cursor, cursor);
        }
        counter.textContent = Array.from(upper).length + '/' + serviceDetail.maxLength;
    };
    serviceDetail.addEventListener('input', event => { if (!event.isComposing) updateDetail(); });
    serviceDetail.addEventListener('compositionend', updateDetail);
    window.addEventListener('pageshow', updateDetail);
    updateDetail();
}

const checklistOrigin = document.getElementById('from-checklist');
if (checklistOrigin) {
    const route = document.getElementById('checklist-route');
    const field = document.getElementById('checklist-route-field');
    const updateChecklist = () => {
        const enabled = checklistOrigin.value === '1';
        field.hidden = !enabled;
        route.disabled = !enabled;
        route.required = enabled;
        if (!enabled) route.value = '';
    };
    checklistOrigin.addEventListener('change', updateChecklist);
    window.addEventListener('pageshow', updateChecklist);
    updateChecklist();
}

const photos = document.getElementById('photos');
if (photos) {
    const camera = document.getElementById('camera-photos');
    const help = document.getElementById('photos-help');
    const originalHelp = help.textContent;
    let cameraFiles = [];
    const clearCamera = document.getElementById('clear-camera');
    const validatePhotos = () => {
        const files = [...photos.files, ...(camera?.files || [])];
        const message = files.length > 5 ? 'Selecione no máximo 5 fotos.'
            : files.some(file => file.size > 15 * 1024 * 1024) ? 'Cada foto deve ter até 15 MB.'
            : files.some(file => !/\.(jpe?g|png|webp)$/i.test(file.name)) ? 'Use fotos JPG, PNG ou WebP.' : '';
        photos.setCustomValidity(message);
        if (camera) camera.setCustomValidity(message);
        help.textContent = message || (files.length ? files.length + ' foto(s) selecionada(s). ' + originalHelp : originalHelp);
        if (message) photos.reportValidity();
        if (clearCamera) clearCamera.disabled = !camera?.files.length;
    };
    photos.addEventListener('change', validatePhotos);
    if (camera) camera.addEventListener('change', () => {
        const incoming = [...camera.files];
        if (typeof DataTransfer === 'function') {
            try {
                const transfer = new DataTransfer();
                [...cameraFiles, ...incoming].forEach(file => transfer.items.add(file));
                camera.files = transfer.files; cameraFiles = [...transfer.files];
            } catch (_) { cameraFiles = incoming; }
        } else { cameraFiles = incoming; }
        validatePhotos();
    });
    if (clearCamera) {
        clearCamera.disabled = true;
        clearCamera.addEventListener('click', () => { camera.value = ''; cameraFiles = []; validatePhotos(); });
    }
}

function initAutocomplete(group) {
    const input = group.querySelector('[data-search]');
    const selected = group.querySelector('[data-selected]');
    const branch = group.querySelector('[data-branch]');
    const list = group.querySelector('[role="listbox"]');
    const message = group.querySelector('.lookup-message');
    const asset = group.dataset.kind === 'asset';
    const withCostCenter = group.hasAttribute('data-cost-center');
    const centerHint = group.querySelector('[data-center-hint]');
    const assetLabel = item => item.description + ' (' + item.code + ')';
    const costCenterLabel = item => 'Centro de Custo: ' +
        ([item.cost_center, item.cost_center_description].filter(Boolean).join(' - ') || 'Não informado');
    let selectedLabel = selected.value ? input.value : '';
    let timer, controller, version = 0, active = -1;
    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const choose = item => {
        clearTimeout(timer);
        ++version;
        if (controller) controller.abort();
        input.value = asset ? assetLabel(item) : item.name;
        selectedLabel = input.value;
        selected.value = asset ? item.code : item.id;
        if (branch) branch.value = item.branch;
        if (asset) input.dispatchEvent(new CustomEvent('asset-selected', {detail: item}));
        message.textContent = withCostCenter ? costCenterLabel(item) : 'Selecionado: ' + input.value;
        if (centerHint) centerHint.value = message.textContent;
        input.setCustomValidity('');
        close();
        input.dispatchEvent(new Event('change', {bubbles: true}));
        input.focus();
    };
    input.addEventListener('input', () => {
        clearTimeout(timer);
        if (controller) controller.abort();
        const current = ++version;
        selected.value = '';
        selectedLabel = '';
        if (centerHint) centerHint.value = '';
        if (branch) branch.value = '';
        if (branch) input.dispatchEvent(new CustomEvent('asset-cleared'));
        input.setCustomValidity('');
        close();
        list.replaceChildren();
        const term = input.value.trim();
        if (term.length < 2) { message.textContent = 'Digite pelo menos 2 caracteres.'; return; }
        if (term.length > 60) { message.textContent = 'Use até 60 caracteres para pesquisar.'; return; }
        message.textContent = 'Pesquisando…';
        timer = setTimeout(async () => {
            controller = new AbortController();
            try {
                const url = new URL(group.dataset.lookup, window.location.origin);
                url.searchParams.set('q', term);
                const response = await fetch(url, {signal: controller.signal, headers: {'Accept': 'application/json'}});
                if (current !== version) return;
                if (response.redirected) throw new Error('Entre novamente no sistema para continuar.');
                const data = await response.json();
                if (current !== version) return;
                if (!response.ok) throw new Error(data.error || 'Não foi possível pesquisar agora. Tente novamente.');
                const rows = data.results;
                list.replaceChildren();
                rows.forEach((item, index) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.id = list.id + '-' + index;
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', 'false');
                    if (withCostCenter) {
                        const detail = document.createElement('small');
                        detail.textContent = costCenterLabel(item);
                        option.append(item.code + ' - ' + item.description, document.createElement('br'), detail);
                    } else {
                        option.textContent = asset ? assetLabel(item) : item.name;
                    }
                    option.addEventListener('mousedown', event => event.preventDefault());
                    option.addEventListener('click', () => choose(item));
                    list.append(option);
                });
                list.hidden = rows.length === 0;
                input.setAttribute('aria-expanded', String(rows.length > 0));
                message.textContent = rows.length ? 'Selecione um resultado. Use as setas e Enter ou toque no item.' : 'Nenhum resultado. Tente outro código ou nome.';
            } catch (error) {
                if (error.name !== 'AbortError' && current === version) {
                    close();
                    message.textContent = error.message;
                }
            }
        }, 250);
    });
    input.addEventListener('keydown', event => {
        const options = [...list.children];
        if (event.key === 'Escape') { close(); return; }
        if (list.hidden || !options.length) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
            options.forEach((option, index) => option.setAttribute('aria-selected', String(index === active)));
            input.setAttribute('aria-activedescendant', options[active].id);
            options[active].scrollIntoView({block: 'nearest'});
        } else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            options[active].click();
        }
    });
    group.addEventListener('focusout', event => {
        if (!group.contains(event.relatedTarget)) close();
    });
    input.form.addEventListener('submit', event => {
        if (group.isConnected && !input.disabled && (input.required || input.value.trim()) && (!selected.value || input.value !== selectedLabel)) {
            selected.value = '';
            if (branch) branch.value = '';
            if (withCostCenter) message.textContent = '';
            if (centerHint) centerHint.value = '';
            event.preventDefault();
            input.setCustomValidity(group.dataset.kind === 'asset' ? 'Selecione um Bem/Equipamento válido da lista.' : 'Pesquise e selecione um item da lista.');
            input.reportValidity();
        }
    });
}
document.querySelectorAll('.autocomplete:not(.employee-field)').forEach(initAutocomplete);

const items = document.getElementById('request-items');
const add = document.getElementById('add-item');
if (items && add) {
    let sequence = items.children.length;
    const renumber = () => {
        [...items.children].forEach((item, index) => {
            item.querySelectorAll('[data-item-field]').forEach(input => {
                input.name = 'items[' + index + '][' + input.dataset.itemField + ']';
            });
            item.querySelector('[data-included]').name = 'items[' + index + '][_added]';
        });
        add.disabled = items.children.length >= 50;
    };
    add.addEventListener('click', () => {
        if (items.children.length >= 50) return;
        const fragment = document.getElementById('item-template').content.cloneNode(true);
        const item = fragment.firstElementChild;
        const key = 'dynamic-' + sequence++;
        item.querySelectorAll('[id], [for], [aria-controls]').forEach(element => {
            for (const attr of ['id', 'for', 'aria-controls']) {
                if (element.hasAttribute(attr)) element.setAttribute(attr, element.getAttribute(attr).replace('new', key));
            }
        });
        item.querySelector('[data-included]').value = '1';
        items.append(item);
        renumber();
        initEmployeeAutocomplete(item.querySelector('.employee-field'));
        item.querySelectorAll('.autocomplete:not(.employee-field)').forEach(initAutocomplete);
        item.querySelector('[data-search]').focus();
        items.dispatchEvent(new Event('change', {bubbles: true}));
        document.getElementById('items-message').textContent = 'Apontamento adicionado.';
    });
    items.addEventListener('click', event => {
        if (!event.target.classList.contains('remove-item')) return;
        event.target.closest('.request-item').remove();
        renumber();
        items.dispatchEvent(new Event('change', {bubbles: true}));
        add.focus();
        document.getElementById('items-message').textContent = 'Apontamento removido.';
    });
    renumber();
}

const flow = document.getElementById('os-disposition');
if (flow) {
    const fieldset = document.getElementById('execution-initial');
    const updateItems = () => {
        const choice = flow.querySelector('input:checked');
        fieldset.hidden = !choice || choice.value === 'SOMENTE_ABERTURA';
        fieldset.querySelectorAll('input, select, textarea, button').forEach(field => { field.disabled = fieldset.hidden; });
        fieldset.querySelectorAll('.request-item').forEach(row => {
            const fields = [...row.querySelectorAll('input, select, textarea')];
            const filled = fields.some(field => field.value.trim() !== '');
            fields.forEach(field => { field.required = !fieldset.hidden && filled; if (!field.required) field.setCustomValidity(''); });
        });
            if (typeof window.refreshServiceSelection === 'function') window.refreshServiceSelection(fieldset);
    };
    flow.addEventListener('change', updateItems);
    fieldset.addEventListener('input', updateItems);
    fieldset.addEventListener('change', updateItems);
    fieldset.addEventListener('click', () => queueMicrotask(updateItems));
    updateItems();
}

const alertBox = document.getElementById('active-alert');
if (alertBox) {
    const assetGroup = document.querySelector('[data-kind="asset"]');
    const input = assetGroup.querySelector('[data-search]');
    const checkbox = document.getElementById('confirm-existing');
    const rowsBox = document.getElementById('active-requests');
    let version = 0;
    const clear = () => {
        ++version; alertBox.hidden = true; checkbox.checked = false; checkbox.required = false; rowsBox.replaceChildren();
    };
    const check = async item => {
        clear(); const current = version;
        const url = new URL(alertBox.dataset.url, window.location.origin);
        url.searchParams.set('code', item.code); url.searchParams.set('branch', item.branch);
        try {
            const response = await fetch(url, {headers: {'Accept': 'application/json'}});
            if (current !== version) return;
            if (response.redirected || !response.ok) throw new Error();
            const data = await response.json();
            if (current !== version) return;
            for (const row of data.results) {
                const article = document.createElement('article');
                for (const [label, value] of [['Solicitação', row.number], ['O.S.', row.os || 'Ainda não vinculada'], ['Mão de obra', row.labor], ['Solicitada em', row.created], ['Solicitante', row.requester], ['Situação', row.status], ['Descrição', row.description]]) {
                    const p = document.createElement('p'); const strong = document.createElement('strong');
                    strong.textContent = label + ': '; p.append(strong, document.createTextNode(value)); article.append(p);
                }
                if (row.url) {
                    const link = document.createElement('a'); link.href = row.url; link.textContent = 'Ver O.S. existente'; article.append(link);
                } else {
                    const p = document.createElement('p'); p.textContent = 'Consulte o PCM para detalhes deste pedido somente de abertura.'; article.append(p);
                }
                if (row.add_item_url) {
                    const link = document.createElement('a');
                    link.href = row.add_item_url; link.className = 'button existing-item-action';
                    link.textContent = 'Fazer apontamento nesta O.S.'; article.append(link);
                }
                rowsBox.append(article);
            }
            alertBox.hidden = !data.results.length;
            checkbox.required = data.results.length > 0;
        } catch (_) {
            if (current !== version) return;
            const p = document.createElement('p'); p.textContent = 'Não foi possível conferir pedidos ativos agora. A verificação será feita novamente ao enviar.';
            rowsBox.append(p); alertBox.hidden = false;
        }
    };
    input.addEventListener('asset-selected', event => check(event.detail));
    input.addEventListener('asset-cleared', clear);
    const selected = assetGroup.querySelector('[data-selected]');
    if (selected.value) check({code: selected.value, branch: assetGroup.querySelector('[data-branch]').value});
}

// Mensagens do formulário em português, incluindo linhas inseridas dinamicamente.
document.addEventListener('invalid', event => {
    const field = event.target;
    if (!field.setCustomValidity || !field.required || field.disabled) return;
    if (field.value.trim() !== '') return;
    const messages = {unit: 'Selecione a unidade.', asset_label: 'Selecione um Bem/Equipamento válido da lista.',
        sector_id: 'Selecione a Mão de obra.', maintenance_type: 'Selecione o tipo de manutenção.',
        service_action_id: 'Selecione a ação.', service_component_id: 'Selecione o item/componente.', os_disposition: 'Escolha como a Ordem de Serviço deve seguir.'};
    const itemMessages = {employee_label: 'Pesquise e selecione um funcionário.', employee_registration: 'Selecione um funcionário.', service_date: 'Informe a data do serviço.',
        start_time: 'Informe a hora inicial.', end_time: 'Informe a hora final.', description: 'Descreva o serviço realizado.'};
    const key = field.dataset.itemField || (field.name?.startsWith('items[') ? 'description' : null);
    if (key || messages[field.name]) field.setCustomValidity(key ? itemMessages[key] : messages[field.name]);
}, true);
document.addEventListener('input', event => {
    if (event.target.setCustomValidity) event.target.setCustomValidity('');
    if (event.target.required && event.target.value !== '' && event.target.value.trim() === '') {
        event.target.setCustomValidity(event.target.dataset.itemField === 'employee_label' ? 'Pesquise e selecione um funcionário.' : 'Descreva o serviço.');
    }
    if (event.target.name === 'os_disposition') document.querySelectorAll('[name="os_disposition"]').forEach(field => field.setCustomValidity(''));
    const row = event.target.closest('.request-item');
    if (row) {
        const start = row.querySelector('[data-item-field="start_time"]');
        const end = row.querySelector('[data-item-field="end_time"]');
        end.setCustomValidity(start.value && end.value && end.value < start.value ? 'A hora final não pode ser anterior à hora inicial.' : '');
    }
});
