<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Models\DocumentFollowerModel;
use App\Models\QueueModel;
use App\Models\UserModel;

class QueueService
{
    private const LOG_FILE = '/storage/logs/queue.log';

    /**
     * Enfileira um e-mail para envio assíncrono.
     *
     * @param array<string, mixed>|null $payload
     */
    public static function pushEmail(
        string $toEmail,
        string $subject,
        string $htmlBody,
        ?string $toName = null,
        ?array $payload = null,
        ?string $scheduledAt = null,
        int $maxAttempts = 3
    ): int {
        $model = new QueueModel();
        $id = $model->push(
            'email',
            $toEmail,
            $toName,
            $subject,
            $htmlBody,
            $payload,
            $scheduledAt,
            $maxAttempts
        );

        self::log('queued', "E-mail #{$id} enfileirado para {$toEmail} | Assunto: {$subject}");
        return $id;
    }

    /**
     * Processa um lote de jobs pendentes da fila.
     *
     * @return array{processed: int, sent: int, failed: int}
     */
    public static function process(int $limit = 50): array
    {
        $model = new QueueModel();
        $jobs = $model->claimJobs($limit);

        $results = [
            'processed' => count($jobs),
            'sent' => 0,
            'failed' => 0,
        ];

        if (empty($jobs)) {
            return $results;
        }

        self::log('batch_start', sprintf('Processando lote de %d job(s)...', count($jobs)));

        foreach ($jobs as $job) {
            $id = (int) $job['id'];
            $type = (string) ($job['type'] ?? 'email');

            try {
                if ($type === 'email') {
                    $toEmail = (string) ($job['recipient_email'] ?? '');
                    $subject = (string) ($job['subject'] ?? 'Notificação');
                    $body = (string) ($job['body'] ?? '');

                    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
                        $model->markFailed($id, "Destinatário de e-mail inválido: '{$toEmail}'", false);
                        $results['failed']++;
                        self::log('job_failed', "Job #{$id} descartado (e-mail inválido): {$toEmail}");
                        continue;
                    }

                    $sent = EmailService::send($toEmail, $subject, $body);
                    if ($sent) {
                        $model->markSent($id);
                        $results['sent']++;
                        self::log('job_sent', "Job #{$id} enviado com sucesso para {$toEmail}");
                    } else {
                        $model->markFailed($id, 'Falha no envio via EmailService (verifique email.log)');
                        $results['failed']++;
                        self::log('job_failed', "Job #{$id} falhou para {$toEmail}");
                    }
                } else {
                    // Outros tipos futuros de jobs
                    $model->markSent($id);
                    $results['sent']++;
                }
            } catch (\Throwable $e) {
                $err = get_class($e) . ': ' . $e->getMessage();
                $model->markFailed($id, $err);
                $results['failed']++;
                self::log('job_exception', "Job #{$id} erro inesperado: {$err}");
                Logger::log('queue_error', "Job #{$id} erro: {$err}");
            }
        }

        self::log('batch_end', sprintf('Fim do lote: %d enviado(s), %d falha(s)', $results['sent'], $results['failed']));
        return $results;
    }

    /**
     * Enfileira o e-mail com os dados de acesso para um usuário recém-criado.
     *
     * @param array<string, mixed> $user
     */
    public static function queueNewUserWelcome(array $user, string $plainPassword): ?int
    {
        $email = trim((string) ($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $systemName = defined('SYSTEM_NAME') ? (string) SYSTEM_NAME : (string) ($_ENV['SYSTEM_NAME'] ?? 'DocManager');
        $loginUrl = EmailService::absoluteUrl('/login');

        $html = EmailService::renderTemplate('new_user_credentials', [
            'name' => (string) ($user['name'] ?? $user['username'] ?? 'Usuário'),
            'username' => (string) ($user['username'] ?? ''),
            'password' => $plainPassword,
            'role' => (string) ($user['role'] ?? 'Visualizador'),
            'loginUrl' => $loginUrl,
            'systemName' => $systemName,
        ]);

        $subject = sprintf('Seus dados de acesso — %s', $systemName);

        return self::pushEmail(
            $email,
            $subject,
            $html,
            (string) ($user['name'] ?? ''),
            [
                'action' => 'new_user_credentials',
                'username' => (string) ($user['username'] ?? ''),
                'user_id' => $user['id'] ?? null,
            ]
        );
    }

    /**
     * Notifica por e-mail todos os seguidores de um documento atualizado.
     *
     * @param list<int>|null $followerIds
     */
    public static function queueDocumentUpdate(
        int $docId,
        string $docTitle,
        string $editorName,
        ?string $content = null,
        ?array $followerIds = null
    ): int {
        if ($followerIds === null) {
            $followerModel = new DocumentFollowerModel();
            $followerIds = $followerModel->getFollowers($docId);
        }

        if (empty($followerIds)) {
            return 0;
        }

        $db = Database::getInstance();
        $placeholders = implode(',', array_fill(0, count($followerIds), '?'));
        $stmt = $db->prepare(
            "SELECT id, name, username, email FROM cp_users
             WHERE id IN ({$placeholders}) AND status = 'ativo' AND email IS NOT NULL AND email != ''"
        );
        $stmt->execute($followerIds);
        $users = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        if (empty($users)) {
            return 0;
        }

        $systemName = defined('SYSTEM_NAME') ? (string) SYSTEM_NAME : (string) ($_ENV['SYSTEM_NAME'] ?? 'DocManager');
        $viewUrl = EmailService::absoluteUrl('/docs/view/' . $docId);
        $excerpt = $content !== null ? EmailService::excerpt($content, 180) : null;
        $updatedAt = date('d/m/Y H:i');
        $subject = sprintf('[Atualização] Documento: %s', $docTitle);

        $queuedCount = 0;
        foreach ($users as $u) {
            $toEmail = trim((string) ($u['email'] ?? ''));
            if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $toName = (string) ($u['name'] ?? $u['username'] ?? 'Usuário');
            $html = EmailService::renderTemplate('document_updated', [
                'recipientName' => $toName,
                'docTitle' => $docTitle,
                'editorName' => $editorName,
                'viewUrl' => $viewUrl,
                'excerpt' => $excerpt,
                'updatedAt' => $updatedAt,
                'systemName' => $systemName,
            ]);

            self::pushEmail(
                $toEmail,
                $subject,
                $html,
                $toName,
                [
                    'action' => 'document_updated',
                    'doc_id' => $docId,
                    'user_id' => (int) $u['id'],
                ]
            );
            $queuedCount++;
        }

        return $queuedCount;
    }

    /**
     * Envia e-mail de confirmação quando o usuário segue um documento.
     */
    public static function queueDocumentFollowed(int $userId, int $docId, string $docTitle): ?int
    {
        $userModel = new UserModel();
        $user = $userModel->findById($userId);
        if ($user === null) {
            return null;
        }

        $email = trim((string) ($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $systemName = defined('SYSTEM_NAME') ? (string) SYSTEM_NAME : (string) ($_ENV['SYSTEM_NAME'] ?? 'DocManager');
        $viewUrl = EmailService::absoluteUrl('/docs/view/' . $docId);
        $toName = (string) ($user['name'] ?? $user['username'] ?? 'Usuário');

        $html = EmailService::renderTemplate('document_followed', [
            'recipientName' => $toName,
            'docTitle' => $docTitle,
            'viewUrl' => $viewUrl,
            'systemName' => $systemName,
        ]);

        $subject = sprintf('[Acompanhamento Ativado] %s', $docTitle);

        return self::pushEmail(
            $email,
            $subject,
            $html,
            $toName,
            [
                'action' => 'document_followed',
                'doc_id' => $docId,
                'user_id' => $userId,
            ]
        );
    }

    private static function log(string $level, string $message): void
    {
        $line = sprintf(
            "[%s] %-14s | %s\n",
            date('Y-m-d H:i:s'),
            $level,
            $message
        );
        @file_put_contents(ROOT_DIR . self::LOG_FILE, $line, FILE_APPEND | LOCK_EX);
    }
}
