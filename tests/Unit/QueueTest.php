<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Models\QueueModel;
use App\Services\EmailService;
use App\Services\QueueService;
use PHPUnit\Framework\TestCase;

final class QueueTest extends TestCase
{
    private QueueModel $model;
    /** @var list<int> */
    private array $createdJobIds = [];

    protected function setUp(): void
    {
        $this->model = new QueueModel();
    }

    protected function tearDown(): void
    {
        foreach ($this->createdJobIds as $id) {
            $this->model->deleteJob($id);
        }
    }

    public function testPushJobAndRetrieve(): void
    {
        $id = $this->model->push(
            'email',
            'test_user@example.com',
            'Test User',
            'Teste Assunto Fila',
            '<p>Corpo de teste</p>',
            ['sample_meta' => 123],
            null,
            3
        );
        $this->createdJobIds[] = $id;

        $this->assertGreaterThan(0, $id);

        $job = $this->model->findById($id);
        $this->assertNotNull($job);
        $this->assertSame('email', $job['type']);
        $this->assertSame('test_user@example.com', $job['recipient_email']);
        $this->assertSame('Test User', $job['recipient_name']);
        $this->assertSame('Teste Assunto Fila', $job['subject']);
        $this->assertSame('pendente', $job['status']);
        $this->assertSame(0, (int) $job['attempts']);
    }

    public function testClaimAndMarkSent(): void
    {
        $id = $this->model->push(
            'email',
            'claim_test@example.com',
            'Claim Test',
            'Assunto Claim',
            '<p>Claim Body</p>'
        );
        $this->createdJobIds[] = $id;

        $claimed = $this->model->claimJobs(100);
        $found = false;
        foreach ($claimed as $job) {
            if ((int) $job['id'] === $id) {
                $found = true;
                $this->assertSame('processando', $job['status']);
                $this->assertSame(1, (int) $job['attempts']);
                break;
            }
        }
        $this->assertTrue($found, 'O job recém-criado deve ser retornado por claimJobs().');

        $this->assertTrue($this->model->markSent($id));
        $updated = $this->model->findById($id);
        $this->assertNotNull($updated);
        $this->assertSame('enviado', $updated['status']);
        $this->assertNotNull($updated['sent_at']);
    }

    public function testMarkFailedAndRetry(): void
    {
        $id = $this->model->push(
            'email',
            'fail_test@example.com',
            'Fail Test',
            'Assunto Fail',
            '<p>Fail Body</p>',
            null,
            null,
            1 // max_attempts = 1
        );
        $this->createdJobIds[] = $id;

        // Força tentativas = 1
        $this->model->claimJobs(100);

        $this->assertTrue($this->model->markFailed($id, 'Erro simulado'));
        $job = $this->model->findById($id);
        $this->assertNotNull($job);
        $this->assertSame('falhou', $job['status']);
        $this->assertSame('Erro simulado', $job['error_message']);

        // Reprocessa
        $this->assertTrue($this->model->retry($id));
        $jobRetried = $this->model->findById($id);
        $this->assertNotNull($jobRetried);
        $this->assertSame('pendente', $jobRetried['status']);
        $this->assertNull($jobRetried['error_message']);
    }

    public function testStatsAndPagination(): void
    {
        $stats = $this->model->getStats();
        $this->assertArrayHasKey('total', $stats);
        $this->assertArrayHasKey('pendente', $stats);
        $this->assertArrayHasKey('enviado', $stats);
        $this->assertArrayHasKey('falhou', $stats);

        $paginated = $this->model->getPaginated(1, 10);
        $this->assertArrayHasKey('items', $paginated);
        $this->assertArrayHasKey('total', $paginated);
        $this->assertArrayHasKey('page', $paginated);
        $this->assertArrayHasKey('total_pages', $paginated);
    }

    public function testTemplatesRendering(): void
    {
        $welcomeHtml = EmailService::renderTemplate('new_user_credentials', [
            'name' => 'Novo Usuário',
            'username' => 'novousuario',
            'password' => 'Senha123!@#',
            'role' => 'Editor',
            'loginUrl' => 'https://docmanager.local/login',
            'systemName' => 'DocManager',
        ]);
        $this->assertStringContainsString('Novo Usuário', $welcomeHtml);
        $this->assertStringContainsString('novousuario', $welcomeHtml);
        $this->assertStringContainsString('Senha123!@#', $welcomeHtml);
        $this->assertStringContainsString('https://docmanager.local/login', $welcomeHtml);

        $updatedHtml = EmailService::renderTemplate('document_updated', [
            'recipientName' => 'Seguidor Ativo',
            'docTitle' => 'Procedimento Operacional Padrao',
            'editorName' => 'Carlos Gerente',
            'viewUrl' => 'https://docmanager.local/docs/view/10',
            'excerpt' => 'Alterado o item 4 do manual...',
            'updatedAt' => '09/11/2026 14:00',
            'systemName' => 'DocManager',
        ]);
        $this->assertStringContainsString('Seguidor Ativo', $updatedHtml);
        $this->assertStringContainsString('Procedimento Operacional Padrao', $updatedHtml);
        $this->assertStringContainsString('Carlos Gerente', $updatedHtml);

        $followedHtml = EmailService::renderTemplate('document_followed', [
            'recipientName' => 'Leitor',
            'docTitle' => 'Política de Segurança',
            'viewUrl' => 'https://docmanager.local/docs/view/12',
            'systemName' => 'DocManager',
        ]);
        $this->assertStringContainsString('Leitor', $followedHtml);
        $this->assertStringContainsString('Política de Segurança', $followedHtml);
    }

    public function testQueueServicePushEmail(): void
    {
        $id = QueueService::pushEmail(
            'usuario_teste@docmanager.local',
            'Assunto Teste QueueService',
            '<h1>Conteúdo HTML</h1>',
            'Nome Teste'
        );
        $this->createdJobIds[] = $id;

        $this->assertGreaterThan(0, $id);
        $job = $this->model->findById($id);
        $this->assertNotNull($job);
        $this->assertSame('usuario_teste@docmanager.local', $job['recipient_email']);
        $this->assertSame('Nome Teste', $job['recipient_name']);
        $this->assertSame('Assunto Teste QueueService', $job['subject']);
    }
}

