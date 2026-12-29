/* =========================================================
   Swadista v2 — script.js
   ========================================================= */
document.addEventListener('DOMContentLoaded', function () {

  /* ── Menu category + diet + search filter (home page) ── */
  const catPills   = document.querySelectorAll('.cat-pill');
  const dietBtns   = document.querySelectorAll('#dietFilter [data-diet]');
  const menuSearch = document.getElementById('menuSearch');
  const dishes     = document.querySelectorAll('.menu-dish');
  const emptyEl    = document.getElementById('menuEmptyState');

  let activeCat  = 'all';
  let activeDiet = 'all';
  let searchQ    = '';

  function filterDishes() {
    let visible = 0;
    dishes.forEach(d => {
      const matchCat  = (activeCat === 'all' || d.dataset.cat === activeCat);
      const matchDiet = (activeDiet === 'all' || d.dataset.veg === activeDiet);
      const matchText = (!searchQ || (d.dataset.name || '').includes(searchQ));
      const show = matchCat && matchDiet && matchText;
      d.style.display = show ? '' : 'none';
      if (show) {
        d.classList.remove('sw-reveal', 'sw-zoom', 'sw-in');
        d.style.removeProperty('--d');
        visible++;
      }
    });
    if (emptyEl) emptyEl.style.display = visible === 0 ? 'block' : 'none';
  }

  catPills.forEach(pill => {
    pill.addEventListener('click', function () {
      catPills.forEach(p => p.classList.remove('active'));
      this.classList.add('active');
      activeCat = this.dataset.cat;
      filterDishes();
    });
  });

  dietBtns.forEach(btn => {
    btn.addEventListener('click', function () {
      dietBtns.forEach(b => {
        b.classList.remove('active', 'btn-dark', 'btn-success', 'btn-danger');
        if (b.dataset.diet === 'all') b.classList.add('btn-outline-dark');
        else if (b.dataset.diet === '1') b.classList.add('btn-outline-success');
        else b.classList.add('btn-outline-danger');
      });
      this.classList.add('active');
      this.classList.remove('btn-outline-dark', 'btn-outline-success', 'btn-outline-danger');
      if (this.dataset.diet === 'all') this.classList.add('btn-dark');
      else if (this.dataset.diet === '1') this.classList.add('btn-success');
      else this.classList.add('btn-danger');
      activeDiet = this.dataset.diet;
      filterDishes();
    });
  });

  if (menuSearch) {
    menuSearch.addEventListener('input', function () {
      searchQ = this.value.trim().toLowerCase();
      filterDishes();
    });
  }

  /* ── Live price calculation (booking page) ── */
  const pkgSel    = document.getElementById('package_id');
  const guestInp  = document.getElementById('guest_count');
  const menuCbs   = document.querySelectorAll('.menu-item-check');

  const perPlateEl= document.getElementById('perPlateAmount');
  const baseEl    = document.getElementById('baseAmount');
  const menuEl    = document.getElementById('menuAmount');
  const totalEl   = document.getElementById('totalAmount');
  const advEl     = document.getElementById('advanceAmount');
  const balEl     = document.getElementById('balanceAmount');

  const baseHid   = document.getElementById('base_amount_hidden');
  const menuHid   = document.getElementById('menu_amount_hidden');
  const totalHid  = document.getElementById('total_amount_hidden');

  function fmt(n) {
    return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function recalc() {
    if (!pkgSel) return;
    const guests    = Math.max(0, parseInt(guestInp?.value) || 0);
    const opt       = pkgSel.options[pkgSel.selectedIndex];
    const pricePG   = parseFloat(opt?.dataset?.price || 0);
    const base      = pricePG * guests;
    let   menuAmt   = 0;
    menuCbs.forEach(cb => {
      if (cb.checked) menuAmt += parseFloat(cb.dataset.price || 0) * guests;
    });
    const total   = base + menuAmt;
    const perPlate= guests > 0 ? (total / guests) : 0;
    const advance = Math.round(total * 0.30 * 100) / 100;
    const balance = Math.round((total - advance) * 100) / 100;

    if (perPlateEl) perPlateEl.textContent = '₹' + perPlate.toLocaleString('en-IN', { maximumFractionDigits: 0 }) + ' / guest';
    if (baseEl)   baseEl.textContent   = fmt(base);
    if (menuEl)   menuEl.textContent   = fmt(menuAmt);
    if (totalEl)  totalEl.textContent  = fmt(total);
    if (advEl)    advEl.textContent    = fmt(advance);
    if (balEl)    balEl.textContent    = fmt(balance);
    if (baseHid)  baseHid.value  = base.toFixed(2);
    if (menuHid)  menuHid.value  = menuAmt.toFixed(2);
    if (totalHid) totalHid.value = total.toFixed(2);
  }

  if (pkgSel)   pkgSel.addEventListener('change', recalc);
  if (guestInp) guestInp.addEventListener('input', recalc);
  menuCbs.forEach(cb => cb.addEventListener('change', recalc));
  recalc();

  /* ── Highlight selected menu item rows ── */
  menuCbs.forEach(cb => {
    const card = cb.closest('label');
    function applyStyle() {
      if (cb.checked) {
        card.style.borderColor = 'var(--primary)';
        card.style.background  = 'rgba(27,67,50,0.04)';
      } else {
        card.style.borderColor = '';
        card.style.background  = '';
      }
    }
    cb.addEventListener('change', applyStyle);
    applyStyle();
  });

  /* ── Star rating (feedback page) ── */
  const starInputs = document.querySelectorAll('.star-input');
  if (starInputs.length) {
    starInputs.forEach(s => {
      s.addEventListener('click', function () {
        const val = parseInt(this.dataset.value);
        document.getElementById('ratingValue').value = val;
        starInputs.forEach(si => {
          const sv = parseInt(si.dataset.value);
          si.classList.toggle('bi-star-fill', sv <= val);
          si.classList.toggle('bi-star', sv > val);
        });
      });
      s.addEventListener('mouseenter', function () {
        const val = parseInt(this.dataset.value);
        starInputs.forEach(si => {
          si.style.color = parseInt(si.dataset.value) <= val ? 'var(--accent)' : 'var(--border)';
        });
      });
    });
    document.querySelector('.star-rating-wrap')?.addEventListener('mouseleave', function () {
      const val = parseInt(document.getElementById('ratingValue')?.value || 0);
      starInputs.forEach(si => {
        si.style.color = parseInt(si.dataset.value) <= val ? 'var(--accent)' : 'var(--border)';
      });
    });
  }

});
