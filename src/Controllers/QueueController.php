<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Logger;
use App\Models\QueueModel;
use App\Services\QueueService;

class QueueController extends Controller
{
    public function index(): void
    {
        $this->render('fila/index', [
            'title' => 'Fila de Processamento & Envios — ' . (defined('SYSTEM_NAME') ? SYSTEM_NAME : 'DocManager'),
            'user' => Auth::user(),
            'csrfToken' => CSRF::token(),
            'page' => 'fila',
        ], 'header');
    }

    public function apiList(): void
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 20;
        $status = isset($_GET['status']) && $_GET['status'] !== '' ? sanitize_input((string) $_GET['status']) : null;
        $search = isset($_GET['search']) && $_GET['search'] !== '' ? sanitize_input((string) $_GET['search']) : null;

        $model = new QueueModel();
        $paginated = $model->getPaginated($page, $perPage, $status, $search);
        $stats = $model->getStats();

        $this->jsonOk([
            'items' => $paginated['items'],
            'pagination' => [
                'page' => $paginated['page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'total_pages' => $paginated['total_pages'],
            ],
            'stats' => $stats,
        ]);
    }

    public function apiGet(string $id): void
    {
        $intId = (int) $id;
        $model = new QueueModel();
        $job = $model->findById($intId);

        if ($job === null) {
            $this->jsonError('Item da fila não encontrado.', 404);
            return;
        }

        $this->jsonOk(['item' => $job]);
    }

    public function apiProcess(): void
    {
        $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 30;
        $limit = max(1, min($limit, 100));

        $results = QueueService::process($limit);
        Logger::log('queue_manual_process', sprintf('Processamento manual acionado: %d processados, %d enviados, %d falhas', $results['processed'], $results['sent'], $results['failed']));

        $this->jsonOk([
            'results' => $results,
            'message' => sprintf('Processamento concluído: %d processados, %d enviados, %d falhas.', $results['processed'], $results['sent'], $results['failed']),
        ]);
    }

    public function apiRetry(string $id): void
    {
        $intId = (int) $id;
        $model = new QueueModel();
        $job = $model->findById($intId);

        if ($job === null) {
            $this->jsonError('Item da fila não encontrado.', 404);
            return;
        }

        $model->retry($intId);
        Logger::log('queue_retry_job', "Job #{$intId} recolocado em pendente manualmente.");

        $this->jsonOk(['message' => "Job #{$intId} recolocado na fila para reprocessamento."]);
    }

    public function apiRetryAll(): void
    {
        $model = new QueueModel();
        $count = $model->retryAllFailed();
        Logger::log('queue_retry_all', "Todos os jobs com falha recolocados em pendente ({$count} registros).");

        $this->jsonOk([
            'count' => $count,
            'message' => sprintf('%d job(s) com falha recolocado(s) na fila.', $count),
        ]);
    }

    public function apiDelete(string $id): void
    {
        $intId = (int) $id;
        $model = new QueueModel();
        $job = $model->findById($intId);

        if ($job === null) {
            $this->jsonError('Item da fila não encontrado.', 404);
            return;
        }

        $model->deleteJob($intId);
        Logger::log('queue_delete_job', "Job #{$intId} removido da fila.");

        $this->jsonOk(['message' => "Job #{$intId} removido com sucesso."]);
    }

    public function apiClearSent(): void
    {
        $days = isset($_POST['days']) ? (int) $_POST['days'] : 30;
        $model = new QueueModel();
        $count = $model->clearSent($days);
        Logger::log('queue_clear_sent', "Registros enviados anteriores a {$days} dias removidos ({$count} registros).");

        $this->jsonOk([
            'count' => $count,
            'message' => sprintf('%d registro(s) de envio limpos com sucesso.', $count),
        ]);
    }
}

