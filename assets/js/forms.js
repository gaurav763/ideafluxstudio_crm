/* Ideafluxstudio_crm — Dynamic Line-Items Editor for Invoices & Quotations */
window.YBTLineItems = function (config) {
  const tbody = document.getElementById(config.tbodyId);
  const addBtn = document.getElementById(config.addBtnId);
  const taxModeSel = document.getElementById(config.taxModeId);
  const products = config.products || [];
  const symbol = config.currencySymbol || '₹';

  function fmt(n) {
    return symbol + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function productOptions(selectedId) {
    let opts = '<option value="">Custom item...</option>';
    products.forEach(function (p) {
      const sel = String(selectedId || '') === String(p.id) ? ' selected' : '';
      opts += '<option value="' + p.id + '" data-name="' + YBT.escapeHtml(p.name) + '" data-desc="' + YBT.escapeHtml(p.description || '') + '" data-hsn="' + YBT.escapeHtml(p.hsn_sac || '') + '" data-unit="' + YBT.escapeHtml(p.unit || 'Unit') + '" data-price="' + p.selling_price + '" data-tax="' + p.tax_rate + '"' + sel + '>' + YBT.escapeHtml(p.name) + '</option>';
    });
    return opts;
  }

  function addRow(item) {
    item = item || {};
    const tr = document.createElement('tr');
    tr.innerHTML =
      '<td>' +
        '<select name="items_product_id[]" class="form-select form-control-sm item-product mb-1">' + productOptions(item.product_id) + '</select>' +
        '<input type="text" name="items_name[]" class="form-control form-control-sm item-name mb-1" placeholder="Item / service name" value="' + YBT.escapeHtml(item.item_name || '') + '" required>' +
        '<input type="text" name="items_description[]" class="form-control form-control-sm item-desc" placeholder="Description (optional)" value="' + YBT.escapeHtml(item.description || '') + '">' +
      '</td>' +
      '<td><input type="text" name="items_hsn[]" class="form-control form-control-sm item-hsn" placeholder="HSN/SAC" value="' + YBT.escapeHtml(item.hsn_sac || '') + '" style="width:90px;"></td>' +
      '<td><input type="number" step="0.001" min="0.001" name="items_qty[]" class="form-control form-control-sm item-qty" value="' + (item.quantity || 1) + '" style="width:76px;" required></td>' +
      '<td><input type="text" name="items_unit[]" class="form-control form-control-sm item-unit" value="' + YBT.escapeHtml(item.unit || 'Unit') + '" style="width:68px;"></td>' +
      '<td><input type="number" step="0.01" min="0" name="items_price[]" class="form-control form-control-sm item-price" value="' + (item.unit_price || 0) + '" style="width:105px;" required></td>' +
      '<td><input type="number" step="0.01" min="0" max="100" name="items_discount[]" class="form-control form-control-sm item-disc" value="' + (item.discount_percent || 0) + '" style="width:70px;"></td>' +
      '<td><input type="number" step="0.01" min="0" max="100" name="items_tax[]" class="form-control form-control-sm item-tax" value="' + (item.tax_rate != null ? item.tax_rate : 18) + '" style="width:70px;"></td>' +
      '<td class="num font-semibold item-line-total" style="padding-top:12px;">' + fmt(0) + '</td>' +
      '<td style="padding-top:8px;"><button type="button" class="icon-btn icon-btn-sm text-danger item-remove" title="Remove row">&times;</button></td>';
    tbody.appendChild(tr);

    tr.querySelector('.item-product').addEventListener('change', function () {
      const opt = this.options[this.selectedIndex];
      if (opt && opt.value) {
        tr.querySelector('.item-name').value = opt.dataset.name || '';
        tr.querySelector('.item-desc').value = opt.dataset.desc || '';
        tr.querySelector('.item-hsn').value = opt.dataset.hsn || '';
        tr.querySelector('.item-unit').value = opt.dataset.unit || 'Unit';
        tr.querySelector('.item-price').value = opt.dataset.price || 0;
        tr.querySelector('.item-tax').value = opt.dataset.tax || 0;
      }
      recalc();
    });

    tr.querySelectorAll('input').forEach(function (inp) {
      inp.addEventListener('input', recalc);
    });

    tr.querySelector('.item-remove').addEventListener('click', function () {
      if (tbody.querySelectorAll('tr').length > 1) {
        tr.remove();
        recalc();
      }
    });

    recalc();
  }

  function recalc() {
    const mode = taxModeSel ? taxModeSel.value : 'gst_intra';
    let subtotal = 0, discountTotal = 0, taxableTotal = 0, cgst = 0, sgst = 0, igst = 0;

    tbody.querySelectorAll('tr').forEach(function (tr) {
      const qty = parseFloat(tr.querySelector('.item-qty').value) || 0;
      const price = parseFloat(tr.querySelector('.item-price').value) || 0;
      const discPct = Math.min(100, Math.max(0, parseFloat(tr.querySelector('.item-disc').value) || 0));
      const taxRate = mode === 'non_gst' ? 0 : Math.min(100, Math.max(0, parseFloat(tr.querySelector('.item-tax').value) || 0));

      const gross = qty * price;
      const disc = gross * (discPct / 100);
      const taxable = gross - disc;
      const tax = taxable * (taxRate / 100);
      const total = taxable + tax;

      subtotal += gross;
      discountTotal += disc;
      taxableTotal += taxable;
      if (mode === 'gst_intra') {
        cgst += tax / 2;
        sgst += tax / 2;
      } else if (mode === 'gst_inter') {
        igst += tax;
      }
      tr.querySelector('.item-line-total').textContent = fmt(total);
    });

    const taxTotal = cgst + sgst + igst;
    const rawGrand = taxableTotal + taxTotal;
    const set = function (id, val) { const el = document.getElementById(id); if (el) el.textContent = fmt(val); };
    set('sumSubtotal', subtotal);
    set('sumDiscount', discountTotal);
    set('sumTaxable', taxableTotal);
    set('sumCgst', cgst);
    set('sumSgst', sgst);
    set('sumIgst', igst);
    set('sumTax', taxTotal);
    set('sumGrand', rawGrand);

    const intraRows = document.querySelectorAll('.tax-intra-row');
    const interRows = document.querySelectorAll('.tax-inter-row');
    intraRows.forEach(function (el) { el.style.display = mode === 'gst_intra' ? 'flex' : 'none'; });
    interRows.forEach(function (el) { el.style.display = mode === 'gst_inter' ? 'flex' : 'none'; });
  }

  if (addBtn) addBtn.addEventListener('click', function () { addRow({}); });
  if (taxModeSel) taxModeSel.addEventListener('change', recalc);

  const initial = config.initialItems && config.initialItems.length ? config.initialItems : [{}];
  initial.forEach(addRow);
};
