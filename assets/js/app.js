/* Ideafluxstudio_crm — Core App Interactions */
(function () {
  function getMeta(name) {
    const el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.getAttribute('content') || '' : '';
  }

  const base = getMeta('app-base').replace(/\/$/, '');
  const csrf = getMeta('csrf-token');

  function url(path) {
    return base + '/' + String(path || '').replace(/^\//, '');
  }

  async function postJson(path, body) {
    const res = await fetch(url(path), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrf,
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify(body || {}),
    });
    const data = await res.json().catch(function () { return { ok: false, error: 'Invalid server response.' }; });
    if (!res.ok && data.ok !== false) {
      data.ok = false;
    }
    return data;
  }

  function toast(message, type) {
    const container = document.getElementById('toastContainer');
    if (!container) return;
    const el = document.createElement('div');
    el.className = 'toast ' + (type || '');
    el.textContent = message;
    container.appendChild(el);
    setTimeout(function () { el.remove(); }, 3800);
  }

  function escapeHtml(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function openModal(id) {
    const m = document.getElementById(id);
    if (m) m.hidden = false;
  }

  function closeModal(id) {
    const m = document.getElementById(id);
    if (m) m.hidden = true;
  }

  function confirmDialog(title, message, onOk, okLabel) {
    const modal = document.getElementById('confirmModal');
    if (!modal) {
      if (window.confirm(message)) onOk();
      return;
    }
    document.getElementById('confirmModalTitle').textContent = title || 'Confirm Action';
    document.getElementById('confirmModalMessage').textContent = message || 'Are you sure?';
    const okBtn = document.getElementById('confirmModalOk');
    okBtn.textContent = okLabel || 'Confirm';
    modal.hidden = false;

    const cleanup = function () { modal.hidden = true; okBtn.onclick = null; };
    document.getElementById('confirmModalCancel').onclick = cleanup;
    document.getElementById('confirmModalClose').onclick = cleanup;
    okBtn.onclick = function () { cleanup(); onOk(); };
  }

  window.YBT = { url, csrf, postJson, toast, escapeHtml, openModal, closeModal, confirmDialog };

  document.addEventListener('DOMContentLoaded', function () {
    // Sidebar compact toggle (desktop)
    const collapseBtn = document.getElementById('sidebarCollapseBtn');
    if (collapseBtn) {
      collapseBtn.addEventListener('click', function () {
        document.body.classList.toggle('sidebar-compact');
        const compact = document.body.classList.contains('sidebar-compact') ? 1 : 0;
        postJson('api/preferences.php', { key: 'sidebar_compact', value: compact }).catch(function () {});
      });
    }

    // Mobile drawer
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const openDrawer = function () {
      if (sidebar) sidebar.classList.add('mobile-open');
      if (backdrop) backdrop.classList.add('open');
    };
    const closeDrawer = function () {
      if (sidebar) sidebar.classList.remove('mobile-open');
      if (backdrop) backdrop.classList.remove('open');
    };
    const menuBtn = document.getElementById('mobileMenuBtn');
    const closeBtn = document.getElementById('sidebarMobileClose');
    if (menuBtn) menuBtn.addEventListener('click', openDrawer);
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (backdrop) backdrop.addEventListener('click', closeDrawer);

    // Dropdown menus
    document.addEventListener('click', function (e) {
      const trigger = e.target.closest('.dropdown-trigger');
      if (trigger) {
        e.preventDefault();
        const dd = trigger.closest('.dropdown');
        const wasOpen = dd.classList.contains('open');
        document.querySelectorAll('.dropdown.open').forEach(function (d) { d.classList.remove('open'); });
        if (!wasOpen) {
          dd.classList.add('open');
          trigger.setAttribute('aria-expanded', 'true');
        }
        return;
      }
      if (!e.target.closest('.dropdown-menu')) {
        document.querySelectorAll('.dropdown.open').forEach(function (d) {
          d.classList.remove('open');
          const t = d.querySelector('.dropdown-trigger');
          if (t) t.setAttribute('aria-expanded', 'false');
        });
      }
    });

    // Global password toggle buttons
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const input = document.getElementById(btn.getAttribute('data-pw-toggle'));
        if (!input) return;
        input.type = input.type === 'password' ? 'text' : 'password';
      });
    });

    // Modal triggers & close on overlay click
    document.querySelectorAll('[data-open-modal]').forEach(function (btn) {
      btn.addEventListener('click', function () { openModal(btn.getAttribute('data-open-modal')); });
    });
    document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
      btn.addEventListener('click', function () { closeModal(btn.getAttribute('data-close-modal')); });
    });
    document.querySelectorAll('.modal-overlay').forEach(function (overlay) {
      overlay.addEventListener('click', function (e) {
        if (e.target === overlay) overlay.hidden = true;
      });
    });

    // Data-confirm forms
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (form.dataset.confirmed === '1') return;
        e.preventDefault();
        confirmDialog(
          form.dataset.confirmTitle || 'Confirm Action',
          form.dataset.confirm,
          function () { form.dataset.confirmed = '1'; form.submit(); },
          form.dataset.confirmOk || 'Confirm'
        );
      });
    });

    // Mark notifications read
    const markReadBtn = document.getElementById('markAllNotifsRead');
    if (markReadBtn) {
      markReadBtn.addEventListener('click', async function () {
        const res = await postJson('api/notifications.php', { action: 'mark_all_read' });
        if (res.ok) {
          document.querySelectorAll('.notif-item.unread').forEach(function (n) { n.classList.remove('unread'); });
          const badge = document.getElementById('notifBadge');
          if (badge) badge.remove();
          markReadBtn.remove();
          toast('Notifications marked as read.', 'success');
        }
      });
    }

    // Global search with debounce
    const searchInput = document.getElementById('globalSearchInput');
    const searchDropdown = document.getElementById('globalSearchResults');
    let searchTimer = null;
    if (searchInput && searchDropdown) {
      searchInput.addEventListener('input', function () {
        clearTimeout(searchTimer);
        const q = searchInput.value.trim();
        if (q.length < 2) {
          searchDropdown.hidden = true;
          searchDropdown.innerHTML = '';
          return;
        }
        searchTimer = setTimeout(async function () {
          try {
            const res = await fetch(url('api/global-search.php?q=' + encodeURIComponent(q)));
            const data = await res.json();
            if (!data.ok || !data.groups || data.groups.length === 0) {
              searchDropdown.innerHTML = '<div class="dropdown-empty">No matching records found.</div>';
              searchDropdown.hidden = false;
              return;
            }
            let html = '';
            data.groups.forEach(function (g) {
              html += '<div class="search-group-title">' + escapeHtml(g.label) + '</div>';
              g.items.forEach(function (item) {
                html += '<a class="search-hit" href="' + escapeHtml(item.url) + '"><span>' + escapeHtml(item.title) + '</span><span class="text-xs text-muted">' + escapeHtml(item.meta || '') + '</span></a>';
              });
            });
            searchDropdown.innerHTML = html;
            searchDropdown.hidden = false;
          } catch (err) {
            searchDropdown.hidden = true;
          }
        }, 240);
      });

      document.addEventListener('click', function (e) {
        if (!e.target.closest('#globalSearchWrap')) {
          searchDropdown.hidden = true;
        }
      });
    }

    // Escape key closes modals & dropdowns
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay:not([hidden])').forEach(function (m) { m.hidden = true; });
        document.querySelectorAll('.dropdown.open').forEach(function (d) { d.classList.remove('open'); });
        if (searchDropdown) searchDropdown.hidden = true;
      }
    });
  });
})();
