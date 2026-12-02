<?php
declare(strict_types=1);

namespace App\Service;

use App\Domain\Enum\RequestFlow;
use App\Domain\Enum\RequestStatus;
use App\Model\Entity\ServiceRequest;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\TableRegistry;

class RequestCreationService
{
    public function __construct(private AssetsLookupInterface $assets, private ?EmployeesLookupInterface $employees = null) {}

    public function create(array $data, int $userId): ServiceRequest
    {
        $attachments = new AttachmentService();
        $gallery = $data['photos'] ?? []; $camera = $data['camera_photos'] ?? [];
        if (!is_array($gallery) || !is_array($camera)) { throw new UploadException('Selecione fotos válidas para anexar.'); }
        $files = $attachments->validate(array_merge($gallery, $camera));
        $locator = TableRegistry::getTableLocator();
        $requests = $locator->get('ServiceRequests');
        // Uma única escolha no formulário; flow permanece apenas para compatibilidade interna.
        $choice = is_string($data['os_disposition'] ?? null) ? \App\Domain\Enum\OsDisposition::tryFrom($data['os_disposition']) : null;
        $data['flow'] = $choice === \App\Domain\Enum\OsDisposition::SOMENTE_ABERTURA ? RequestFlow::SOMENTE_ABERTURA->value : RequestFlow::ACOMPANHAMENTO->value;
        $serviceError = null;
        $serviceErrorField = 'service_action_id';
        try {
            $service = ServiceSelection::resolve($data['service_action_id'] ?? null, $data['service_component_id'] ?? null);
        } catch (\InvalidArgumentException $e) {
            $service = ['description' => ''];
            $serviceError = $e->getMessage();
            $serviceErrorField = $e->getCode() === 2 ? 'service_component_id' : 'service_action_id';
        }
        if (is_string($data['service_detail'] ?? null)) {
            $data['service_detail'] = mb_strtoupper($data['service_detail'], 'UTF-8');
        }
        $entity = $requests->newEntity(array_intersect_key($data, array_flip([
            'service_detail',
            'sector_id', 'asset_code', 'asset_branch', 'maintenance_type', 'unit', 'flow', 'os_disposition',
        ])));
        $entity->patch($service);
        $fromChecklist = $data['from_checklist'] ?? '0';
        $entity->checklist_route = null;
        if ($fromChecklist === '1') {
            $route = $data['checklist_route'] ?? null;
            if (!is_string($route) || trim($route) === '') {
                $entity->setError('checklist_route', 'Informe a rota do checklist.');
            } else {
                $entity->checklist_route = trim($route);
            }
        } elseif ($fromChecklist !== '0') {
            $entity->setError('from_checklist', 'Selecione Sim ou Não.');
        }
        if ($service['description'] === '') {
            $entity->setError($serviceErrorField, $serviceError ?? 'Selecione a ação e o item/componente.');
            throw new PersistenceFailedException($entity, 'Selecione um serviço válido.');
        }
        try {
            $raw = $data['items'] ?? [];
            if (is_array($raw)) {
                $raw = array_filter($raw, fn($row) => !is_array($row) || count(array_filter($row, fn($v) => !is_scalar($v) || trim((string)$v) !== '')) > 0);
            }
            if ($entity->flow === RequestFlow::SOMENTE_ABERTURA->value && $raw) {
                throw new \InvalidArgumentException('Apontamentos são permitidos apenas no fluxo com acompanhamento.');
            }
            $items = RequestItemPreparation::prepare($raw, 0, $this->employees);
        } catch (\InvalidArgumentException $e) {
            $entity->setError('items', $e->getMessage());
            $items = [];
        }
        if ($entity->hasErrors()) { throw new PersistenceFailedException($entity, 'Revise os campos da solicitação.'); }
        $asset = $this->assets->find($entity->asset_code, (string)$entity->asset_branch);
        if ($asset === null || !is_string($data['asset_label'] ?? null) || $data['asset_label'] !== $asset['description'] . ' (' . $asset['code'] . ')') {
            $entity->setError('asset_code', 'Selecione um Bem/Equipamento válido da lista.');
            throw new PersistenceFailedException($entity, 'Selecione um equipamento válido.');
        }
        try {
            return $requests->getConnection()->transactional(function () use ($locator, $requests, $entity, $items, $asset, $userId, $attachments, $files, $data): ServiceRequest {
                $connection = $requests->getConnection();
                // Evita criações concorrentes sem confirmação para o mesmo Bem + filial.
                $connection->execute('SELECT pg_advisory_xact_lock(hashtextextended(:bem, 0))', [
                    'bem' => json_encode([$asset['code'], $asset['branch']], JSON_THROW_ON_ERROR),
                ]);
                $active = ActiveAssetRequests::find($asset['code'], $asset['branch']);
                $reason = $data['duplicate_reason'] ?? '';
                if (!is_string($reason) || mb_strlen($reason) > 2000) {
                    $entity->setError('duplicate_reason', 'Use até 2.000 caracteres para explicar o novo pedido.');
                    throw new PersistenceFailedException($entity, 'Revise o motivo informado.');
                }
                if ($active && !in_array($data['confirm_existing'] ?? null, [true, 1, '1'], true)) {
                    $entity->setError('confirm_existing', 'Já existe solicitação ativa para este equipamento. Confira o alerta e confirme se deseja criar outra.');
                    throw new PersistenceFailedException($entity, 'Confirme a nova solicitação.');
                }
                if (!$connection->execute('SELECT id FROM maintenance_types WHERE code = :code AND active = true FOR SHARE', ['code' => $entity->maintenance_type])->fetch('assoc')) {
                    $entity->setError('maintenance_type', 'Selecione um tipo de manutenção ativo.');
                    throw new PersistenceFailedException($entity, 'Selecione um tipo de manutenção ativo.');
                }
                $sector = $connection->execute('SELECT id FROM sectors WHERE id = :id AND active = true FOR SHARE', ['id' => $entity->sector_id])->fetch('assoc');
                if (!$sector) {
                    $entity->setError('sector_id', 'Selecione uma mão de obra ativa da lista.');
                    throw new PersistenceFailedException($entity, 'Selecione uma mão de obra válida.');
                }
                try {
                    $service = ServiceSelection::resolve($data['service_action_id'] ?? null, $data['service_component_id'] ?? null, true);
                } catch (\InvalidArgumentException $e) {
                    $entity->setError($e->getCode() === 2 ? 'service_component_id' : 'service_action_id', $e->getMessage());
                    throw new PersistenceFailedException($entity, 'Selecione um serviço válido.');
                }
                $entity->patch($service);
                if (!$locator->get('Users')->exists(['id' => $userId, 'active' => true])) {
                    throw new \Cake\Http\Exception\ForbiddenException('Sua conta não está ativa. Entre novamente.');
                }
                $id = (int)$connection->execute("SELECT nextval(pg_get_serial_sequence('service_requests', 'id')) AS id")->fetch('assoc')['id'];
                $now = new \Cake\I18n\DateTime('now', 'UTC');
                $entity->patch([
                    'id' => $id, 'number' => sprintf('SOL-%s-%06d', $now->setTimezone('America/Sao_Paulo')->format('Y'), $id),
                    'user_id' => $userId, 'status' => RequestStatus::AGUARDANDO_PCM->value,
                    'asset_code' => $asset['code'], 'asset_branch' => $asset['branch'],
                    'asset_description' => $asset['description'], 'totvs_os_number' => null, 'last_activity_at' => $now,
                ], ['guard' => false]);
                $requests->saveOrFail($entity);
                foreach ($items as $item) {
                    $item->patch(['request_id' => $id, 'created_at' => $now, 'recorded_by' => $userId]);
                    $locator->get('RequestItems')->saveOrFail($item);
                }
                $audits = $locator->get('RequestAudits');
                $audits->saveOrFail($audits->newEntity([
                    'request_id' => $id, 'user_id' => $userId, 'action' => 'REQUEST_CREATED',
                    'new_values' => [
                        'number' => $entity->number, 'user_id' => $userId, 'sector_id' => $entity->sector_id,
                        'asset_code' => $asset['code'], 'asset_branch' => $asset['branch'], 'asset_description' => $asset['description'],
                        'maintenance_type' => $entity->maintenance_type, 'description' => $entity->description,
                        'checklist_route' => $entity->checklist_route,
                        'service_detail' => $entity->service_detail,
                        'service_action_id' => $entity->service_action_id, 'service_action_name' => $entity->service_action_name,
                        'service_component_id' => $entity->service_component_id, 'service_component_name' => $entity->service_component_name, 'unit' => $entity->unit,
                        'status' => $entity->status, 'flow' => $entity->flow, 'os_disposition' => $entity->os_disposition,
                        'items' => array_map([RequestItemPreparation::class, 'snapshot'], $items),
                    ], 'created_at' => $now,
                ]));
                if ($active) {
                    $audits->saveOrFail($audits->newEntity([
                        'request_id' => $id, 'user_id' => $userId, 'action' => 'DUPLICATE_CONFIRMED',
                        'new_values' => ['active_requests' => array_map(fn($r) => $r->id, $active), 'reason' => trim($reason)], 'created_at' => $now,
                    ]));
                }
                $attachments->save($files, $id, $userId);
                return $entity;
            });
        } catch (\Throwable $e) {
            $attachments->cleanup();
            throw $e;
        }
    }
}
