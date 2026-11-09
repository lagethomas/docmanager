/**
 * ==========================================================================
 * DOCMANAGER - MÓDULO VISUALIZADOR DE DIFF E COMPARAÇÃO (diff.js)
 * ==========================================================================
 * Comparador visual side-by-side estilo Git Diff com contagem de adição/remoção,
 * histórico de edições e seleção de versões.
 */
'use strict';

var DocDiff = (function () {
  var CURRENT_DOC = null;
  var CURRENT_TAB = 'diff';

  function computeLineDiff(oldText, newText) {
    var oldLines = (oldText || '').replace(/\r\n/g, '\n').split('\n');
    var newLines = (newText || '').replace(/\r\n/g, '\n').split('\n');

    var M = oldLines.length;
    var N = newLines.length;

    if (oldText === newText) {
      var same = [];
      for (var k = 0; k < M; k++) {
        same.push({ type: 'same', oldLine: oldLines[k], newLine: newLines[k], oldNum: k + 1, newNum: k + 1 });
      }
      return same;
    }

    var dp = [];
    for (var i = 0; i <= M; i++) {
      dp.push(new Int32Array(N + 1));
    }

    for (var i = 1; i <= M; i++) {
      for (var j = 1; j <= N; j++) {
        if (oldLines[i - 1] === newLines[j - 1]) {
          dp[i][j] = dp[i - 1][j - 1] + 1;
        } else {
          dp[i][j] = dp[i - 1][j] > dp[i][j - 1] ? dp[i - 1][j] : dp[i][j - 1];
        }
      }
    }

    var i = M, j = N;
    var ops = [];
    while (i > 0 || j > 0) {
      if (i > 0 && j > 0 && oldLines[i - 1] === newLines[j - 1]) {
        ops.unshift({ type: 'same', oldLine: oldLines[i - 1], newLine: newLines[j - 1], oldNum: i, newNum: j });
        i--; j--;
      } else if (j > 0 && (i === 0 || dp[i][j - 1] >= dp[i - 1][j])) {
        ops.unshift({ type: 'add', newLine: newLines[j - 1], newNum: j });
        j--;
      } else {
        ops.unshift({ type: 'delete', oldLine: oldLines[i - 1], oldNum: i });
        i--;
      }
    }

    return ops;
  }

  function getIcon(name, opts) {
    if (window.Icons && typeof window.Icons.get === 'function') {
      return window.Icons.get(name, opts);
    }
    return '';
  }

  function renderSideBySideDiff(ops, oldVersionLabel, newVersionLabel) {
    var leftRows = [];
    var rightRows = [];
    var addCount = 0;
    var delCount = 0;

    var k = 0;
    while (k < ops.length) {
      var op = ops[k];
      if (op.type === 'same') {
        leftRows.push({ num: op.oldNum, text: op.oldLine, type: 'same' });
        rightRows.push({ num: op.newNum, text: op.newLine, type: 'same' });
        k++;
      } else if (op.type === 'delete') {
        if (k + 1 < ops.length && ops[k + 1].type === 'add') {
          var nextAdd = ops[k + 1];
          leftRows.push({ num: op.oldNum, text: op.oldLine, type: 'delete' });
          rightRows.push({ num: nextAdd.newNum, text: nextAdd.newLine, type: 'add' });
          delCount++;
          addCount++;
          k += 2;
        } else {
          leftRows.push({ num: op.oldNum, text: op.oldLine, type: 'delete' });
          rightRows.push({ num: '', text: '', type: 'empty' });
          delCount++;
          k++;
        }
      } else if (op.type === 'add') {
        leftRows.push({ num: '', text: '', type: 'empty' });
        rightRows.push({ num: op.newNum, text: op.newLine, type: 'add' });
        addCount++;
        k++;
      }
    }

    var leftHtml = '';
    var rightHtml = '';

    for (var r = 0; r < leftRows.length; r++) {
      var l = leftRows[r];
      var rg = rightRows[r];

      var lClass = l.type === 'delete' ? 'diff-line-delete' : (l.type === 'empty' ? 'diff-line-empty' : 'diff-line-same');
      var lSymbol = l.type === 'delete' ? '-' : ' ';
      leftHtml += '<tr class="' + lClass + '">'
        + '<td class="diff-line-num">' + (l.num || '') + '</td>'
        + '<td class="diff-line-symbol">' + lSymbol + '</td>'
        + '<td class="diff-line-content">' + esc(l.text) + '</td>'
        + '</tr>';

      var rClass = rg.type === 'add' ? 'diff-line-add' : (rg.type === 'empty' ? 'diff-line-empty' : 'diff-line-same');
      var rSymbol = rg.type === 'add' ? '+' : ' ';
      rightHtml += '<tr class="' + rClass + '">'
        + '<td class="diff-line-num">' + (rg.num || '') + '</td>'
        + '<td class="diff-line-symbol">' + rSymbol + '</td>'
        + '<td class="diff-line-content">' + esc(rg.text) + '</td>'
        + '</tr>';
    }

    var statsHtml = '<div class="diff-stats-wrapper">'
      + '<span class="diff-stat-add">+' + addCount + ' adições</span>'
      + '<span class="diff-stat-del">-' + delCount + ' remoções</span>'
      + '</div>';

    var containerHtml = '<div class="diff-wrapper">'
      + '<div class="diff-grid">'
      + '<div class="diff-pane diff-pane-left">'
      + '<div class="diff-pane-header"><span>' + getIcon('arrowLeft', { size: 12 }) + ' ' + esc(oldVersionLabel) + '</span></div>'
      + '<table class="diff-table"><tbody>' + leftHtml + '</tbody></table>'
      + '</div>'
      + '<div class="diff-pane diff-pane-right">'
      + '<div class="diff-pane-header"><span>' + getIcon('arrowRight', { size: 12 }) + ' ' + esc(newVersionLabel) + '</span></div>'
      + '<table class="diff-table"><tbody>' + rightHtml + '</tbody></table>'
      + '</div>'
      + '</div>'
      + '</div>';

    return { html: containerHtml, statsHtml: statsHtml };
  }

  function switchTab(tab) {
    CURRENT_TAB = tab;

    var btnDiff = document.getElementById('btnTabDiff');
    var btnRendered = document.getElementById('btnTabRendered');
    var btnHistory = document.getElementById('btnTabHistory');

    var containerDiff = document.getElementById('previewDiffContainer');
    var containerBody = document.getElementById('previewBody');
    var containerHistory = document.getElementById('previewVersionsContainer');
    var diffControls = document.getElementById('diffVersionControls');

    if (btnDiff) btnDiff.className = tab === 'diff' ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary';
    if (btnRendered) btnRendered.className = tab === 'rendered' ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary';
    if (btnHistory) btnHistory.className = tab === 'history' ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-secondary';

    if (containerDiff) containerDiff.hidden = (tab !== 'diff');
    if (containerBody) containerBody.hidden = (tab !== 'rendered');
    if (containerHistory) containerHistory.hidden = (tab !== 'history');
    if (diffControls) diffControls.hidden = (tab !== 'diff');
  }

  function populateVersionSelects(versions) {
    var oldSelect = document.getElementById('diffOldVersionSelect');
    var newSelect = document.getElementById('diffNewVersionSelect');

    if (!oldSelect || !newSelect) return;

    oldSelect.innerHTML = '';
    newSelect.innerHTML = '';

    if (CURRENT_DOC && CURRENT_DOC.has_draft) {
      var optDraft = document.createElement('option');
      optDraft.value = 'draft';
      optDraft.textContent = '📝 Rascunho Salvo (' + (CURRENT_DOC.draft_status === 'pendente' ? 'Submetido p/ Aprovação' : 'Em edição') + ')';
      newSelect.appendChild(optDraft);
    }

    if (!versions || !versions.length) {
      oldSelect.innerHTML = '<option value="">Sem versão anterior</option>';
      if (!CURRENT_DOC || !CURRENT_DOC.has_draft) {
        newSelect.innerHTML = '<option value="0">Conteúdo Atual</option>';
      }
      return;
    }

    var total = versions.length;

    for (var i = 0; i < total; i++) {
      var v = versions[i];
      var vNum = v.version_number || (total - i);
      var dateStr = fmtFull(v.edited_at);
      var label = 'v' + vNum + ' (' + dateStr + ' - ' + (v.editor_name || 'Autor') + ')';

      var optOld = document.createElement('option');
      optOld.value = String(i);
      optOld.textContent = label;

      var optNew = document.createElement('option');
      optNew.value = String(i);
      optNew.textContent = label;

      oldSelect.appendChild(optOld);
      newSelect.appendChild(optNew);
    }

    if (CURRENT_DOC && CURRENT_DOC.has_draft) {
      newSelect.value = 'draft';
      oldSelect.value = '0';
    } else {
      newSelect.value = '0';
      if (total >= 2) {
        oldSelect.value = '1';
      } else {
        oldSelect.value = '0';
      }
    }
  }

  function onVersionSelectChange() {
    if (!CURRENT_DOC) return;
    renderSelectedDiff();
  }

  function renderSelectedDiff() {
    var oldSelect = document.getElementById('diffOldVersionSelect');
    var newSelect = document.getElementById('diffNewVersionSelect');
    var diffContainer = document.getElementById('previewDiffContainer');
    var statsBadge = document.getElementById('diffStatsBadge');

    if (!CURRENT_DOC || !diffContainer) return;

    var versions = CURRENT_DOC.versions || [];

    var isNewDraft = newSelect && newSelect.value === 'draft';
    var oldIdx = oldSelect ? parseInt(oldSelect.value, 10) : 1;
    var newIdx = isNewDraft ? 'draft' : (newSelect ? parseInt(newSelect.value, 10) : 0);

    var oldContent = '';
    var oldLabel = 'Versão Publicada';
    var newContent = CURRENT_DOC.content || '';
    var newLabel = 'Nova Alteração';

    var oldVer = null;
    var newVer = null;

    if (isNewDraft) {
      newContent = CURRENT_DOC.draft_content || '';
      newLabel = '📝 Rascunho (' + (CURRENT_DOC.draft_status === 'pendente' ? 'Pendente de Aprovação' : 'Em Edição') + ')';
      newVer = {
        title: CURRENT_DOC.draft_title || CURRENT_DOC.title,
        category_id: CURRENT_DOC.draft_category_id || CURRENT_DOC.category_id,
        category_name: CURRENT_DOC.draft_category_name || CURRENT_DOC.category_name
      };

      if (!isNaN(oldIdx) && versions[oldIdx]) {
        oldContent = versions[oldIdx].content || '';
        var vNumOld = versions[oldIdx].version_number || (versions.length - oldIdx);
        oldLabel = 'Versão v' + vNumOld + ' (' + fmtFull(versions[oldIdx].edited_at) + ')';
        oldVer = versions[oldIdx];
      } else {
        oldContent = CURRENT_DOC.content || '';
        oldLabel = 'Versão Publicada Atual (v' + (CURRENT_DOC.current_version || 1) + ')';
        oldVer = CURRENT_DOC;
      }
    } else if (versions.length > 0) {
      if (!isNaN(newIdx) && versions[newIdx]) {
        newContent = versions[newIdx].content || '';
        var vNumNew = versions[newIdx].version_number || (versions.length - newIdx);
        newLabel = 'Versão v' + vNumNew + ' (' + fmtFull(versions[newIdx].edited_at) + ')';
        newVer = versions[newIdx];
      } else {
        newVer = CURRENT_DOC;
      }

      if (!isNaN(oldIdx) && versions[oldIdx] && oldIdx !== newIdx) {
        oldContent = versions[oldIdx].content || '';
        var vNumOld = versions[oldIdx].version_number || (versions.length - oldIdx);
        oldLabel = 'Versão v' + vNumOld + ' (' + fmtFull(versions[oldIdx].edited_at) + ')';
        oldVer = versions[oldIdx];
      } else if (oldIdx === newIdx) {
        oldContent = newContent;
        oldLabel = newLabel + ' (Sem alteração)';
        oldVer = newVer;
      } else {
        oldVer = CURRENT_DOC;
      }
    } else {
      newVer = CURRENT_DOC;
      oldVer = CURRENT_DOC;
    }

    if (!oldContent && (!versions || versions.length <= 1)) {
      oldLabel = 'Sem versão anterior (Documento Novo)';
    }

    // Comparação de Metadados (Pasta / Categoria e Título)
    var metaChanges = [];
    if (oldVer && newVer && oldIdx !== newIdx) {
      var oldCategoryName = oldVer.category_name || (oldVer.category_id ? ('Pasta #' + oldVer.category_id) : 'Geral (Sem Pasta)');
      var newCategoryName = newVer.category_name || (newVer.category_id ? ('Pasta #' + newVer.category_id) : 'Geral (Sem Pasta)');
      if (oldCategoryName !== newCategoryName) {
        metaChanges.push('<div class="diff-metadata-item">'
          + getIcon('folder', { size: 13 })
          + ' <strong>Pasta / Categoria:</strong> '
          + '<span class="diff-meta-old">' + esc(oldCategoryName) + '</span> '
          + '<span class="diff-meta-arrow">' + getIcon('arrowRight', { size: 12 }) + '</span> '
          + '<span class="diff-meta-new">' + esc(newCategoryName) + '</span>'
          + '</div>');
      }

      var oldTitle = oldVer.title || CURRENT_DOC.title || '';
      var newTitle = newVer.title || CURRENT_DOC.title || '';
      if (oldTitle && newTitle && oldTitle !== newTitle) {
        metaChanges.push('<div class="diff-metadata-item">'
          + getIcon('pencil', { size: 13 })
          + ' <strong>Título do Documento:</strong> '
          + '<span class="diff-meta-old">' + esc(oldTitle) + '</span> '
          + '<span class="diff-meta-arrow">' + getIcon('arrowRight', { size: 12 }) + '</span> '
          + '<span class="diff-meta-new">' + esc(newTitle) + '</span>'
          + '</div>');
      }
    }

    var metaHtml = '';
    if (metaChanges.length > 0) {
      var noContentNotice = (oldContent === newContent)
        ? '<div class="diff-meta-notice">'
          + getIcon('infoCircle', { size: 13 })
          + ' <span>O conteúdo de texto do documento permaneceu inalterado nesta versão.</span>'
          + '</div>'
        : '';
      metaHtml = '<div class="diff-metadata-card">'
        + '<div class="diff-metadata-title">'
        + getIcon('settings', { size: 14 })
        + ' <span>Alterações de Propriedades / Metadados</span>'
        + '</div>'
        + '<div class="diff-metadata-list">'
        + metaChanges.join('')
        + '</div>'
        + noContentNotice
        + '</div>';
    }

    var ops = computeLineDiff(oldContent, newContent);
    var res = renderSideBySideDiff(ops, oldLabel, newLabel);

    diffContainer.innerHTML = metaHtml + res.html;
    if (statsBadge) {
      var extraMetaBadge = metaChanges.length > 0
        ? '<span class="diff-badge-meta">' + getIcon('settings', { size: 12 }) + ' ' + metaChanges.length + ' alteração(ões) de metadados</span>'
        : '';
      statsBadge.innerHTML = '<div class="diff-badge-container">' + res.statsHtml + extraMetaBadge + '</div>';
    }
  }

  function renderVersionsHistoryList(versions) {
    var container = document.getElementById('previewVersionsContainer');
    if (!container) return;

    if (!versions || !versions.length) {
      container.innerHTML = '<p class="text-muted" style="padding:1rem 0;">Nenhum histórico de edições anteriores registrado.</p>';
      return;
    }

    var html = '<div class="diff-badge-container" style="flex-direction:column;gap:0.75rem;">';
    var total = versions.length;

    for (var i = 0; i < total; i++) {
      var v = versions[i];
      var vNum = total - i;
      var isLatest = (i === 0);
      var catName = v.category_name || (v.category_id ? ('Pasta #' + v.category_id) : 'Geral (Sem Pasta)');

      html += '<div class="diff-metadata-card" style="margin-bottom:0;display:flex;align-items:center;justify-content:space-between;border-left:none;">'
        + '<div>'
        + '<div class="diff-badge-container" style="margin-bottom:0.25rem;">'
        + '<strong style="font-size:0.95rem;">Versão ' + vNum + '</strong>'
        + (isLatest ? '<span class="badge" style="background:rgba(26,187,156,0.15);color:var(--docs-primary,#1abb9c);font-size:0.75rem;padding:2px 8px;border-radius:10px;">Versão Atual</span>' : '')
        + '<span class="diff-history-version-badge">' + getIcon('folder', { size: 11 }) + ' ' + esc(catName) + '</span>'
        + '</div>'
        + '<div style="font-size:0.8rem;color:var(--docs-text-mut);">'
        + 'Editado por <strong>' + esc(v.editor_name || 'Autor') + '</strong> em ' + fmtFull(v.edited_at)
        + '</div>'
        + (v.version_note ? '<div style="font-size:0.8rem;color:var(--docs-text);margin-top:0.35rem;"><em>" ' + esc(v.version_note) + ' "</em></div>' : '')
        + '</div>'
        + '<button type="button" class="btn btn-sm btn-secondary" onclick="DocDiff.compareVersionIndex(' + i + ')">Comparar com Anterior</button>'
        + '</div>';
    }

    html += '</div>';
    container.innerHTML = html;
  }

  function compareVersionIndex(idx) {
    switchTab('diff');
    var oldSelect = document.getElementById('diffOldVersionSelect');
    var newSelect = document.getElementById('diffNewVersionSelect');
    var versions = (CURRENT_DOC && CURRENT_DOC.versions) || [];
    if (newSelect) newSelect.value = String(idx);
    if (oldSelect) oldSelect.value = String(Math.min(versions.length - 1, idx + 1));
    onVersionSelectChange();
  }

  function open(id, options) {
    options = options || {};
    api('GET', '/api/docs/' + id).then(function (res) {
      CURRENT_DOC = res.doc;
      var modal   = document.getElementById('previewApprovalModal');
      var title   = document.getElementById('previewTitle');
      var meta    = document.getElementById('previewMeta');
      var body    = document.getElementById('previewBody');
      var notice  = document.getElementById('previewStatusNotice');
      var actions = document.getElementById('previewModalActions');

      if (title) title.textContent = CURRENT_DOC.title || '';
      if (meta) {
        var catIcon = (window.Icons && typeof window.Icons.get === 'function') ? window.Icons.get('folder', { size: 12 }) : '';
        var userIcon = (window.Icons && typeof window.Icons.get === 'function') ? window.Icons.get('user', { size: 12 }) : '';
        var clockIcon = (window.Icons && typeof window.Icons.get === 'function') ? window.Icons.get('clock', { size: 12 }) : '';

        var catName = CURRENT_DOC.category_name || 'Geral';
        var authorName = CURRENT_DOC.author_name || 'Autor';
        var dateStr = fmtFull(CURRENT_DOC.updated_at);

        meta.innerHTML = '<span style="display:inline-flex;align-items:center;gap:3px;">' + userIcon + ' ' + esc(authorName) + '</span> • '
          + '<span style="display:inline-flex;align-items:center;gap:3px;">' + catIcon + ' ' + esc(catName) + '</span> • '
          + '<span style="display:inline-flex;align-items:center;gap:3px;">' + clockIcon + ' ' + dateStr + '</span>';
      }

      var effectiveStatus = (CURRENT_DOC.draft_status === 'rejeitado' || CURRENT_DOC.status === 'rejeitado')
        ? 'rejeitado'
        : ((CURRENT_DOC.draft_status === 'pendente' || CURRENT_DOC.status === 'pendente') ? 'pendente' : CURRENT_DOC.status);

      if (notice) {
        if (effectiveStatus === 'rejeitado' && CURRENT_DOC.rejection_reason) {
          notice.hidden = false;
          notice.className = 'approval-rejection-callout';
          notice.innerHTML = '<strong>Motivo da rejeição anterior:</strong> ' + esc(CURRENT_DOC.rejection_reason);
        } else {
          notice.hidden = true;
        }
      }

      if (body) {
        var raw = CURRENT_DOC.content || '';
        body.innerHTML = parseMarkdown(raw);
      }

      var versions = CURRENT_DOC.versions || [];
      populateVersionSelects(versions);
      renderSelectedDiff();
      renderVersionsHistoryList(versions);

      switchTab('diff');

      if (actions) {
        var userRole = (window.ME && window.ME.role) || '';
        var canApprove = (userRole === 'Admin' || userRole === 'Aprovador');
        actions.hidden = !(options.showApprovalButtons && canApprove);
      }
      if (modal) modal.hidden = false;
    }).catch(function (err) {
      if (typeof toast === 'function') {
        toast(err.message || 'Erro ao carregar documento.', 'error');
      } else {
        alert(err.message || 'Erro ao carregar documento.');
      }
    });
  }

  function triggerReject() {
    if (!CURRENT_DOC) return;
    if (window.Approvals && typeof window.Approvals.openRejectFromPreview === 'function') {
      window.Approvals.openRejectFromPreview();
    } else if (window.DocsView && typeof window.DocsView.openRejectApprovalModal === 'function') {
      window.DocsView.openRejectApprovalModal(CURRENT_DOC.id);
    }
  }

  function triggerApprove() {
    if (!CURRENT_DOC) return;
    if (window.Approvals && typeof window.Approvals.approveFromPreview === 'function') {
      window.Approvals.approveFromPreview();
    } else if (window.DocsView && typeof window.DocsView.decideApproval === 'function') {
      window.DocsView.decideApproval(CURRENT_DOC.id, 'approve');
    }
  }

  function close() {
    var modal = document.getElementById('previewApprovalModal');
    if (modal) modal.hidden = true;
    CURRENT_DOC = null;
  }

  function getCurrentDoc() {
    return CURRENT_DOC;
  }

  return {
    open: open,
    close: close,
    switchTab: switchTab,
    onVersionSelectChange: onVersionSelectChange,
    compareVersionIndex: compareVersionIndex,
    getCurrentDoc: getCurrentDoc,
    triggerReject: triggerReject,
    triggerApprove: triggerApprove
  };
})();

window.DocDiff = DocDiff;
