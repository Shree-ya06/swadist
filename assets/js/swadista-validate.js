/* =========================================================
   Swadista — live form validation
   • Every field is checked as the customer types / leaves it
   • Digits-only, letters-only and auto-format masks
   • Password strength + requirement checklist, character counters
   • Double-submit protection, shake + focus on the first error
   Use:  <form data-validate="register">   (rule-set below)
         <input data-rules="required|phone">  (per-field rules)
         data-live-only on the form = show feedback but never block
         submit (used where the page has its own wizard check)
   ========================================================= */
(function () {
  'use strict';

  var RULESETS = {
    register:  { full_name: 'required|name|min:3|max:80', email: 'required|email', phone: 'required|phone',
                 password: 'required|password', confirm_password: 'required|match:password' },
    login:     { email: 'required|email', password: 'required' },
    adminlogin:{ email: 'required|email', password: 'required' },
    otplogin:  { phone: 'required|phone' },
    otp:       { otp: 'required|otp' },
    contact:   { name: 'required|name|min:2|max:80', email: 'required|email', subject: 'max:120', message: 'required|min:10|max:1000' },
    feedback:  { message: 'required|min:10|max:500' },
    booking:   { package_id: 'required', event_type: 'required', event_date: 'required|future|within2y',
                 guest_count: 'required|int|minv:50|maxv:5000', venue_name: 'required|min:3|max:120',
                 venue_address: 'required|min:5|max:250', venue_city: 'required', venue_state: 'required|min:2|max:60',
                 venue_pincode: 'required|pincode', venue_landmark: 'max:120', notes: 'max:500', confirm_advance: 'checked' }
  };

  var LABELS = { package_id: 'a catering package', event_type: 'an event type', event_date: 'the event date', guest_count: 'the guest count',
    venue_name: 'the venue / hall name', venue_address: 'the street address', venue_city: 'a city', venue_state: 'the state',
    venue_pincode: 'the pincode', venue_landmark: 'the landmark', notes: 'notes', full_name: 'your full name', name: 'your name',
    email: 'your email address', phone: 'your mobile number', password: 'a password', confirm_password: 'the confirmation password',
    message: 'your message', subject: 'the subject', otp: 'the OTP', staff_name: 'the staff name', amount: 'the amount',
    reference: 'the reference', vehicle_no: 'the vehicle number', eta_text: 'the ETA', title: 'the title', price: 'the price' };
  var NICE = { guest_count: 'guest count', venue_pincode: 'pincode', message: 'message', notes: 'notes', subject: 'subject', amount: 'amount' };

  var TYPOS = { 'gmial.com': 'gmail.com', 'gmai.com': 'gmail.com', 'gmil.com': 'gmail.com', 'gamil.com': 'gmail.com', 'gmail.co': 'gmail.com',
    'gmail.con': 'gmail.com', 'yahooo.com': 'yahoo.com', 'yaho.com': 'yahoo.com', 'hotmial.com': 'hotmail.com', 'outlok.com': 'outlook.com' };

  function labelOf(el) { return LABELS[el.name] || (el.name || 'this field').replace(/_/g, ' '); }
  function nice(el) { return NICE[el.name] || (el.name || 'value').replace(/_/g, ' '); }
  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function isoDate(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }

  /* ---------- the rules: return an error string, or null if fine ---------- */
  var R = {
    required: function (v, el) {
      if (el.type === 'checkbox') return el.checked ? null : 'Please tick this box to continue.';
      if (v !== '') return null;
      return el.tagName === 'SELECT' ? 'Please select ' + labelOf(el) + '.' : 'Please enter ' + labelOf(el) + '.';
    },
    checked: function (v, el) { return el.checked ? null : (el.name === 'confirm_advance' ? 'Please tick the advance payment agreement.' : 'Please tick this box to continue.'); },
    email: function (v) {
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return 'Enter a valid email, e.g. name@gmail.com.';
      var dom = v.split('@')[1].toLowerCase();
      return TYPOS[dom] ? 'Did you mean ' + v.split('@')[0] + '@' + TYPOS[dom] + '?' : null;
    },
    phone: function (v) {
      var d = v.replace(/\s/g, '');
      if (/^\d{10}$/.test(d) && /^[6-9]/.test(d)) return null;
      if (d.length && !/^[6-9]/.test(d)) return 'Mobile numbers start with 6, 7, 8 or 9.';
      if (/^\d+$/.test(d) && d.length < 10) return 'Enter all 10 digits (' + d.length + '/10 so far).';
      return 'Enter a valid 10-digit mobile number.';
    },
    name: function (v) { return /^[\p{L}][\p{L}\p{M} .'-]*$/u.test(v) ? null : 'Use letters, spaces, hyphens or apostrophes only.'; },
    password: function (v) {
      if (v.length < 8) return 'Use at least 8 characters.';
      if (!/[A-Z]/.test(v)) return 'Add an uppercase letter (A–Z).';
      if (!/[a-z]/.test(v)) return 'Add a lowercase letter (a–z).';
      if (!/[0-9]/.test(v)) return 'Add a number (0–9).';
      return null;
    },
    otp: function (v) { return /^\d{6}$/.test(v) ? null : 'Enter the 6-digit OTP (' + v.length + '/6).'; },
    pincode: function (v) { return /^\d{6}$/.test(v) ? null : 'Pincode must be exactly 6 digits.'; },
    int: function (v, el) { return /^\d+$/.test(v) ? null : 'Enter a whole number for the ' + nice(el) + '.'; },
    num: function (v) { return /^\d+(\.\d{1,2})?$/.test(v) ? null : 'Enter a valid amount (up to 2 decimals).'; },
    vehicle: function (v) { return /^[A-Za-z]{2}[ -]?\d{1,2}[ -]?[A-Za-z]{0,3}[ -]?\d{1,4}$/.test(v) ? null : 'Enter a valid vehicle number, e.g. KA01AB1234.'; },
    future: function (v) { return v > isoDate(new Date()) ? null : 'Event date must be tomorrow or later.'; },
    within2y: function (v) { var m = new Date(); m.setFullYear(m.getFullYear() + 2); return v <= isoDate(m) ? null : 'Event date cannot be more than 2 years ahead.'; },
    min: function (v, el, a) { return v.length >= +a ? null : 'Write at least ' + a + ' characters (' + v.length + '/' + a + ').'; },
    max: function (v, el, a) { return v.length <= +a ? null : 'Keep it under ' + a + ' characters.'; },
    minv: function (v, el, a) { return +v >= +a ? null : 'Minimum ' + nice(el) + ' is ' + Number(a).toLocaleString('en-IN') + '.'; },
    maxv: function (v, el, a) { return +v <= +a ? null : 'Maximum ' + nice(el) + ' is ' + Number(a).toLocaleString('en-IN') + '.'; },
    match: function (v, el, a) {
      var o = el.form.elements[a]; return o && v === o.value ? null : 'Passwords do not match.';
    }
  };

  /* ---------- helpers ---------- */
  function rulesFor(el, form) {
    var s = el.dataset.rules; if (s) return s.split('|');
    var set = RULESETS[form.dataset.validate]; return set && set[el.name] ? set[el.name].split('|') : [];
  }
  function validateEl(el, form) {
    var rules = rulesFor(el, form); if (!rules.length) return null;
    var v = el.type === 'checkbox' ? '' : (el.value || '').trim();
    var needs = rules.some(function (r) { return r === 'required' || r === 'checked'; });
    if (!needs && v === '') return null;                         // optional + empty = fine
    for (var i = 0; i < rules.length; i++) {
      var p = rules[i].split(':'), fn = R[p[0]]; if (!fn) continue;
      var msg = fn(v, el, p[1]); if (msg) return msg;
    }
    return null;
  }
  function anchorOf(el) { return el.closest('.input-group') || (el.type === 'checkbox' ? (el.closest('.form-check') || el.parentElement) : el); }
  function msgBox(el) {
    var a = anchorOf(el), n = a.nextElementSibling;
    while (n && !n.classList.contains('sw-msg') && (n.classList.contains('sw-meter') || n.classList.contains('sw-meter-text') || n.classList.contains('sw-pwreq') || n.classList.contains('sw-count'))) n = n.nextElementSibling;
    if (n && n.classList.contains('sw-msg')) return n;
    var d = document.createElement('div'); d.className = 'sw-msg'; d.setAttribute('role', 'alert'); d.setAttribute('aria-live', 'polite');
    var after = a; while (after.nextElementSibling && /sw-(meter|pwreq|count)/.test(after.nextElementSibling.className)) after = after.nextElementSibling;
    after.insertAdjacentElement('afterend', d); return d;
  }
  function paint(el, msg) {
    var box = msgBox(el);
    el.classList.toggle('is-invalid', !!msg); el.classList.toggle('is-valid', !msg && (el.type === 'checkbox' || el.value.trim() !== ''));
    el.setAttribute('aria-invalid', msg ? 'true' : 'false');
    if (msg) { box.className = 'sw-msg bad'; box.innerHTML = '<i class="bi bi-exclamation-circle-fill"></i><span></span>'; box.lastChild.textContent = msg; }
    else { box.remove(); }
  }
  function check(el, form) { var m = validateEl(el, form); paint(el, m); return m; }

  function toast(text) {
    var old = document.querySelector('.sw-toast'); if (old) old.remove();
    var t = document.createElement('div'); t.className = 'sw-toast'; t.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i><span></span>'; t.lastChild.textContent = text;
    document.body.appendChild(t); setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 320); }, 3800);
  }

  /* ---------- input masks ---------- */
  function applyMask(el, rules) {
    var has = function (r) { return rules.indexOf(r) > -1; };
    var digits = has('phone') || has('otp') || has('pincode') || has('int');
    var len = has('phone') ? 10 : (has('otp') || has('pincode')) ? 6 : 0;
    if (len) el.maxLength = len;
    if (digits) { el.setAttribute('inputmode', 'numeric'); el.setAttribute('autocomplete', el.getAttribute('autocomplete') || (has('otp') ? 'one-time-code' : 'off')); }
    el.addEventListener('input', function () {
      var v = el.value, pos = el.selectionStart;
      if (digits) { v = v.replace(/\D/g, ''); if (len) v = v.slice(0, len); }
      else if (has('name')) v = v.replace(/[^\p{L}\p{M} .'-]/gu, '').replace(/^\s+/, '').replace(/\s{2,}/g, ' ');
      if (v !== el.value) { el.value = v; try { el.setSelectionRange(pos - 1 < 0 ? 0 : pos - 1, pos - 1 < 0 ? 0 : pos - 1); } catch (e) {} }
    });
    if (has('phone')) el.addEventListener('paste', function (e) {         // "+91 98765 43210" -> 9876543210
      var t = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
      if (t.length === 12 && t.slice(0, 2) === '91') t = t.slice(2); else if (t.length === 11 && t[0] === '0') t = t.slice(1);
      e.preventDefault(); el.value = t.slice(0, 10); el.dispatchEvent(new Event('input', { bubbles: true }));
    });
  }

  /* ---------- password meter + checklist, char counter ---------- */
  function addPasswordUI(el) {
    var a = anchorOf(el), hold = document.createElement('div');
    hold.innerHTML = '<div class="sw-meter"><span></span></div><span class="sw-meter-text"></span>' +
      '<ul class="sw-pwreq"><li data-r="len">8+ characters</li><li data-r="up">Uppercase</li><li data-r="low">Lowercase</li><li data-r="num">Number</li></ul>';
    var nodes = Array.prototype.slice.call(hold.children), at = a; nodes.forEach(function (n) { at.insertAdjacentElement('afterend', n); at = n; });
    var bar = nodes[0].firstChild, txt = nodes[1], li = nodes[2].querySelectorAll('li');
    function upd() {
      var v = el.value, ok = { len: v.length >= 8, up: /[A-Z]/.test(v), low: /[a-z]/.test(v), num: /[0-9]/.test(v) }, sc = 0;
      li.forEach(function (x) { var k = ok[x.dataset.r]; x.classList.toggle('ok', k); if (k) sc++; });
      if (/[^A-Za-z0-9]/.test(v) && sc === 4) sc = 5; if (v.length >= 12 && sc >= 4) sc = 5;
      var lv = [['', '#EDE8DF'], ['Weak', '#DC2626'], ['Fair', '#F59E0B'], ['Good', '#84CC16'], ['Strong', '#16A34A'], ['Excellent', '#15803D']][v ? sc : 0];
      bar.style.width = (v ? Math.max(sc, 1) * 20 : 0) + '%'; bar.style.background = lv[1]; txt.textContent = lv[0]; txt.style.color = lv[1];
    }
    el.addEventListener('input', upd); upd();
  }
  function addCounter(el, max) {
    el.maxLength = max; var c = document.createElement('div'); c.className = 'sw-count'; anchorOf(el).insertAdjacentElement('afterend', c);
    function upd() { var n = el.value.length; c.textContent = n + ' / ' + max; c.className = 'sw-count' + (n >= max ? ' max' : n > max * .9 ? ' warn' : ''); }
    el.addEventListener('input', upd); upd();
  }

  /* ---------- wire up a form ---------- */
  function setup(form) {
    form.noValidate = true;
    var liveOnly = form.hasAttribute('data-live-only');
    var fields = Array.prototype.filter.call(form.elements, function (el) {
      return /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) && !/^(hidden|submit|button|radio|file)$/.test(el.type) && rulesFor(el, form).length;
    });

    fields.forEach(function (el) {
      var rules = rulesFor(el, form); applyMask(el, rules);
      var mx = rules.filter(function (r) { return r.indexOf('max:') === 0; })[0];
      if (el.tagName === 'TEXTAREA' && mx) addCounter(el, +mx.split(':')[1]);
      if (rules.indexOf('password') > -1) addPasswordUI(el);

      var touched = false;
      var run = function () { check(el, form); };
      el.addEventListener('blur', function () { touched = true; if (el.value !== '' || el.type === 'checkbox' || rules.indexOf('required') > -1) run(); });
      el.addEventListener(el.tagName === 'SELECT' || el.type === 'checkbox' || el.type === 'date' ? 'change' : 'input', function () {
        var first = rules.indexOf('phone') > -1 && el.value && !/^[6-9]/.test(el.value);   // wrong first digit: tell them at once
        if (touched || first || el.classList.contains('is-invalid')) run();
        fields.forEach(function (o) {                                                      // keep "confirm password" in sync
          if (o !== el && rulesFor(o, form).indexOf('match:' + el.name) > -1 && o.value !== '') check(o, form);
        });
      });
    });

    form.addEventListener('submit', function (e) {
      if (!liveOnly) {
        var bad = [];
        fields.forEach(function (el) {
          if (el.type !== 'checkbox' && !el.getClientRects().length) return;                  // skip hidden steps
          if (check(el, form)) bad.push(el);
        });
        if (bad.length) {
          e.preventDefault(); e.stopImmediatePropagation();
          bad.forEach(function (el) { var a = anchorOf(el); a.classList.remove('sw-shake'); void a.offsetWidth; a.classList.add('sw-shake'); });
          if (bad[0].scrollIntoView) bad[0].scrollIntoView({ behavior: 'smooth', block: 'center' }); try { bad[0].focus({ preventScroll: true }); } catch (x) {}
          toast('Please fix ' + bad.length + ' highlighted field' + (bad.length > 1 ? 's' : '') + '.');
          return;
        }
      }
      var btn = e.submitter || form.querySelector('[type="submit"]');                      // stop double-clicks
      if (btn && !btn.classList.contains('sw-lock') && !form.hasAttribute('data-no-lock')) {
        setTimeout(function () { if (e.defaultPrevented) return; btn.dataset.orig = btn.innerHTML; btn.classList.add('sw-lock'); btn.innerHTML = '<span class="sw-spin"></span>Please wait…'; }, 0);
      }
    }, true);

    window.addEventListener('pageshow', function (ev) {                                    // back button: unlock
      if (!ev.persisted) return;
      form.querySelectorAll('.sw-lock').forEach(function (b) { b.classList.remove('sw-lock'); if (b.dataset.orig) b.innerHTML = b.dataset.orig; });
    });
  }

  function init() { document.querySelectorAll('form[data-validate]').forEach(setup); }
  document.readyState !== 'loading' ? init() : document.addEventListener('DOMContentLoaded', init);
  window.SwValidate = { check: check, rules: R };
})();
