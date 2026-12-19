/* Ideafluxstudio_crm — AI Assistant Workspace JS */
window.YBTAiChat = function (cfg) {
  const messagesEl = document.getElementById('aiMessages');
  const form = document.getElementById('aiForm');
  const input = document.getElementById('aiInput');
  const sendBtn = document.getElementById('aiSendBtn');
  const stopBtn = document.getElementById('aiStopBtn');
  let convId = cfg.conversationId || 0;
  let controller = null;
  let chartCounter = 0;

  function scrollBottom() {
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  function renderChart(container, chartSpec) {
    if (typeof Chart === 'undefined' || !chartSpec) return;
    chartCounter++;
    const wrap = document.createElement('div');
    wrap.className = 'card mt-2';
    wrap.style.padding = '14px';
    wrap.innerHTML =
      '<div class="font-semibold text-sm">' + YBT.escapeHtml(chartSpec.title || 'Chart') + '</div>' +
      '<div class="text-xs text-muted mb-2">' + YBT.escapeHtml((chartSpec.metric || '') + (chartSpec.date_range ? ' · ' + chartSpec.date_range : '')) + '</div>' +
      '<div style="height:220px;position:relative;"><canvas id="aiChart_' + chartCounter + '"></canvas></div>';
    container.appendChild(wrap);
    const canvas = wrap.querySelector('canvas');
    const isPie = chartSpec.type === 'pie' || chartSpec.type === 'doughnut';
    const datasets = chartSpec.datasets ? chartSpec.datasets : [{
      label: chartSpec.series_label || 'Value',
      data: chartSpec.values || [],
      backgroundColor: isPie ? ['#0EA5E9', '#075985', '#16A34A', '#EAB308', '#DC2626', '#64748B', '#0284C7'] : '#0EA5E9',
      borderRadius: 4
    }];
    new Chart(canvas, {
      type: chartSpec.type || 'bar',
      data: { labels: chartSpec.labels || [], datasets },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: isPie ? 'bottom' : 'top' } } }
    });
  }

  function renderProposal(container, prop) {
    if (!prop) return;
    const card = document.createElement('div');
    card.className = 'approval-card mt-2 ' + (prop.status || 'pending');
    let diffRows = '';
    const cur = prop.current_values || {};
    const next = prop.proposed_values || {};
    Object.keys(next).forEach(function (k) {
      diffRows += '<tr><td class="font-semibold">' + YBT.escapeHtml(k) + '</td><td>' + YBT.escapeHtml(cur[k] != null ? cur[k] : '—') + '</td><td class="font-semibold">' + YBT.escapeHtml(next[k]) + '</td></tr>';
    });
    let buttons = '';
    if (prop.status === 'pending' && cfg.isOwner) {
      buttons =
        '<div class="flex gap-2 mt-3">' +
          '<button type="button" class="btn btn-success btn-sm" data-prop-act="approve" data-prop-id="' + prop.id + '">Approve &amp; Execute</button>' +
          '<button type="button" class="btn btn-danger btn-sm" data-prop-act="reject" data-prop-id="' + prop.id + '">Reject</button>' +
        '</div>';
    } else if (prop.status === 'pending' && !cfg.isOwner) {
      buttons = '<div class="text-xs text-muted mt-2">Awaiting explicit Owner approval.</div>';
    }
    card.innerHTML =
      '<div class="flex items-center justify-between gap-2">' +
        '<strong>' + YBT.escapeHtml(prop.title) + '</strong>' +
        '<span class="badge ' + (prop.status === 'executed' ? 'badge-success' : (prop.status === 'rejected' ? 'badge-danger' : 'badge-warning')) + '">' + YBT.escapeHtml(String(prop.status || 'pending').toUpperCase()) + '</span>' +
      '</div>' +
      '<div class="text-xs mt-1">' + YBT.escapeHtml(prop.description || '') + '</div>' +
      '<div class="text-xs text-muted mt-1">Risk: <strong>' + YBT.escapeHtml(prop.risk_level || 'medium') + '</strong> · Consequence: ' + YBT.escapeHtml(prop.consequences || '') + '</div>' +
      (diffRows ? '<table class="diff-table"><thead><tr><th>Field</th><th>Current</th><th>Proposed</th></tr></thead><tbody>' + diffRows + '</tbody></table>' : '') +
      buttons;
    container.appendChild(card);

    card.querySelectorAll('[data-prop-act]').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        const decision = btn.getAttribute('data-prop-act');
        const pid = Number(btn.getAttribute('data-prop-id'));
        btn.disabled = true;
        const res = await YBT.postJson('api/ai-approve.php', { proposal_id: pid, decision });
        if (res.ok) {
          YBT.toast(res.message || 'Done', 'success');
          card.className = 'approval-card mt-2 ' + (res.status || decision);
          const acts = card.querySelector('.flex.gap-2');
          if (acts) acts.innerHTML = '<span class="text-sm font-semibold">' + YBT.escapeHtml(res.message || 'Processed') + '</span>';
          const badge = card.querySelector('.badge');
          if (badge) { badge.textContent = String(res.status || decision).toUpperCase(); badge.className = 'badge ' + (decision === 'approve' ? 'badge-success' : 'badge-danger'); }
        } else {
          YBT.toast(res.error || 'Action failed', 'error');
          btn.disabled = false;
        }
      });
    });
  }

  function appendMessage(role, content, payload, meta, proposal) {
    const empty = document.getElementById('aiEmptyState');
    if (empty) empty.remove();

    const msg = document.createElement('div');
    msg.className = 'ai-msg ' + role;
    const bubble = document.createElement('div');
    bubble.className = 'ai-bubble';
    bubble.textContent = content;
    msg.appendChild(bubble);

    if (payload && payload.kpis && payload.kpis.length) {
      const kGrid = document.createElement('div');
      kGrid.className = 'kpi-grid mt-2';
      kGrid.style.gridTemplateColumns = 'repeat(auto-fit, minmax(150px, 1fr))';
      payload.kpis.forEach(function (k) {
        kGrid.innerHTML += '<div class="kpi-card" style="padding:10px 12px;"><div class="kpi-label">' + YBT.escapeHtml(k.label) + '</div><div class="kpi-value" style="font-size:1.15rem;">' + YBT.escapeHtml(k.value) + '</div></div>';
      });
      msg.appendChild(kGrid);
    }

    if (payload && payload.table && payload.table.rows && payload.table.rows.length) {
      const card = document.createElement('div');
      card.className = 'card mt-2 table-wrap';
      let th = payload.table.headers.map(function (h) { return '<th>' + YBT.escapeHtml(h) + '</th>'; }).join('');
      let tb = payload.table.rows.map(function (r) {
        return '<tr>' + r.map(function (c) { return '<td>' + YBT.escapeHtml(c) + '</td>'; }).join('') + '</tr>';
      }).join('');
      card.innerHTML = '<table class="data-table"><thead><tr>' + th + '</tr></thead><tbody>' + tb + '</tbody></table>';
      msg.appendChild(card);
    }

    if (payload && payload.chart) {
      renderChart(msg, payload.chart);
    }
    if (proposal) {
      renderProposal(msg, proposal);
    }

    if (meta && role === 'assistant') {
      const mEl = document.createElement('div');
      mEl.className = 'text-xs text-muted';
      mEl.textContent = meta;
      msg.appendChild(mEl);
    }

    messagesEl.appendChild(msg);
    scrollBottom();
  }

  // Hydrate initial messages
  (cfg.initialMessages || []).forEach(function (m) {
    appendMessage(m.role, m.content, m.payload, m.meta, m.proposal);
  });

  // Render suggested prompt chips
  document.querySelectorAll('.ai-chip').forEach(function (chip) {
    chip.addEventListener('click', function () {
      input.value = chip.textContent.trim();
      form.dispatchEvent(new Event('submit'));
    });
  });

  if (stopBtn) {
    stopBtn.addEventListener('click', function () {
      if (controller) { controller.abort(); controller = null; }
      sendBtn.disabled = false;
      stopBtn.hidden = true;
    });
  }

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    const text = input.value.trim();
    if (!text) return;
    input.value = '';
    appendMessage('user', text);

    sendBtn.disabled = true;
    if (stopBtn) stopBtn.hidden = false;
    controller = new AbortController();

    try {
      const res = await fetch(YBT.url('api/ai-chat.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': YBT.csrf },
        body: JSON.stringify({ conversation_id: convId, message: text }),
        signal: controller.signal
      });
      const data = await res.json();
      if (!data.ok) {
        appendMessage('assistant', 'Error: ' + (data.error || 'Request failed.'));
      } else {
        if (!convId && data.conversation_id) {
          convId = data.conversation_id;
          window.history.replaceState({}, '', '?id=' + convId);
        }
        appendMessage('assistant', data.content, data.payload, (data.provider_label || '') + ' · ' + (data.model_label || ''), data.proposal);
      }
    } catch (err) {
      if (err.name === 'AbortError') {
        appendMessage('assistant', 'Request stopped by user.');
      } else {
        appendMessage('assistant', 'Network error. Please retry.');
      }
    } finally {
      sendBtn.disabled = false;
      if (stopBtn) stopBtn.hidden = true;
      controller = null;
    }
  });

  scrollBottom();
};
