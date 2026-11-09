<?php
declare(strict_types=1);

use App\Core\Controller;
?>

<div class="page-header-row" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; flex-wrap: wrap;">
  <div class="page-title-wrap" style="display: flex; align-items: center; gap: 0.75rem; min-width: 0;">
    <div class="page-title-badge">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width: 22px; height: 22px;"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
    </div>
    <div style="min-width: 0;">
      <h1 class="page-title" style="margin: 0; line-height: 1.2;">Fila de Envios &amp; Processamento</h1>
      <p class="page-pretitle page-pretitle-sub" style="margin: 3px 0 0; font-size: 13px; color: var(--text-muted); max-width: 620px;">
        Monitore e gerencie e-mails e notificações assíncronas do sistema.
      </p>
    </div>
  </div>
  <div class="page-actions" style="display: flex; gap: 0.5rem; align-items: center; flex-shrink: 0;">
    <button class="btn btn-outline" id="btnReprocessarFalhas" onclick="reprocessarFalhas()" title="Recolocar todos os itens com falha de volta em pendente">
      <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 4px;"><path d="M1 4v6h6M23 20v-6h-6"/><path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"/></svg>
      <span>Reprocessar Falhas</span>
    </button>
    <button class="btn btn-outline" id="btnLimparEnviados" onclick="limparEnviados()" title="Limpar do histórico envios concluídos há mais de 30 dias">
      <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 4px;"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
      <span>Limpar Antigos</span>
    </button>
    <button class="btn btn-primary" id="btnProcessarAgora" onclick="processarFilaAgora()" title="Disparar processamento imediato dos itens pendentes da fila">
      <svg id="iconProcessar" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 4px;"><polygon points="5 3 19 12 5 21 5 3"/></svg>
      <span id="txtProcessar">Processar Fila Agora</span>
    </button>
  </div>
</div>

<!-- ─── CARDS DE ESTATÍSTICAS (KPIs) ────────────────────────────────────── -->
<div class="reports-kpi-grid" style="margin-bottom: 1.25rem;">
  <div class="reports-kpi-card">
    <div class="reports-kpi-icon teal">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
    </div>
    <div>
      <span class="reports-kpi-val" id="statTotal">0</span>
      <span class="reports-kpi-lbl">Total na Fila</span>
      <span class="reports-kpi-sub">Todos os registros</span>
    </div>
  </div>

  <div class="reports-kpi-card">
    <div class="reports-kpi-icon amber">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
    </div>
    <div>
      <span class="reports-kpi-val" id="statPendente">0</span>
      <span class="reports-kpi-lbl">Pendentes</span>
      <span class="reports-kpi-sub">Aguardando envio</span>
    </div>
  </div>

  <div class="reports-kpi-card">
    <div class="reports-kpi-icon blue">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    </div>
    <div>
      <span class="reports-kpi-val" id="statEnviado">0</span>
      <span class="reports-kpi-lbl">Enviados</span>
      <span class="reports-kpi-sub">Disparados com sucesso</span>
    </div>
  </div>

  <div class="reports-kpi-card">
    <div class="reports-kpi-icon red">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
    </div>
    <div>
      <span class="reports-kpi-val" id="statFalhou">0</span>
      <span class="reports-kpi-lbl">Falhas</span>
      <span class="reports-kpi-sub">Necessitam atenção</span>
    </div>
  </div>
</div>

<!-- ─── BARRA DE FILTROS & BUSCA ─────────────────────────────────────────── -->
<div class="card mb-16">
  <div class="card-body" style="padding: 1rem 1.25rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem;">
    <!-- Pílulas de Status -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap;" id="statusFilterPills">
      <button type="button" class="btn btn-primary btn-sm queue-filter-btn active" data-status="" onclick="setQueueFilter('', event)">
        Todos
      </button>
      <button type="button" class="btn btn-secondary btn-sm queue-filter-btn" data-status="pendente" onclick="setQueueFilter('pendente', event)">
        Pendentes
      </button>
      <button type="button" class="btn btn-secondary btn-sm queue-filter-btn" data-status="enviado" onclick="setQueueFilter('enviado', event)">
        Enviados
      </button>
      <button type="button" class="btn btn-secondary btn-sm queue-filter-btn" data-status="falhou" onclick="setQueueFilter('falhou', event)">
        Falhas
      </button>
    </div>

    <!-- Campo de Busca e Atualização -->
    <div style="display: flex; gap: 0.6rem; align-items: center; flex: 1; max-width: 420px; min-width: 260px;">
      <div style="position: relative; width: 100%;">
        <input type="text"
               id="queueSearchInput"
               class="form-control"
               placeholder="Buscar destinatário ou assunto..."
               style="padding-left: 32px; height: 36px; font-size: 0.88rem;"
               onkeydown="if(event.key==='Enter') buscarFila()" />
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      </div>
      <button class="btn btn-outline btn-sm" onclick="buscarFila()" title="Pesquisar">
        Filtrar
      </button>
      <button class="btn btn-outline btn-sm" onclick="carregarFila(state.page)" title="Atualizar dados agora">
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 4v6h-6M1 20v-6h6"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
      </button>
    </div>
  </div>
</div>

<!-- ─── TABELA DE ITENS DA FILA ──────────────────────────────────────────── -->
<div class="card">
  <div class="table-responsive">
    <table class="table" id="queueTable">
      <thead>
        <tr>
          <th style="width: 70px;">#ID</th>
          <th style="width: 90px;">Tipo</th>
          <th>Destinatário</th>
          <th>Assunto</th>
          <th style="width: 120px;">Status</th>
          <th style="width: 90px; text-align: center;">Tentativas</th>
          <th style="width: 150px;">Criado em</th>
          <th style="width: 150px;">Enviado em</th>
          <th class="th-actions" style="text-align: right; width: 140px;">Ações</th>
        </tr>
      </thead>
      <tbody id="queueTableBody">
        <tr>
          <td colspan="9" style="text-align: center; padding: 2.5rem; color: var(--text-muted);">
            Carregando itens da fila...
          </td>
        </tr>
      </tbody>
    </table>
  </div>
  <div class="card-footer" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; padding: 0.85rem 1.25rem;">
    <div id="queueTotalInfo" style="font-size: 0.85rem; color: var(--text-muted);">
      Exibindo 0 itens
    </div>
    <div class="pagination-footer" id="queuePagination"></div>
  </div>
</div>

<!-- ─── MODAL DE DETALHES & PREVIEW DO E-MAIL ───────────────────────────── -->
<div class="modal-backdrop" id="modalQueueBG" hidden>
  <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="modalQueueTitulo" style="max-width: 720px; width: 95%;">
    <div class="modal-header">
      <h3 class="modal-title" id="modalQueueTitulo" style="display: flex; align-items: center; gap: 0.5rem;">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--primary);"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
        <span>Detalhes do Item da Fila</span>
      </h3>
      <button class="modal-close" onclick="fecharModalQueue()" title="Fechar" aria-label="Fechar modal">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>
    <div class="modal-body" style="max-height: 75vh; overflow-y: auto;">
      <div id="modalQueueDetails" style="margin-bottom: 1rem;">
        <!-- Preenchido dinamicamente via JS -->
      </div>

      <div style="margin-top: 1.25rem;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
          <label class="form-label" style="margin: 0; font-weight: 700;">Pré-visualização do Corpo da Mensagem (HTML):</label>
          <span style="font-size: 0.78rem; color: var(--text-muted);" id="modalQueueTypeHint"></span>
        </div>
        <div id="modalQueueHtmlContainer" style="border: 1px solid var(--border-color); border-radius: 8px; background: #ffffff; padding: 12px; min-height: 180px; max-height: 380px; overflow-y: auto;">
          <!-- HTML do e-mail inserido aqui via iframe seguro ou shadow -->
          <iframe id="modalQueueIframe" style="width: 100%; height: 350px; border: none; background: #ffffff;"></iframe>
        </div>
      </div>
    </div>
    <div class="modal-footer" style="display: flex; justify-content: space-between; align-items: center;">
      <div id="modalQueueFooterActions">
        <!-- Ações contextuais como Reprocessar ou Excluir -->
      </div>
      <button class="btn btn-outline" onclick="fecharModalQueue()">Fechar</button>
    </div>
  </div>
</div>

