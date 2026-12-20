/**
 * Script de gestão da Fila de Envios e Processamento (cp_queue)
 */
(function () {
  'use strict';

  const state = {
    page: 1,
    perPage: 20,
    status: '',
    search: '',
  };

  window.state = state;

  document.addEventListener('DOMContentLoaded', function () {
    carregarFila(1);

    // Auto-refresh suave a cada 20 segundos se houver itens pendentes
    setInterval(() => {
      const pendenteEl = document.getElementById('statPendente');
      if (pendenteEl && parseInt(pendenteEl.textContent || '0', 10) > 0) {
        carregarFila(state.page, true);
      }
    }, 20000);
  });

  window.setQueueFilter = function (status, event) {
    state.status = status;
    state.page = 1;

    document.querySelectorAll('.queue-filter-btn').forEach((btn) => {
      btn.classList.remove('active', 'btn-primary');
      btn.classList.add('btn-secondary');
    });

    if (event && event.currentTarget) {
      event.currentTarget.classList.add('active', 'btn-primary');
      event.currentTarget.classList.remove('btn-secondary');
    }

    carregarFila(1);
  };

  window.buscarFila = function () {
    const input = document.getElementById('queueSearchInput');
    state.search = input ? input.value.trim() : '';
    state.page = 1;
    carregarFila(1);
  };

  window.carregarFila = async function (page = 1, silent = false) {
    state.page = page;
    const tbody = document.getElementById('queueTableBody');
    if (!tbody) return;

    if (!silent) {
      tbody.innerHTML = `
        <tr>
          <td colspan="9" style="text-align: center; padding: 2.5rem; color: var(--text-muted);">
            <div style="display: inline-flex; align-items: center; gap: 8px;">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" class="spin"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
              <span>Carregando dados da fila...</span>
            </div>
          </td>
        </tr>
      `;
    }

    try {
      const params = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.perPage),
      });
      if (state.status) params.append('status', state.status);
      if (state.search) params.append('search', state.search);

      const resp = await fetch(`/api/queue?${params.toString()}`, {
        headers: { Accept: 'application/json' },
      });
      const data = await resp.json();

      if (!data.ok) {
        throw new Error(data.error || 'Erro ao carregar fila.');
      }

      atualizarStats(data.stats || {});
      renderizarTabela(data.items || []);
      renderizarPaginacao(data.pagination || {});
    } catch (err) {
      console.error(err);
      tbody.innerHTML = `
        <tr>
          <td colspan="9" style="text-align: center; padding: 2rem; color: var(--danger);">
            Erro ao carregar itens da fila: ${escapeHtml(err.message)}
          </td>
        </tr>
      `;
    }
  };

  function atualizarStats(stats) {
    const total = stats.total || 0;
    const pendente = (stats.pendente || 0) + (stats.processando || 0);
    const enviado = stats.enviado || 0;
    const falhou = stats.falhou || 0;

    const elTotal = document.getElementById('statTotal');
    const elPendente = document.getElementById('statPendente');
    const elEnviado = document.getElementById('statEnviado');
    const elFalhou = document.getElementById('statFalhou');

    if (elTotal) elTotal.textContent = total;
    if (elPendente) elPendente.textContent = pendente;
    if (elEnviado) elEnviado.textContent = enviado;
    if (elFalhou) elFalhou.textContent = falhou;
  }

  function renderizarTabela(items) {
    const tbody = document.getElementById('queueTableBody');
    if (!tbody) return;

    if (items.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="9" style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
            <svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom: 0.5rem; opacity: 0.6;"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
            <div style="font-weight: 600; font-size: 0.95rem;">Nenhum item encontrado na fila.</div>
            <div style="font-size: 0.82rem; margin-top: 4px;">Não há e-mails ou notificações correspondentes aos filtros selecionados.</div>
          </td>
        </tr>
      `;
      return;
    }

    tbody.innerHTML = items
      .map((item) => {
        const id = item.id;
        const typeBadge = `<span class="badge" style="font-size: 0.72rem; text-transform: uppercase; background: var(--bg-hover); color: var(--text-muted);">${escapeHtml(item.type || 'email')}</span>`;

        let statusBadge = '';
        if (item.status === 'pendente') {
          statusBadge = '<span class="kanban-label kanban-label-yellow" style="font-size: 0.75rem; padding: 2px 8px;">Pendente</span>';
        } else if (item.status === 'processando') {
          statusBadge = '<span class="kanban-label kanban-label-blue" style="font-size: 0.75rem; padding: 2px 8px;">Processando</span>';
        } else if (item.status === 'enviado') {
          statusBadge = '<span class="kanban-label kanban-label-green" style="font-size: 0.75rem; padding: 2px 8px;">Enviado</span>';
        } else {
          statusBadge = '<span class="kanban-label kanban-label-red" style="font-size: 0.75rem; padding: 2px 8px;" title="' + escapeHtml(item.error_message || '') + '">Falhou</span>';
        }

        const recipient = item.recipient_name
          ? `<strong>${escapeHtml(item.recipient_name)}</strong><br><span style="font-size: 0.8rem; color: var(--text-muted);">${escapeHtml(item.recipient_email || '')}</span>`
          : `<span>${escapeHtml(item.recipient_email || '-')}</span>`;

        const subject = escapeHtml(item.subject || '(Sem assunto)');
        const attempts = `${item.attempts || 0} / ${item.max_attempts || 3}`;
        const createdAt = formatarData(item.created_at);
        const sentAt = item.sent_at ? formatarData(item.sent_at) : '<span style="color: var(--text-muted); font-size: 0.8rem;">-</span>';

        return `
          <tr>
            <td style="font-family: monospace; font-size: 0.82rem; color: var(--text-muted);">#${id}</td>
            <td>${typeBadge}</td>
            <td>${recipient}</td>
            <td style="max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${subject}">${subject}</td>
            <td>${statusBadge}</td>
            <td style="text-align: center; font-size: 0.82rem;">${attempts}</td>
            <td style="font-size: 0.82rem; color: var(--text-muted); white-space: nowrap;">${createdAt}</td>
            <td style="font-size: 0.82rem; color: var(--text-muted); white-space: nowrap;">${sentAt}</td>
            <td class="td-actions" style="text-align: right; white-space: nowrap;">
              <button class="btn btn-outline btn-xs" onclick="verDetalhes(${id})" title="Ver conteúdo do e-mail e detalhes">
                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/></svg>
                Ver
              </button>
              ${
                item.status === 'falhou' || item.status === 'pendente'
                  ? `<button class="btn btn-outline btn-xs" onclick="reprocessarItem(${id})" title="Reprocessar agora">
                      <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 4v6h6M23 20v-6h-6"/><path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"/></svg>
                    </button>`
                  : ''
              }
              <button class="btn btn-outline btn-xs text-danger" onclick="excluirItem(${id})" title="Excluir item da fila">
                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
              </button>
            </td>
          </tr>
        `;
      })
      .join('');
  }

  function renderizarPaginacao(pagination) {
    const totalInfo = document.getElementById('queueTotalInfo');
    const container = document.getElementById('queuePagination');
    if (!container) return;

    const page = pagination.page || 1;
    const totalPages = pagination.total_pages || 1;
    const total = pagination.total || 0;

    if (totalInfo) {
      totalInfo.textContent = `Exibindo ${total > 0 ? (page - 1) * state.perPage + 1 : 0} a ${Math.min(page * state.perPage, total)} de ${total} item(ns)`;
    }

    if (totalPages <= 1) {
      container.innerHTML = '';
      return;
    }

    let html = `<div style="display: flex; gap: 4px; align-items: center;">`;

    if (page > 1) {
      html += `<button class="btn btn-outline btn-xs" onclick="carregarFila(${page - 1})">Anterior</button>`;
    }

    for (let p = Math.max(1, page - 2); p <= Math.min(totalPages, page + 2); p++) {
      const activeClass = p === page ? 'btn-primary' : 'btn-outline';
      html += `<button class="btn ${activeClass} btn-xs" onclick="carregarFila(${p})">${p}</button>`;
    }

    if (page < totalPages) {
      html += `<button class="btn btn-outline btn-xs" onclick="carregarFila(${page + 1})">Próxima</button>`;
    }

    html += `</div>`;
    container.innerHTML = html;
  }

  window.processarFilaAgora = async function () {
    const btn = document.getElementById('btnProcessarAgora');
    const txt = document.getElementById('txtProcessar');
    const icon = document.getElementById('iconProcessar');

    if (btn) btn.disabled = true;
    if (txt) txt.textContent = 'Processando...';
    if (icon) icon.classList.add('spin');

    try {
      const resp = await fetch('/api/queue/process', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': window.CSRF_TOKEN || '',
          Accept: 'application/json',
        },
        body: JSON.stringify({ limit: 50 }),
      });
      const data = await resp.json();

      if (!data.ok) {
        throw new Error(data.error || 'Falha ao processar fila.');
      }

      showToast(data.message || 'Fila processada com sucesso!', 'success');
      await carregarFila(state.page);
    } catch (err) {
      console.error(err);
      showToast(err.message, 'error');
    } finally {
      if (btn) btn.disabled = false;
      if (txt) txt.textContent = 'Processar Fila Agora';
      if (icon) icon.classList.remove('spin');
    }
  };

  window.reprocessarFalhas = function () {
    modalConfirm('Deseja recolocar todos os itens com falha de volta em status pendente para novo envio?', async () => {
      try {
        const resp = await fetch('/api/queue/retry-all', {
          method: 'POST',
          headers: {
            'X-CSRF-Token': window.CSRF_TOKEN || '',
            Accept: 'application/json',
          },
        });
        const data = await resp.json();
        if (!data.ok) throw new Error(data.error || 'Erro ao reprocessar.');
        showToast(data.message || 'Itens com falha recolocados na fila!', 'success');
        carregarFila(1);
      } catch (err) {
        showToast(err.message, 'error');
      }
    });
  };

  window.limparEnviados = function () {
    modalConfirm('Deseja limpar do histórico os envios concluídos com mais de 30 dias?', async () => {
      try {
        const resp = await fetch('/api/queue/clear-sent', {
          method: 'POST',
          headers: {
            'X-CSRF-Token': window.CSRF_TOKEN || '',
            'Content-Type': 'application/json',
            Accept: 'application/json',
          },
          body: JSON.stringify({ days: 30 }),
        });
        const data = await resp.json();
        if (!data.ok) throw new Error(data.error || 'Erro ao limpar.');
        showToast(data.message || 'Registros antigos limpos com sucesso!', 'success');
        carregarFila(1);
      } catch (err) {
        showToast(err.message, 'error');
      }
    });
  };

  window.reprocessarItem = async function (id) {
    try {
      const resp = await fetch(`/api/queue/${id}/retry`, {
        method: 'POST',
        headers: {
          'X-CSRF-Token': window.CSRF_TOKEN || '',
          Accept: 'application/json',
        },
      });
      const data = await resp.json();
      if (!data.ok) throw new Error(data.error || 'Erro ao reprocessar item.');
      showToast(data.message || 'Item recolocado na fila!', 'success');
      carregarFila(state.page, true);
    } catch (err) {
      showToast(err.message, 'error');
    }
  };

  window.excluirItem = function (id) {
    modalConfirm(`Deseja realmente remover o job #${id} da fila de processamento?`, async () => {
      try {
        const resp = await fetch(`/api/queue/${id}`, {
          method: 'DELETE',
          headers: {
            'X-CSRF-Token': window.CSRF_TOKEN || '',
            Accept: 'application/json',
          },
        });
        const data = await resp.json();
        if (!data.ok) throw new Error(data.error || 'Erro ao excluir item.');
        showToast(data.message || 'Item removido da fila.', 'success');
        carregarFila(state.page);
        fecharModalQueue();
      } catch (err) {
        showToast(err.message, 'error');
      }
    });
  };

  window.verDetalhes = async function (id) {
    try {
      const resp = await fetch(`/api/queue/${id}`, {
        headers: { Accept: 'application/json' },
      });
      const data = await resp.json();

      if (!data.ok || !data.item) {
        throw new Error(data.error || 'Job não encontrado.');
      }

      const job = data.item;
      const detailsContainer = document.getElementById('modalQueueDetails');
      const iframe = document.getElementById('modalQueueIframe');
      const footerActions = document.getElementById('modalQueueFooterActions');
      const typeHint = document.getElementById('modalQueueTypeHint');

      let errBox = '';
      if (job.error_message) {
        errBox = `
          <div style="background: #fee2e2; border: 1px solid #fca5a5; border-radius: 6px; padding: 10px 14px; margin-top: 10px; color: #991b1b; font-size: 0.85rem;">
            <strong>Mensagem de Erro:</strong><br>
            <code>${escapeHtml(job.error_message)}</code>
          </div>
        `;
      }

      detailsContainer.innerHTML = `
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.75rem; background: var(--bg-hover); padding: 12px 16px; border-radius: 8px; font-size: 0.88rem;">
          <div><strong style="color: var(--text-muted);">ID:</strong> #${job.id}</div>
          <div><strong style="color: var(--text-muted);">Status:</strong> <span style="font-weight: 700; text-transform: uppercase;">${escapeHtml(job.status)}</span></div>
          <div><strong style="color: var(--text-muted);">Destinatário:</strong> ${escapeHtml(job.recipient_name ? job.recipient_name + ' <' + job.recipient_email + '>' : job.recipient_email || '-')}</div>
          <div><strong style="color: var(--text-muted);">Tentativas:</strong> ${job.attempts} de ${job.max_attempts}</div>
          <div><strong style="color: var(--text-muted);">Criado em:</strong> ${formatarData(job.created_at)}</div>
          <div><strong style="color: var(--text-muted);">Enviado em:</strong> ${job.sent_at ? formatarData(job.sent_at) : 'Ainda não enviado'}</div>
          <div style="grid-column: 1 / -1;"><strong style="color: var(--text-muted);">Assunto:</strong> ${escapeHtml(job.subject || '-')}</div>
        </div>
        ${errBox}
      `;

      if (typeHint) {
        typeHint.textContent = `Tipo: ${job.type} | Tamanho: ${(job.body || '').length} bytes`;
      }

      if (iframe) {
        iframe.srcdoc = job.body || '<p style="color:#666;padding:20px;">Corpo vazio.</p>';
      }

      if (footerActions) {
        let actHtml = '';
        if (job.status === 'falhou' || job.status === 'pendente') {
          actHtml += `<button class="btn btn-primary btn-sm" onclick="reprocessarItem(${job.id}); fecharModalQueue();" style="margin-right: 8px;">Reprocessar Este Item</button>`;
        }
        actHtml += `<button class="btn btn-outline btn-sm text-danger" onclick="excluirItem(${job.id})">Excluir da Fila</button>`;
        footerActions.innerHTML = actHtml;
      }

      const modal = document.getElementById('modalQueueBG');
      if (modal) {
        if (typeof openModal === 'function') {
          openModal('modalQueueBG');
        } else {
          modal.hidden = false;
        }
      }
    } catch (err) {
      showToast(err.message, 'error');
    }
  };

  window.fecharModalQueue = function () {
    const modal = document.getElementById('modalQueueBG');
    if (modal) {
      if (typeof closeModal === 'function') {
        closeModal('modalQueueBG');
      } else {
        modal.hidden = true;
      }
    }
  };

  function formatarData(dateStr) {
    if (!dateStr) return '-';
    try {
      const d = new Date(dateStr.replace(' ', 'T'));
      if (isNaN(d.getTime())) return dateStr;
      return d.toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      });
    } catch {
      return dateStr;
    }
  }

  function escapeHtml(str) {
    if (typeof str !== 'string') return '';
    return str
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }
})();

