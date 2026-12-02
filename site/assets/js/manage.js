/* אזור הניהול (/ניהול/): הקטנת תמונה לפני ההעלאה ותצוגה מקדימה, אישור לפני מחיקה,
   מניעת שליחה כפולה, ואזהרה כשיוצאים מטופס בלי לשמור. */
(function () {
  'use strict';

  var MAX = 2000;        // הצלע הארוכה של התמונה אחרי ההקטנה
  var pending = null;    // הקטנה שעוד רצה
  var dirty = false;
  var sending = false;

  /* ---------- תמונה: תצוגה מקדימה והקטנה (צילום מהטלפון יכול להיות 5MB ויותר) */
  function shrink(file) {
    return new Promise(function (resolve) {
      if (!window.DataTransfer || !/^image\//.test(file.type) || file.type === 'image/gif') { resolve(null); return; }
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, MAX / Math.max(w, h));
        if (k === 1 && file.size < 1500000 && /jpe?g|webp/.test(file.type)) { URL.revokeObjectURL(url); resolve(null); return; }
        var c = document.createElement('canvas');
        c.width = Math.round(w * k); c.height = Math.round(h * k);
        var ctx = c.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);   // שקיפות ב־PNG לא תהפוך לשחור
        ctx.drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob(function (b) {
          if (!b || b.size >= file.size) { resolve(null); return; }
          resolve(new File([b], (file.name.replace(/\.[^.]+$/, '') || 'photo') + '.jpg', { type: 'image/jpeg' }));
        }, 'image/jpeg', 0.86);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(null); };   // למשל HEIC בדפדפן שלא קורא אותו: נשלח כמו שהוא
      img.src = url;
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-photo-input]'), function (input) {
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) return;
      var box = input.closest('.m-photo').querySelector('[data-photo-preview]');
      var im = new Image();
      im.alt = 'התמונה שנבחרה';
      im.src = URL.createObjectURL(file);
      box.innerHTML = '';
      box.appendChild(im);
      var drop = input.closest('.m-photo__drop');
      if (drop) drop.classList.add('has-img');
      var cta = input.closest('.m-photo').querySelector('[data-photo-cta]');
      if (cta) cta.lastChild.textContent = 'החלפת התמונה';
      var tl = input.closest('.m-photo').querySelector('[data-photo-tools]');   // כלי התמונה מופיעים כשיש תמונה
      if (tl) {
        tl.hidden = false;
        tl.querySelector('[data-photo-compare]').hidden = true;
        tl.querySelector('[data-photo-msg]').textContent = '';
      }
      dirty = true;
      pending = shrink(file).then(function (small) {
        if (small) {
          var dt = new DataTransfer();
          dt.items.add(small);
          input.files = dt.files;
        }
      }).catch(function () {}).then(function () { pending = null; });
    });
  });

  /* ---------- כלי תמונה: שיפור אור וצבע, ורקע אחיד. מציגים לפני/אחרי, ונשמר רק אם בוחרים בחדשה */
  Array.prototype.forEach.call(document.querySelectorAll('[data-photo-tools]'), function (tools) {
    var box = tools.closest('.m-photo');
    var input = box.querySelector('[data-photo-input]');
    var form = tools.closest('form');
    var msg = tools.querySelector('[data-photo-msg]');
    var cmp = tools.querySelector('[data-photo-compare]');
    var before = tools.querySelector('[data-compare-before]');
    var after = tools.querySelector('[data-compare-after]');
    var buttons = tools.querySelectorAll('[data-photo-tool]');
    var result = null;
    var currentSrc = function () {
      if (input.files && input.files[0]) return URL.createObjectURL(input.files[0]);
      var im = box.querySelector('[data-photo-preview] img');
      return im ? (im.currentSrc || im.src) : '';
    };
    var lock = function (on) { Array.prototype.forEach.call(buttons, function (b) { b.disabled = on; }); };
    Array.prototype.forEach.call(buttons, function (btn) {
      var label = btn.innerHTML;
      btn.addEventListener('click', function () {
        var tool = btn.getAttribute('data-photo-tool');
        lock(true);
        btn.setAttribute('aria-busy', 'true');
        btn.textContent = tool === 'bg' ? 'מחליפים רקע… עד חצי דקה' : 'משפרים…';
        msg.textContent = '';
        cmp.hidden = true;
        Promise.resolve(pending).then(function () {   // מחכים שהתמונה תוקטן
          var fd = new FormData();
          fd.append('action', 'hakef_photo_tool');
          fd.append('_wpnonce', tools.getAttribute('data-nonce'));
          fd.append('tool', tool);
          fd.append('kind', tools.getAttribute('data-kind'));
          var idf = form.querySelector('[name="id"]');
          fd.append('id', idf ? idf.value : '0');
          if (input.files && input.files[0]) fd.append('photo', input.files[0]);
          return fetch(tools.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin' });
        }).then(function (r) { return r.json(); }).then(function (d) {
          if (!d || !d.ok) { msg.textContent = (d && d.msg) || 'לא הצליח. נסו שוב.'; return; }
          result = d.src;
          before.src = currentSrc();
          after.src = d.src;
          cmp.hidden = false;
          msg.textContent = 'משווים, ובוחרים איזו תמונה לשמור.';
          cmp.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }).catch(function () {
          msg.textContent = 'אין חיבור כרגע. נסו שוב.';
        }).then(function () {
          lock(false);
          btn.removeAttribute('aria-busy');
          btn.innerHTML = label;
        });
      });
    });
    tools.querySelector('[data-photo-use]').addEventListener('click', function () {
      if (!result) return;
      fetch(result).then(function (r) { return r.blob(); }).then(function (blob) {
        var file = new File([blob], 'photo-' + Date.now() + '.jpg', { type: 'image/jpeg' });
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;   // נשמרת עם הטופס, כמו תמונה שנבחרה
        var prev = box.querySelector('[data-photo-preview]');
        var im = new Image();
        im.alt = 'התמונה החדשה';
        im.src = URL.createObjectURL(file);
        prev.innerHTML = '';
        prev.appendChild(im);
        var rm = form.querySelector('[name="photo_remove"]');
        if (rm) rm.checked = false;
        dirty = true;
        cmp.hidden = true;
        result = null;
        msg.textContent = 'מעולה. התמונה החדשה תישמר כשלוחצים על פרסום או שמירה.';
      });
    });
    tools.querySelector('[data-photo-keep]').addEventListener('click', function () {
      cmp.hidden = true;
      result = null;
      msg.textContent = 'נשארה התמונה המקורית.';
    });
  });

  /* ---------- שליחה: אישור למחיקה, המתנה להקטנה, ובלי לחיצה כפולה */
  document.addEventListener('submit', function (e) {
    var f = e.target;
    var msg = f.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); return; }
    if (pending) {
      e.preventDefault();
      var s = e.submitter;
      pending.then(function () { if (f.requestSubmit) { f.requestSubmit(s || undefined); } else { f.submit(); } });
      return;
    }
    if (f.dataset.sent) { e.preventDefault(); return; }
    f.dataset.sent = '1';
    sending = true;
    var btn = e.submitter;
    if (btn) {
      setTimeout(function () {   // אחרי שהדפדפן כבר לקח את שם הכפתור וערכו
        btn.classList.add('is-busy');
        btn.setAttribute('aria-busy', 'true');
        if (f.hasAttribute('data-m-form')) btn.textContent = 'שומרים…';
      }, 0);
    }
  });

  /* ---------- מוצר: "להציג גם ב" בלי הקטגוריה הראשית שנבחרה */
  var mainCat = document.querySelector('[data-main-cat]');
  if (mainCat) {
    var syncCats = function () {
      Array.prototype.forEach.call(document.querySelectorAll('input[name="more[]"]'), function (cb) {
        var same = cb.value === mainCat.value;
        cb.closest('label').hidden = same;
        if (same) cb.checked = false;
      });
    };
    mainCat.addEventListener('change', syncCats);
    syncCats();
  }

  /* ---------- תיבות טקסט שגדלות עם הכתיבה (נוח בטלפון: רואים את כל המתכון בלי לגלול בתוך התיבה) */
  Array.prototype.forEach.call(document.querySelectorAll('.m-form textarea'), function (t) {
    var grow = function () { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; };
    t.addEventListener('input', grow);
    if (t.value) grow();
  });

  /* ---------- "לכתוב לי עכשיו": תיאור/תקציר אוטומטי לפני השמירה, כדי לראות ולשנות */
  Array.prototype.forEach.call(document.querySelectorAll('[data-ai-write]'), function (btn) {
    var form = btn.closest('form');
    var msg = btn.parentNode.querySelector('[data-ai-msg]');
    var label = btn.innerHTML;
    var val = function (name) { var el = form.querySelector('[name="' + name + '"]'); return el ? el.value : ''; };
    var put = function (name, text) {
      var el = form.querySelector('[name="' + name + '"]');
      if (!el || typeof text !== 'string') return;
      el.value = text;
      el.dispatchEvent(new Event('input', { bubbles: true }));   // גובה התיבה, וסימון שיש שינוי שלא נשמר
    };
    btn.addEventListener('click', function () {
      var kind = btn.getAttribute('data-ai-write');
      var targets = kind === 'recipe' ? ['summary'] : ['short', 'desc'];
      if (kind !== 'offer' && !val('title').trim()) { msg.textContent = 'קודם כותבים שם.'; form.querySelector('[name="title"]').focus(); return; }
      var filled = targets.some(function (n) { return val(n).trim(); });
      if (filled && !window.confirm('להחליף את מה שכבר כתוב?')) return;
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      btn.textContent = 'כותבים… כמה שניות';
      msg.textContent = '';
      Promise.resolve(pending).then(function () {   // מחכים שהתמונה תוקטן
        var fd = new FormData();
        fd.append('action', 'hakef_ai_write');
        fd.append('_wpnonce', btn.getAttribute('data-nonce'));
        fd.append('kind', kind);
        fd.append('id', val('id'));
        fd.append('title', val('title'));
        fd.append('cat', val('cat'));
        if (kind === 'recipe') { fd.append('ingredients', val('ingredients')); fd.append('steps', val('steps')); }
        var photo = form.querySelector('[data-photo-input]');
        if (photo && photo.files && photo.files[0]) fd.append('photo', photo.files[0]);
        return fetch(btn.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin' });
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.ok) { msg.textContent = (d && d.msg) || 'לא הצליח. נסו שוב.'; return; }
        targets.forEach(function (n) { put(n, d[n]); });
        msg.textContent = 'נכתב. אפשר לשנות כל מילה, ואז לשמור.';
        var first = form.querySelector('[name="' + targets[0] + '"]');
        if (first) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
      }).catch(function () {
        msg.textContent = 'אין חיבור כרגע. נסו שוב, או השאירו ריק וזה ייכתב לבד בשמירה.';
      }).then(function () {
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        btn.innerHTML = label;
      });
    });
  });

  /* ---------- יציאה מטופס עם שינויים שלא נשמרו */
  Array.prototype.forEach.call(document.querySelectorAll('[data-m-form]'), function (f) {
    f.addEventListener('input', function () { dirty = true; });
  });
  window.addEventListener('beforeunload', function (e) {
    if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; }
  });
})();
