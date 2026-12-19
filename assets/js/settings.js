/* Ideafluxstudio_crm — Settings Live Preview & AI Provider Tester */
document.addEventListener('DOMContentLoaded', function () {
  const root = document.documentElement;
  document.querySelectorAll('[data-live-var]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      const v = inp.getAttribute('data-live-var');
      const unit = inp.getAttribute('data-live-unit') || '';
      root.style.setProperty(v, inp.value + unit);
    });
  });

  const providerSel = document.getElementById('aiProviderType');
  if (providerSel) {
    providerSel.addEventListener('change', function () {
      const opt = providerSel.options[providerSel.selectedIndex];
      const urlInp = document.getElementById('aiBaseUrl');
      const protoSel = document.getElementById('aiProtocol');
      const modelInp = document.getElementById('aiModelId');
      if (urlInp && opt.dataset.url) urlInp.value = opt.dataset.url;
      if (protoSel && opt.dataset.proto) protoSel.value = opt.dataset.proto;
      if (modelInp && !modelInp.value && opt.dataset.model) modelInp.value = opt.dataset.model;
    });
  }

  document.querySelectorAll('[data-test-provider]').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      const id = Number(btn.getAttribute('data-test-provider'));
      btn.disabled = true;
      btn.textContent = 'Testing...';
      const res = await YBT.postJson('api/ai-test-provider.php', { id });
      btn.disabled = false;
      btn.textContent = 'Test Connection';
      if (res.ok) {
        YBT.toast(res.message || 'Connected!', 'success');
      } else {
        YBT.toast(res.error || 'Connection failed', 'error');
      }
      setTimeout(function () { location.reload(); }, 1000);
    });
  });

  const helpSearch = document.getElementById('helpSearchInput');
  if (helpSearch) {
    helpSearch.addEventListener('input', function () {
      const q = helpSearch.value.trim().toLowerCase();
      document.querySelectorAll('.help-doc-item').forEach(function (el) {
        el.style.display = !q || el.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  }
});
