<?php $this->assign('hideRequestShortcut', '1');
$this->assign('title', 'Nova Ordem de Serviço');
$data = $this->getRequest()->getData();
$text = fn($value) => is_scalar($value) ? (string)$value : '';


?>
<section class="request-form execution-form">
<h1>Nova Ordem de Serviço</h1>
<p>Solicitante: <strong><?= h($this->getRequest()->getAttribute('identity')->get('name')) ?></strong></p>
<?php /* Unidade é independente da filial TOTVS do Bem. */ ?>
<noscript><p>Ative o JavaScript do navegador para pesquisar e selecionar equipamento e mão de obra.</p></noscript>
<?= $this->Form->create($request, ['id' => 'request-form', 'type' => 'file']) ?>

<?= $this->Form->control('unit', ['label' => 'Unidade', 'options' => \App\Domain\Enum\RequestUnit::options(), 'empty' => 'Selecione a unidade', 'required' => true]) ?>
<div class="autocomplete" data-lookup="<?= h($this->Url->build(['controller' => 'Lookups', 'action' => 'assets', '?' => ['cost_center' => '1']])) ?>" data-kind="asset" data-cost-center>
    <?= $this->Form->control('asset_label', ['label' => 'Bem / Equipamento', 'value' => $text($data['asset_label'] ?? ''), 'required' => true, 'autocomplete' => 'off', 'role' => 'combobox', 'aria-autocomplete' => 'list', 'aria-expanded' => 'false', 'aria-controls' => 'asset-results', 'aria-describedby' => 'asset-help', 'data-search' => true]) ?>
    <?= $this->Form->hidden('asset_code', ['value' => $text($data['asset_code'] ?? ''), 'data-selected' => true]) ?>
    <?= $this->Form->hidden('asset_branch', ['value' => $text($data['asset_branch'] ?? ''), 'data-branch' => true]) ?>
    <?= $this->Form->hidden('asset_center_hint', ['value' => $text($data['asset_center_hint'] ?? ''), 'data-center-hint' => true]) ?>
    <?= $this->Form->error('asset_code') ?>
    <p class="help lookup-message" aria-live="polite"><?= !empty($data['asset_code']) && !$request->getError('asset_code') ? h($text($data['asset_center_hint'] ?? '')) : '' ?></p>
    <p id="asset-help" class="help">Digite pelo menos 2 caracteres do código, nome ou centro de custo e selecione o equipamento.</p>
    <div id="asset-results" class="lookup-results" role="listbox" aria-label="Equipamentos encontrados" hidden></div>
</div>
<section id="active-alert" class="active-alert" data-url="<?= h($this->Url->build(['controller' => 'Lookups', 'action' => 'active'])) ?>" aria-labelledby="active-title" hidden>
<h2 id="active-title">Já existe uma Ordem de Serviço ativa para este equipamento</h2>
<p>Confira se é o mesmo serviço. Você pode continuar uma execução existente ou confirmar um novo pedido para outro problema.</p>
<div id="active-requests"></div>
<?= $this->Form->control('confirm_existing', ['type' => 'checkbox', 'label' => 'Conferi as solicitações existentes e quero criar um novo pedido', 'id' => 'confirm-existing']) ?>
<?= $this->Form->control('duplicate_reason', ['label' => 'Motivo do novo pedido (opcional)', 'type' => 'textarea', 'maxlength' => 2000]) ?>
</section>
<?= $this->Form->error('confirm_existing') ?>
<?= $this->Form->control('sector_id', ['label' => 'Mão de obra', 'options' => $sectors, 'empty' => 'Selecione a Mão de obra', 'required' => true]) ?>
<?= $this->Form->control('maintenance_type', ['label' => 'Tipo de manutenção', 'options' => $types, 'empty' => 'Selecione o tipo', 'required' => true]) ?>
<?php $fromChecklist = ($data['from_checklist'] ?? '0') === '1'; ?>
<?= $this->Form->control('from_checklist', ['type' => 'select', 'label' => 'O.S. vem de um checklist?', 'options' => ['0' => 'Não', '1' => 'Sim'], 'value' => $fromChecklist ? '1' : '0']) ?>
<div id="checklist-route-field"<?= $fromChecklist ? '' : ' hidden' ?>>
    <?= $this->Form->control('checklist_route', ['type' => 'text', 'label' => 'Rota do checklist', 'value' => $fromChecklist ? $text($data['checklist_route'] ?? '') : '', 'required' => $fromChecklist, 'disabled' => !$fromChecklist]) ?>
</div>
<?= $this->element('service_pair', ['pairData' => $data]) ?>
<?php $serviceDetail = $text($data['service_detail'] ?? ''); ?>
<?= $this->Form->control('service_detail', ['type' => 'text', 'label' => 'Detalhe do serviço (opcional)', 'value' => $serviceDetail,
    'id' => 'service-detail', 'maxlength' => 40, 'required' => false, 'aria-describedby' => 'service-detail-count']) ?>
<small class="help" id="service-detail-count"><?= mb_strlen($serviceDetail) ?>/40</small>
<fieldset id="os-disposition"><legend>Como esta Ordem de Serviço deve seguir após a abertura?</legend>
<div class="os-options">
<?php foreach (\App\Domain\Enum\OsDisposition::cases() as $choice): ?>
<label class="os-option"><input type="radio" name="os_disposition" value="<?= h($choice->value) ?>" required <?= ($data['os_disposition'] ?? '') === $choice->value ? 'checked' : '' ?>>
<span><strong><?= h($choice->label()) ?></strong><small><?= h($choice->explanation()) ?></small></span></label>
<?php endforeach; ?>
</div><?= $this->Form->error('os_disposition') ?></fieldset>
<fieldset id="execution-initial">
    <legend>Apontamentos</legend>
    <p>Se já houve execução, registre o serviço. Os apontamentos iniciais são opcionais; você poderá continuar após o vínculo da O.S.</p>
    <?= $this->Form->error('items') ?>
    <?= $this->element('execution_items') ?>
</fieldset>
<?= $this->Form->control('camera_photos[]', ['type' => 'file', 'label' => 'Tirar foto (opcional)', 'multiple' => true, 'accept' => 'image/jpeg,image/png,image/webp', 'capture' => 'environment', 'id' => 'camera-photos', 'aria-describedby' => 'photos-help']) ?>
<?= $this->Form->button('Limpar fotos da câmera', ['type' => 'button', 'id' => 'clear-camera', 'class' => 'secondary']) ?>
<p class="help">Use a câmera traseira quando disponível. Se o navegador não oferecer câmera, selecione da galeria.</p>
<?= $this->Form->control('photos[]', ['type' => 'file', 'label' => 'Selecionar da galeria (opcional)', 'multiple' => true, 'accept' => 'image/jpeg,image/png,image/webp', 'id' => 'photos', 'aria-describedby' => 'photos-help']) ?>
<p id="photos-help" class="help" aria-live="polite">Até 5 fotos JPG, PNG ou WebP, com até 15 MB cada. No celular, você pode escolher fotos ou usar a câmera. Se ocorrer um erro, selecione as fotos novamente.</p>
<?= $this->Form->button('Enviar solicitação') ?>
<?= $this->Form->end() ?>
</section>
