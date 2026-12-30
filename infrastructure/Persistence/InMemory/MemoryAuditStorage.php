<?php

declare(strict_types=1);

namespace Ttpryg\AuditEngine\Infrastructure\Persistence\InMemory;

use Ttpryg\AuditEngine\Domain\Entity\AuditLog;
use Ttpryg\AuditEngine\Domain\Repository\AuditRepositoryInterface;
use Ttpryg\AuditEngine\Domain\ValueObject\Ulid;

class MemoryAuditStorage implements AuditRepositoryInterface
{
    /**
     * @var array<int|string, AuditLog>
     */
    private array $logs = [];

    public function __construct(private readonly string $idPrefix = AuditLog::DEFAULT_ID_PREFIX) {}

    public function save(AuditLog $auditLog): AuditLog
    {
        $id = $auditLog->getId();
        if ($id === null) {
            $id = Ulid::generate($this->idPrefix);
            $auditLog->setId($id);
        }
        $this->logs[$id] = $auditLog;

        return $auditLog;
    }

    public function findById(int|string $id): ?AuditLog
    {
        return $this->logs[$id] ?? null;
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByEntity(string $entityType, string|int $entityId, int $limit = 50, int $offset = 0): array
    {
        $filtered = array_filter($this->logs, fn (AuditLog $auditLog): bool => $auditLog->getEntityType() === strtolower($entityType) && (string) $auditLog->getEntityId() === (string) $entityId);

        return array_slice(array_values($filtered), $offset, $limit);
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByActor(int|string $actorId, int $limit = 50, int $offset = 0): array
    {
        $filtered = array_filter($this->logs, fn (AuditLog $auditLog): bool => (string) $auditLog->getActorId() === (string) $actorId);

        return array_slice(array_values($filtered), $offset, $limit);
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByEvent(string $eventName, int $limit = 50, int $offset = 0): array
    {
        $filtered = array_filter($this->logs, fn (AuditLog $auditLog): bool => $auditLog->getEventName() === $eventName);

        return array_slice(array_values($filtered), $offset, $limit);
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<int, AuditLog>
     */
    public function search(array $criteria = [], int $limit = 50, int $offset = 0): array
    {
        return array_slice($this->filterByCriteria($criteria), $offset, $limit);
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function count(array $criteria = []): int
    {
        return count($this->filterByCriteria($criteria));
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<int, AuditLog>
     */
    private function filterByCriteria(array $criteria): array
    {
        return array_values(array_filter($this->logs, function (AuditLog $auditLog) use ($criteria): bool {
            if (isset($criteria['entity_type']) && $auditLog->getEntityType() !== strtolower((string) $criteria['entity_type'])) {
                return false;
            }
            if (isset($criteria['entity_id']) && (string) $auditLog->getEntityId() !== (string) $criteria['entity_id']) {
                return false;
            }
            if (isset($criteria['event_name']) && $auditLog->getEventName() !== $criteria['event_name']) {
                return false;
            }
            if (isset($criteria['actor_id']) && (string) $auditLog->getActorId() !== (string) $criteria['actor_id']) {
                return false;
            }

            return true;
        }));
    }
}
