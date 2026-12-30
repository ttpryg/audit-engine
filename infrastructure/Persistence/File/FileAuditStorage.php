<?php

declare(strict_types=1);

namespace Ttpryg\AuditEngine\Infrastructure\Persistence\File;

use DateTimeImmutable;
use Ttpryg\AuditEngine\Domain\Entity\AuditLog;
use Ttpryg\AuditEngine\Domain\Repository\AuditRepositoryInterface;
use Ttpryg\AuditEngine\Domain\ValueObject\Ulid;

class FileAuditStorage implements AuditRepositoryInterface
{
    private readonly string $storagePath;

    public function __construct(?string $storagePath = null, private readonly string $idPrefix = AuditLog::DEFAULT_ID_PREFIX)
    {
        $this->storagePath = rtrim($storagePath ?? sys_get_temp_dir().'/audit_engine_logs', '/');
        if (! is_dir($this->storagePath)) {
            mkdir($this->storagePath, 0755, recursive: true);
        }
    }

    public function save(AuditLog $auditLog): AuditLog
    {
        if ($auditLog->getId() === null) {
            $auditLog->setId(Ulid::generate($this->idPrefix));
        }

        $filename = $this->storagePath.'/log_'.date('Y-m-d').'.jsonl';
        $entry = json_encode($auditLog->toArray()).PHP_EOL;

        file_put_contents($filename, $entry, FILE_APPEND | LOCK_EX);

        return $auditLog;
    }

    public function findById(int|string $id): ?AuditLog
    {
        $logs = $this->readAllLogs();
        foreach ($logs as $log) {
            if ((string) $log->getId() === (string) $id) {
                return $log;
            }
        }

        return null;
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByEntity(string $entityType, string|int $entityId, int $limit = 50, int $offset = 0): array
    {
        $logs = $this->readAllLogs();
        $filtered = array_filter($logs, fn (AuditLog $auditLog): bool => $auditLog->getEntityType() === strtolower($entityType) && (string) $auditLog->getEntityId() === (string) $entityId);

        return array_slice(array_values($filtered), $offset, $limit);
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByActor(int|string $actorId, int $limit = 50, int $offset = 0): array
    {
        $logs = $this->readAllLogs();
        $filtered = array_filter($logs, fn (AuditLog $auditLog): bool => (string) $auditLog->getActorId() === (string) $actorId);

        return array_slice(array_values($filtered), $offset, $limit);
    }

    /**
     * @return array<int, AuditLog>
     */
    public function findByEvent(string $eventName, int $limit = 50, int $offset = 0): array
    {
        $logs = $this->readAllLogs();
        $filtered = array_filter($logs, fn (AuditLog $auditLog): bool => $auditLog->getEventName() === $eventName);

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
        $logs = $this->readAllLogs();

        return array_values(array_filter($logs, function (AuditLog $auditLog) use ($criteria): bool {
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

    /**
     * @return array<int, AuditLog>
     */
    private function readAllLogs(): array
    {
        $files = glob($this->storagePath.'/log_*.jsonl') ?: [];
        $results = [];

        foreach ($files as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                continue;
            }

            foreach ($lines as $line) {
                $data = json_decode($line, associative: true);
                if (is_array($data)) {
                    $results[] = new AuditLog(
                        eventName: $data['event_name'],
                        entityType: $data['entity_type'],
                        entityId: $data['entity_id'],
                        oldValues: $data['old_values'] ?? null,
                        newValues: $data['new_values'] ?? null,
                        actorId: $data['actor_id'] ?? null,
                        ipAddress: $data['ip_address'] ?? null,
                        userAgent: $data['user_agent'] ?? null,
                        id: $data['id'] ?? null,
                        createdAt: ! empty($data['created_at']) ? new DateTimeImmutable($data['created_at']) : null
                    );
                }
            }
        }

        return $results;
    }
}
