/* =========================================================
   Swadista — motion layer (reveal, counters, typing, tilt…)
   Every effect is optional: the site works fully without it.
   ========================================================= */
(function () {
  'use strict';
  var root = document.documentElement;
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  root.classList.add('sw-js');

  function ready(fn) { document.readyState !== 'loading' ? fn() : document.addEventListener('DOMContentLoaded', fn); }

  ready(function () {

    /* ── scroll progress bar, navbar shadow, back-to-top ── */
    var bar = document.createElement('div'); bar.className = 'sw-progress'; document.body.appendChild(bar);
    var top = document.createElement('button'); top.className = 'sw-top'; top.type = 'button';
    top.setAttribute('aria-label', 'Back to top'); top.innerHTML = '<i class="bi bi-arrow-up"></i>';
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' }); });
    document.body.appendChild(top);
    var nav = document.querySelector('.cf-navbar'), ticking = false;
    function onScroll() {
      var h = document.documentElement.scrollHeight - innerHeight, y = scrollY;
      bar.style.width = (h > 0 ? (y / h) * 100 : 0) + '%';
      top.classList.toggle('show', y > 500);
      if (nav) nav.classList.toggle('scrolled', y > 20);
      ticking = false;
    }
    addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
    onScroll();

    /* ── scroll reveal with stagger ── */
    var isAdmin = !!document.querySelector('.admin-shell');
    var targets = '.section-header, .pkg-card, .occasion-card, .service-style, .flow-step, .why-card, .menu-dish, .testi-card, ' +
                  '.stat-item, .cf-form-card, .trk-card, .stat-card, .cat-pills' + (isAdmin ? '' : ', .table-card');
    var zoom = '.pkg-card, .occasion-card, .why-card, .testi-card, .menu-dish';
    var els = Array.prototype.slice.call(document.querySelectorAll(targets));
    var flows = Array.prototype.slice.call(document.querySelectorAll('.flow-steps, .service-styles'));

    if (!reduce && 'IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) return;
          var el = en.target; io.unobserve(el);
          el.classList.add('sw-in');
          if (el.classList.contains('sw-reveal')) {
            var d = parseInt((el.style.getPropertyValue('--d') || '0'), 10) || 0;
            // hand back original hover transitions once the entrance is done
            setTimeout(function () { el.classList.remove('sw-reveal', 'sw-zoom', 'sw-in'); el.style.removeProperty('--d'); }, 800 + d);
          }
        });
      }, { threshold: 0.02, rootMargin: '120px 0px 120px 0px' });

      els.forEach(function (el) {
        var unit = el.closest('[class*="col-"]') || el;            // cards live inside grid columns
        var idx = Array.prototype.indexOf.call(unit.parentNode.children, unit);
        var i = idx % 4;                                              // cascade within a row
        el.classList.add('sw-reveal'); if (el.matches(zoom)) el.classList.add('sw-zoom');
        el.style.setProperty('--d', (i * 80) + 'ms');
        io.observe(el);
      });
      flows.forEach(function (el) { io.observe(el); });
    }

    /* ── count-up numbers: <span data-count="500" data-suffix="+"> ── */
    var counters = document.querySelectorAll('[data-count]');
    function runCount(el) {
      var end = parseFloat(el.dataset.count), suf = el.dataset.suffix || '', dec = (el.dataset.count.split('.')[1] || '').length;
      if (reduce) { el.textContent = end.toFixed(dec) + suf; return; }
      var t0 = null, dur = 1700;
      (function step(ts) {
        if (!t0) t0 = ts; var p = Math.min((ts - t0) / dur, 1), e = 1 - Math.pow(1 - p, 3);
        el.textContent = (end * e).toFixed(dec).replace(/\B(?=(\d{3})+(?!\d))/g, dec ? '' : ',') + suf;
        if (p < 1) requestAnimationFrame(step);
      })(performance.now());
    }
    if ('IntersectionObserver' in window) {
      var co = new IntersectionObserver(function (en) {
        en.forEach(function (x) { if (x.isIntersecting) { co.unobserve(x.target); runCount(x.target); } });
      }, { threshold: 0.6 });
      counters.forEach(function (c) { co.observe(c); });
    }

    /* ── typing line in hero ── */
    var typed = document.getElementById('swTyped');
    if (typed) {
      var words = []; try { words = JSON.parse(typed.dataset.words || '[]'); } catch (e) {}
      if (words.length) {
        if (reduce) { typed.textContent = words[0]; }
        else {
          var wi = 0, ci = 0, del = false;
          (function tick() {
            var w = words[wi];
            typed.textContent = w.slice(0, ci);
            if (!del && ci === w.length) { del = true; return setTimeout(tick, 1500); }
            if (del && ci === 0) { del = false; wi = (wi + 1) % words.length; return setTimeout(tick, 350); }
            ci += del ? -1 : 1; setTimeout(tick, del ? 38 : 85);
          })();
        }
      }
    }

    /* ── subtle button ripple ── */
    document.addEventListener('click', function (e) {
      var b = e.target.closest('.btn-cf-primary, .btn-cf-accent, .btn-hero-primary, .btn-hero-outline, .btn-cf-outline');
      if (!b || reduce) return;
      var r = b.getBoundingClientRect(), s = Math.max(r.width, r.height), sp = document.createElement('span');
      sp.className = 'sw-ripple'; sp.style.cssText = 'width:' + s + 'px;height:' + s + 'px;left:' + (e.clientX - r.left - s / 2) + 'px;top:' + (e.clientY - r.top - s / 2) + 'px';
      b.appendChild(sp); setTimeout(function () { sp.remove(); }, 700);
    });
  });
})();
