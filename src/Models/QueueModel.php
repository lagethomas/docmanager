<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Repository;

class QueueModel extends Repository
{
    protected string $table = 'cp_queue';

    /**
     * Adiciona um novo job à fila.
     *
     * @param array<string, mixed>|null $payload
     */
    public function push(
        string $type,
        ?string $toEmail,
        ?string $toName,
        ?string $subject,
        ?string $body,
        ?array $payload = null,
        ?string $scheduledAt = null,
        int $maxAttempts = 3
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO cp_queue (type, recipient_email, recipient_name, subject, body, payload, status, attempts, max_attempts, scheduled_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $type,
            $toEmail !== null ? trim($toEmail) : null,
            $toName !== null ? trim($toName) : null,
            $subject,
            $body,
            $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
            'pendente',
            0,
            $maxAttempts > 0 ? $maxAttempts : 3,
            $scheduledAt,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Busca os próximos jobs elegíveis para processamento e tenta reservá-los.
     *
     * @return list<array<string, mixed>>
     */
    public function claimJobs(int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));

        // Seleciona IDs candidatos
        $stmt = $this->db->prepare(
            'SELECT id FROM cp_queue
             WHERE status = :status
               AND (scheduled_at IS NULL OR scheduled_at <= NOW())
               AND attempts < max_attempts
             ORDER BY id ASC
             LIMIT ' . (int) $limit
        );
        $stmt->execute(['status' => 'pendente']);
        $candidateIds = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        if (empty($candidateIds)) {
            return [];
        }

        $claimed = [];
        $claimStmt = $this->db->prepare(
            "UPDATE cp_queue
             SET status = 'processando', attempts = attempts + 1
             WHERE id = ? AND status = 'pendente'"
        );

        $fetchStmt = $this->db->prepare('SELECT * FROM cp_queue WHERE id = ?');

        foreach ($candidateIds as $id) {
            $intId = (int) $id;
            $claimStmt->execute([$intId]);
            if ($claimStmt->rowCount() > 0) {
                $fetchStmt->execute([$intId]);
                $row = $fetchStmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $claimed[] = $row;
                }
            }
        }

        return $claimed;
    }

    /**
     * Marca o job como enviado com sucesso.
     */
    public function markSent(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE cp_queue
             SET status = 'enviado', sent_at = NOW(), error_message = NULL
             WHERE id = ?"
        );
        return $stmt->execute([$id]);
    }

    /**
     * Marca o job com falha. Se excedeu tentativas, define status 'falhou'; senão, volta para 'pendente'.
     */
    public function markFailed(int $id, string $errorMessage, bool $allowRetry = true): bool
    {
        $job = $this->findById($id);
        if ($job === null) {
            return false;
        }

        $attempts = (int) ($job['attempts'] ?? 1);
        $maxAttempts = (int) ($job['max_attempts'] ?? 3);

        $newStatus = ($attempts >= $maxAttempts || !$allowRetry) ? 'falhou' : 'pendente';

        $stmt = $this->db->prepare(
            'UPDATE cp_queue
             SET status = ?, error_message = ?
             WHERE id = ?'
        );
        return $stmt->execute([$newStatus, mb_substr($errorMessage, 0, 2000), $id]);
    }

    /**
     * Recoloca um job específico com falha de volta em 'pendente'.
     */
    public function retry(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE cp_queue
             SET status = 'pendente', error_message = NULL
             WHERE id = ?"
        );
        return $stmt->execute([$id]);
    }

    /**
     * Recoloca todos os jobs com falha de volta em 'pendente'.
     */
    public function retryAllFailed(): int
    {
        $stmt = $this->db->prepare(
            "UPDATE cp_queue
             SET status = 'pendente', attempts = 0, error_message = NULL
             WHERE status = 'falhou'"
        );
        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * Deleta um job da fila.
     */
    public function deleteJob(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM cp_queue WHERE id = ?');
        return $stmt->execute([$id]);
    }

    /**
     * Remove jobs enviados com sucesso anteriores a X dias.
     */
    public function clearSent(int $olderThanDays = 30): int
    {
        $days = max(1, $olderThanDays);
        $stmt = $this->db->prepare(
            "DELETE FROM cp_queue
             WHERE status = 'enviado' AND sent_at < (NOW() - INTERVAL {$days} DAY)"
        );
        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * Retorna job por ID.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM cp_queue WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Retorna estatísticas de contagem por status.
     *
     * @return array{total: int, pendente: int, processando: int, enviado: int, falhou: int}
     */
    public function getStats(): array
    {
        $stmt = $this->db->query(
            "SELECT status, COUNT(*) as cnt FROM cp_queue GROUP BY status"
        );
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $stats = [
            'total' => 0,
            'pendente' => 0,
            'processando' => 0,
            'enviado' => 0,
            'falhou' => 0,
        ];

        foreach ($rows as $row) {
            $st = (string) $row['status'];
            $c = (int) $row['cnt'];
            if (isset($stats[$st])) {
                $stats[$st] = $c;
            }
            $stats['total'] += $c;
        }

        return $stats;
    }

    /**
     * Retorna lista paginada e filtrada de jobs.
     *
     * @return array{
     *     items: list<array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function getPaginated(int $page = 1, int $perPage = 20, ?string $status = null, ?string $search = null): array
    {
        $page = max(1, $page);
        $perPage = max(5, min($perPage, 100));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];

        if ($status !== null && $status !== '' && in_array($status, ['pendente', 'processando', 'enviado', 'falhou'], true)) {
            $where[] = 'status = :status';
            $params['status'] = $status;
        }

        if ($search !== null && trim($search) !== '') {
            $where[] = '(recipient_email LIKE :search OR recipient_name LIKE :search OR subject LIKE :search)';
            $params['search'] = '%' . trim($search) . '%';
        }

        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        // Contagem total
        $countSql = "SELECT COUNT(*) FROM cp_queue {$whereClause}";
        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Itens
        $sql = "SELECT id, type, recipient_email, recipient_name, subject, status, attempts, max_attempts, error_message, scheduled_at, sent_at, created_at, updated_at
                FROM cp_queue
                {$whereClause}
                ORDER BY id DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        /** @var list<array<string, mixed>> $items */
        $items = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $totalPages = (int) ceil($total / $perPage);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages > 0 ? $totalPages : 1,
        ];
    }
}

