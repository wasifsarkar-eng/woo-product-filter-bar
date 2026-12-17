(() => {
  const money = value => `${WPFBar.currency}${Number(value).toLocaleString(undefined, { maximumFractionDigits: 0 })}`;
  const request = (values, results, view = 'grid') => {
    const data = new FormData(); Object.entries(values).forEach(([key, value]) => data.append(key, value));
    data.append('action', 'wpf_filter_products'); data.append('nonce', WPFBar.nonce); data.append('view', view);
    results.setAttribute('aria-busy', 'true');
    fetch(WPFBar.ajaxUrl, { method: 'POST', body: data }).then(r => r.json()).then(r => { results.innerHTML = r.success ? r.data.html : '<p class="wpf-empty">Unable to load products.</p>'; }).catch(() => { results.innerHTML = '<p class="wpf-empty">Unable to load products.</p>'; }).finally(() => results.removeAttribute('aria-busy'));
  };
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.wpf-new-page-results').forEach(results => { try { request(JSON.parse(results.dataset.wpfQuery || '{}'), results); } catch (_) { results.innerHTML = '<p class="wpf-empty">Unable to load products.</p>'; } });
    document.querySelectorAll('.wpf-bar').forEach(bar => {
      const form = bar.querySelector('.wpf-form'), results = bar.querySelector('.wpf-results'), ranges = [...form.querySelectorAll('input[type="range"]')]; let view = 'grid';
      const updateRange = () => { let [low, high] = ranges.map(r => +r.value); if (low > high) [low, high] = [high, low]; const row = bar.querySelector('.wpf-price-row'), min = +row.dataset.min, max = +row.dataset.max, pct = value => ((value - min) / (max - min)) * 100; form.querySelector('.wpf-range-track').style.setProperty('--start', `${pct(low)}%`); form.querySelector('.wpf-range-track').style.setProperty('--end', `${pct(high)}%`); form.querySelector('output').innerHTML = `${money(low)} – ${money(high)}`; };
      const search = () => request(Object.fromEntries(new FormData(form).entries()), results, view);
      updateRange();
      form.addEventListener('submit', event => { if (bar.dataset.resultsLocation === 'page') return; event.preventDefault(); search(); });
      let timer; form.addEventListener('input', event => { if (event.target.type === 'range') updateRange(); if (bar.dataset.live === '1' && bar.dataset.resultsLocation !== 'page') { clearTimeout(timer); timer = setTimeout(search, 300); } });
      form.addEventListener('change', () => { if (bar.dataset.live === '1' && bar.dataset.resultsLocation !== 'page') search(); });
      if (results) results.addEventListener('click', event => { const button = event.target.closest('[data-view]'); if (!button) return; view = button.dataset.view; search(); });
    });
    document.addEventListener('click', event => { const button = event.target.closest('.wpf-new-page-results [data-view]'); if (!button) return; const results = button.closest('.wpf-new-page-results'); try { request(JSON.parse(results.dataset.wpfQuery || '{}'), results, button.dataset.view); } catch (_) {} });
  });
})();
