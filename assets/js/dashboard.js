/* Ideafluxstudio_crm — Dashboard Chart.js Renderer (14 Analytics Charts) */
window.YBTDashboard = function (data, currencySymbol) {
  if (typeof Chart === 'undefined') return;

  const isDark = () => document.documentElement.getAttribute('data-theme') === 'dark';
  const textColor = () => isDark() ? '#94A3B8' : '#64748B';
  const gridColor = () => isDark() ? 'rgba(148,163,184,0.14)' : 'rgba(15,23,42,0.08)';
  const fmtMoney = (v) => (currencySymbol || '₹') + Number(v || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 });

  const palette = ['#0EA5E9', '#075985', '#16A34A', '#EAB308', '#DC2626', '#64748B', '#0284C7', '#0D9488'];
  const instances = [];

  function baseOpts(isCurrency) {
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { labels: { color: textColor(), boxWidth: 11, font: { size: 11 } } },
        tooltip: {
          callbacks: isCurrency ? {
            label: function (ctx) {
              const v = ctx.parsed.y != null ? ctx.parsed.y : (ctx.parsed.x != null ? ctx.parsed.x : ctx.parsed);
              return (ctx.dataset.label ? ctx.dataset.label + ': ' : '') + fmtMoney(v);
            }
          } : undefined
        }
      },
      scales: {
        x: { ticks: { color: textColor(), font: { size: 11 } }, grid: { color: 'transparent' } },
        y: { ticks: { color: textColor(), font: { size: 11 }, callback: isCurrency ? (v) => fmtMoney(v) : undefined }, grid: { color: gridColor() }, beginAtZero: true }
      }
    };
  }

  function make(id, cfg) {
    const el = document.getElementById(id);
    if (!el) return;
    instances.push(new Chart(el, cfg));
  }

  // 1. Revenue Trend
  make('chartRevenue', {
    type: 'line',
    data: { labels: data.months, datasets: [{ label: 'Invoiced Revenue', data: data.revenue, borderColor: '#0EA5E9', backgroundColor: 'rgba(14,165,233,0.12)', tension: 0.3, fill: true, borderWidth: 2 }] },
    options: baseOpts(true)
  });

  // 2. Revenue vs Expenses
  make('chartRevExp', {
    type: 'bar',
    data: {
      labels: data.months,
      datasets: [
        { label: 'Invoiced Revenue', data: data.revenue, backgroundColor: '#0EA5E9', borderRadius: 4 },
        { label: 'Expenses', data: data.expenses, backgroundColor: '#DC2626', borderRadius: 4 }
      ]
    },
    options: baseOpts(true)
  });

  // 3. Cash Inflows vs Outflows
  make('chartCashflow', {
    type: 'bar',
    data: {
      labels: data.months,
      datasets: [
        { label: 'Cash Inflow', data: data.cash_in, backgroundColor: '#16A34A', borderRadius: 4 },
        { label: 'Cash Outflow', data: data.expenses, backgroundColor: '#EAB308', borderRadius: 4 }
      ]
    },
    options: baseOpts(true)
  });

  // 4. Invoice Status Distribution
  make('chartInvStatus', {
    type: 'doughnut',
    data: { labels: data.inv_status.labels, datasets: [{ data: data.inv_status.values, backgroundColor: palette, borderWidth: 1, borderColor: isDark() ? '#111827' : '#FFFFFF' }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { color: textColor(), boxWidth: 11 } } } }
  });

  // 5. Receivables Aging
  make('chartAging', {
    type: 'bar',
    data: { labels: data.aging.labels, datasets: [{ label: 'Outstanding', data: data.aging.values, backgroundColor: ['#0EA5E9', '#EAB308', '#F97316', '#EF4444', '#991B1B'], borderRadius: 4 }] },
    options: baseOpts(true)
  });

  // 6. Sales Pipeline by Stage (Value)
  make('chartPipeline', {
    type: 'bar',
    data: { labels: data.pipeline.labels, datasets: [{ label: 'Deal Value', data: data.pipeline.values, backgroundColor: '#075985', borderRadius: 4 }] },
    options: baseOpts(true)
  });

  // 7. Lead Conversion Funnel (Count)
  make('chartFunnel', {
    type: 'bar',
    data: { labels: data.funnel.labels, datasets: [{ label: 'Leads', data: data.funnel.values, backgroundColor: '#0284C7', borderRadius: 4 }] },
    options: { ...baseOpts(false), indexAxis: 'y' }
  });

  // 8. Customer Acquisition Trend
  make('chartAcq', {
    type: 'line',
    data: { labels: data.months, datasets: [{ label: 'New Customers', data: data.new_cust, borderColor: '#16A34A', backgroundColor: 'rgba(22,163,74,0.12)', tension: 0.3, fill: true, borderWidth: 2 }] },
    options: baseOpts(false)
  });

  // 9. Top Customers by Billed Amount
  make('chartTopCust', {
    type: 'bar',
    data: { labels: data.top_cust.labels, datasets: [{ label: 'Billed', data: data.top_cust.values, backgroundColor: '#0EA5E9', borderRadius: 4 }] },
    options: { ...baseOpts(true), indexAxis: 'y' }
  });

  // 10. Product / Service Performance
  make('chartTopProd', {
    type: 'bar',
    data: { labels: data.top_prod.labels, datasets: [{ label: 'Sales', data: data.top_prod.values, backgroundColor: '#075985', borderRadius: 4 }] },
    options: { ...baseOpts(true), indexAxis: 'y' }
  });

  // 11. Expense Categories
  make('chartExpCats', {
    type: 'doughnut',
    data: { labels: data.exp_cats.labels, datasets: [{ data: data.exp_cats.values, backgroundColor: palette, borderWidth: 1, borderColor: isDark() ? '#111827' : '#FFFFFF' }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { color: textColor(), boxWidth: 11 } } } }
  });

  // 12. Quotation Conversion
  make('chartQuotes', {
    type: 'pie',
    data: { labels: data.quotes.labels, datasets: [{ data: data.quotes.values, backgroundColor: palette, borderWidth: 1, borderColor: isDark() ? '#111827' : '#FFFFFF' }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { color: textColor(), boxWidth: 11 } } } }
  });

  // 13. Payment Collection Trend
  make('chartPayments', {
    type: 'line',
    data: { labels: data.months, datasets: [{ label: 'Payments Collected', data: data.cash_in, borderColor: '#16A34A', backgroundColor: 'rgba(22,163,74,0.1)', tension: 0.3, fill: true, borderWidth: 2 }] },
    options: baseOpts(true)
  });

  // 14. New vs Returning Customers
  make('chartNewRet', {
    type: 'bar',
    data: {
      labels: data.months,
      datasets: [
        { label: 'New', data: data.new_cust, backgroundColor: '#0EA5E9', borderRadius: 4 },
        { label: 'Returning Billed', data: data.ret_cust, backgroundColor: '#075985', borderRadius: 4 }
      ]
    },
    options: baseOpts(false)
  });

  window.addEventListener('ybt:theme-changed', function () {
    instances.forEach(function (c) {
      if (c.options.plugins && c.options.plugins.legend && c.options.plugins.legend.labels) {
        c.options.plugins.legend.labels.color = textColor();
      }
      if (c.options.scales) {
        ['x', 'y'].forEach(function (axis) {
          if (c.options.scales[axis] && c.options.scales[axis].ticks) {
            c.options.scales[axis].ticks.color = textColor();
          }
          if (c.options.scales[axis] && c.options.scales[axis].grid && axis === 'y') {
            c.options.scales[axis].grid.color = gridColor();
          }
        });
      }
      c.update();
    });
  });
};
