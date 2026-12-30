<?php

declare(strict_types=1);

namespace Ttpryg\AuditEngine\Infrastructure\Persistence\Pdo;

use DateTimeImmutable;
use PDO;
use Ttpryg\AuditEngine\Domain\Entity\AuditLog;
use Ttpryg\AuditEngine\Domain\Repository\AuditRepositoryInterface;
use Ttpryg\AuditEngine\Domain\ValueObject\Ulid;

class PdoAuditStorage implements AuditRepositoryInterface
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $table = 'audit_logs',
        private readonly string $idPrefix = AuditLog::DEFAULT_ID_PREFIX
    ) {}

    public function save(AuditLog $auditLog): AuditLog
    {
        if ($auditLog->getId() === null) {
            $auditLog->setId(Ulid::generate($this->idPrefix));
        }

        $sql = "INSERT INTO {$this->table} 
                (id, event_name, entity_type, entity_id, actor_id, old_values, new_values, ip_address, user_agent, created_at) 
                VALUES (:id, :event_name, :entity_type, :entity_id, :actor_id, :old_values, :new_values, :ip_address, :user_agent, :created_at)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'id' => $auditLog->getId(),
            'event_name' => $auditLog->getEventName(),
            'entity_type' => $auditLog->getEntityType(),
            'entity_id' => $auditLog->getEntityId(),
            'actor_id' => $auditLog->getActorId(),
            'old_values' => $auditLog->getOldValues() ? json_encode($auditLog->getOldValues()) : null,
            'new_values' => $auditLog->getNewValues() ? json_encode($auditLog->getNewValues()) : null,
            'ip_address' => $auditLog->getIpAddress(),
            'user_agent' => $auditLog->getUserAgent(),
            'created_at' => $auditLog->getCreatedAt()?->format('Y-m-d H:i:s'),
        ]);

        return $auditLog;
    }

    public function findById(int|string $id): ?AuditLog
    {
        $sql = "SELECT * FROM {$this->table} WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);

        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        return $data ? $this->mapToEntity($data) : null;
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByEntity(string $entityType, string|int $entityId, int $limit = 50, int $offset = 0): array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE entity_type = :entity_type AND entity_id = :entity_id 
                ORDER BY id DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue('entity_type', strtolower($entityType));
        $stmt->bindValue('entity_id', (string) $entityId);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $results = [];
        while ($data = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->mapToEntity($data);
        }

        return $results;
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByActor(int|string $actorId, int $limit = 50, int $offset = 0): array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE actor_id = :actor_id 
                ORDER BY id DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue('actor_id', $actorId);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $results = [];
        while ($data = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->mapToEntity($data);
        }

        return $results;
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByEvent(string $eventName, int $limit = 50, int $offset = 0): array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE event_name = :event_name 
                ORDER BY id DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue('event_name', $eventName);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $results = [];
        while ($data = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->mapToEntity($data);
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<int, AuditLog>
     */
    public function search(array $criteria = [], int $limit = 50, int $offset = 0): array
    {
        [$whereSql, $params] = $this->buildSearchWhere($criteria);
        $sql = "SELECT * FROM {$this->table} {$whereSql} ORDER BY id DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $results = [];
        while ($data = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->mapToEntity($data);
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function count(array $criteria = []): int
    {
        [$whereSql, $params] = $this->buildSearchWhere($criteria);
        $sql = "SELECT COUNT(*) FROM {$this->table} {$whereSql}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildSearchWhere(array $criteria): array
    {
        $where = [];
        $params = [];

        if (isset($criteria['entity_type'])) {
            $where[] = 'entity_type = :entity_type';
            $params['entity_type'] = strtolower((string) $criteria['entity_type']);
        }

        if (isset($criteria['entity_id'])) {
            $where[] = 'entity_id = :entity_id';
            $params['entity_id'] = (string) $criteria['entity_id'];
        }

        if (isset($criteria['event_name'])) {
            $where[] = 'event_name = :event_name';
            $params['event_name'] = $criteria['event_name'];
        }

        if (isset($criteria['actor_id'])) {
            $where[] = 'actor_id = :actor_id';
            $params['actor_id'] = $criteria['actor_id'];
        }

        return [$where !== [] ? 'WHERE '.implode(' AND ', $where) : '', $params];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function mapToEntity(array $data): AuditLog
    {
        $oldValues = ! empty($data['old_values']) ? json_decode($data['old_values'], associative: true) : null;
        $newValues = ! empty($data['new_values']) ? json_decode($data['new_values'], associative: true) : null;

        return new AuditLog(
            eventName: $data['event_name'],
            entityType: $data['entity_type'],
            entityId: $data['entity_id'],
            oldValues: is_array($oldValues) ? $oldValues : null,
            newValues: is_array($newValues) ? $newValues : null,
            actorId: $data['actor_id'] ?? null,
            ipAddress: $data['ip_address'] ?? null,
            userAgent: $data['user_agent'] ?? null,
            id: $data['id'],
            createdAt: ! empty($data['created_at']) ? new DateTimeImmutable($data['created_at']) : null
        );
    }
}
