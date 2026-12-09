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

  /* ---------- כתיבה אוטומטית לפני השמירה (כדי לראות ולשנות): תיאור, תקציר, ובמוצר גם קטגוריה ותגיות.
     במוצר חדש זה קורה לבד אחרי שיש שם ותמונה, וגם בכפתור "לכתוב לי עכשיו" */
  Array.prototype.forEach.call(document.querySelectorAll('[data-ai-write]'), function (btn) {
    var form = btn.closest('form');
    var msg = btn.parentNode.querySelector('[data-ai-msg]');
    var label = btn.innerHTML;
    var kind = btn.getAttribute('data-ai-write');
    var busy = false;
    var val = function (name) { var el = form.querySelector('[name="' + name + '"]'); return el ? el.value : ''; };
    var put = function (name, text) {
      var el = form.querySelector('[name="' + name + '"]');
      if (!el || typeof text !== 'string') return;
      el.value = text;
      el.dispatchEvent(new Event('input', { bubbles: true }));   // גובה התיבה, וסימון שיש שינוי שלא נשמר
    };
    var targets = kind === 'recipe' ? ['summary'] : ['short', 'desc', 'tags'];
    var sel = form.querySelector('select[name="cat"]');
    var newCat = form.querySelector('[data-new-cat]');
    var newNote = form.querySelector('[data-new-cat-note]');
    var catIsAuto = function () { return sel && ['', '__auto__', '__new__'].indexOf(sel.value) !== -1; };
    // קטגוריה: רק אם עוד לא בחרו ביד. קטגוריה חדשה מוצעת כאפשרות, ונוצרת רק אם משאירים אותה
    var applyCat = function (d) {
      if (!sel || !catIsAuto()) return '';
      var opt = sel.querySelector('option[value="__new__"]');
      if (d.cat && sel.querySelector('option[value="' + d.cat + '"]')) {
        sel.value = d.cat;
        if (opt) opt.remove();
        if (newCat) newCat.value = '';
        if (newNote) newNote.hidden = true;
      } else if (d.new_cat) {
        if (!opt) { opt = document.createElement('option'); opt.value = '__new__'; sel.appendChild(opt); }
        opt.textContent = 'קטגוריה חדשה: ' + d.new_cat;
        sel.value = '__new__';
        if (newCat) newCat.value = d.new_cat;
        if (newNote) { newNote.hidden = false; newNote.textContent = 'הוצעה קטגוריה חדשה: "' + d.new_cat + '". היא תיווצר רק אם משאירים אותה כאן. אפשר לבחור במקומה קטגוריה קיימת.'; }
      } else {
        return '';
      }
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      Array.prototype.forEach.call(form.querySelectorAll('input[name="more[]"]'), function (cb) {
        cb.checked = !cb.closest('label').hidden && (d.more || []).indexOf(cb.value) !== -1;
      });
      return 'קטגוריה';
    };
    var run = function (auto) {
      if (busy) return;
      if (kind !== 'offer' && !val('title').trim()) { if (!auto) { msg.textContent = 'קודם כותבים שם.'; form.querySelector('[name="title"]').focus(); } return; }
      var filled = targets.some(function (n) { return val(n).trim(); });
      if (filled && (auto || !window.confirm('להחליף את מה שכבר כתוב?'))) return;
      busy = true;
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      btn.textContent = 'כותבים… כמה שניות';
      msg.textContent = auto ? 'ממלאים לבד: ' + (kind === 'product' ? 'קטגוריה, תגיות ותיאור…' : 'תיאור…') : '';
      Promise.resolve(pending).then(function () {   // מחכים שהתמונה תוקטן
        var fd = new FormData();
        fd.append('action', 'hakef_ai_write');
        fd.append('_wpnonce', btn.getAttribute('data-nonce'));
        fd.append('kind', kind);
        fd.append('id', val('id'));
        fd.append('title', val('title'));
        fd.append('cat', catIsAuto() ? '' : val('cat'));
        if (kind === 'recipe') { fd.append('ingredients', val('ingredients')); fd.append('steps', val('steps')); }
        var photo = form.querySelector('[data-photo-input]');
        if (photo && photo.files && photo.files[0]) fd.append('photo', photo.files[0]);
        return fetch(btn.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin' });
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.ok) { msg.textContent = (d && d.msg) || 'לא הצליח. נסו שוב.'; return; }
        var done = [];
        if (kind !== 'recipe') {
          var c = applyCat(d);
          if (c) done.push(c);
          if (d.tags && d.tags.length) { put('tags', d.tags.join(', ')); done.push('תגיות'); }
          put('short', d.short); put('desc', d.desc); done.push('תיאור');
        } else {
          put('summary', d.summary);
        }
        msg.textContent = kind === 'recipe' ? 'נכתב. אפשר לשנות כל מילה, ואז לשמור.'
          : 'מולאו לבד: ' + done.join(', ') + '. אפשר לשנות הכול לפני הפרסום.';
        if (!auto) {
          var first = form.querySelector('[name="' + (kind === 'recipe' ? 'summary' : 'short') + '"]');
          if (first) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
      }).catch(function () {
        msg.textContent = 'אין חיבור כרגע. נסו שוב, או השאירו ריק וזה ייכתב לבד בשמירה.';
      }).then(function () {
        busy = false;
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        btn.innerHTML = label;
      });
    };
    btn.addEventListener('click', function () { run(false); });
    // מוצר חדש: מילוי לבד פעם אחת, כשיש שם ותמונה
    if (btn.hasAttribute('data-ai-auto')) {
      var ran = false;
      var photoIn = form.querySelector('[data-photo-input]');
      var titleIn = form.querySelector('[name="title"]');
      var maybe = function () {
        if (ran || !titleIn.value.trim() || !(photoIn && photoIn.files && photoIn.files[0])) return;
        ran = true;
        run(true);
      };
      if (photoIn) photoIn.addEventListener('change', function () { setTimeout(maybe, 0); });
      if (titleIn) titleIn.addEventListener('change', maybe);
    }
  });

  /* ---------- "בפרסום": בלי מוצר, אין צורך במחיר */
  Array.prototype.forEach.call(document.querySelectorAll('[data-opt-product]'), function (cb) {
    var box = cb.closest('.m-opts');
    var sync = function () { if (cb.checked) box.removeAttribute('data-noprod'); else box.setAttribute('data-noprod', ''); };
    cb.addEventListener('change', sync);
    sync();
  });

  /* ---------- אפליקציה בטלפון: service worker קטן (בלי מטמון, רק הודעה כשאין אינטרנט) */
  var swUrl = document.body.getAttribute('data-sw');
  if (swUrl && 'serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', function () { navigator.serviceWorker.register(swUrl).catch(function () {}); });
  }

  /* ---------- "הורדת האפליקציה לטלפון": באנדרואיד חלון ההתקנה של הדפדפן, באייפון הסבר עם הסמלים */
  var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
  if (standalone) document.body.classList.add('is-app');
  var app = document.querySelector('[data-app]');
  if (app && !standalone) {
    var KEY = 'hakef-app-installed';
    var remember = function () { try { localStorage.setItem(KEY, '1'); } catch (e) { /* גלישה פרטית */ } };
    var installed = false;
    try { installed = localStorage.getItem(KEY) === '1'; } catch (e) { /* גלישה פרטית */ }
    var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var installBtn = app.querySelector('[data-app-install]');
    var askEvent = null;
    var show = function (name) {
      Array.prototype.forEach.call(app.querySelectorAll('[data-app-panel]'), function (p) {
        p.hidden = p.getAttribute('data-app-panel') !== name;
      });
      installBtn.setAttribute('aria-expanded', name === 'ios' || name === 'android' ? 'true' : 'false');
    };
    var done = function () {
      remember();
      installBtn.hidden = true;
      show('done');
    };
    // כבר הותקן מהדפדפן הזה: הכרטיס עובר לסוף העמוד, ולא תופס את הראש
    if (installed && app.parentNode) app.parentNode.appendChild(app);

    window.addEventListener('beforeinstallprompt', function (e) {
      if (!app.offsetParent) return;   // במחשב הכרטיס מוסתר: הדפדפן מציע התקנה בדרך שלו
      e.preventDefault();
      askEvent = e;
      if (!app.querySelector('[data-app-panel="android"]').hidden) show('');   // אפשר להתקין ישר מהכפתור
    });
    window.addEventListener('appinstalled', done);
    installBtn.addEventListener('click', function () {
      if (askEvent) {
        var ev = askEvent;
        askEvent = null;
        ev.prompt();
        if (ev.userChoice) ev.userChoice.then(function (r) { if (r && r.outcome === 'accepted') done(); }).catch(function () {});
        return;
      }
      var name = ios ? 'ios' : 'android';
      var panel = app.querySelector('[data-app-panel="' + name + '"]');
      if (!panel.hidden) { show(''); return; }
      show(name);
      if (panel.scrollIntoView) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    Array.prototype.forEach.call(app.querySelectorAll('[data-app-added]'), function (b) { b.addEventListener('click', done); });
  }

  /* ---------- יציאה מטופס עם שינויים שלא נשמרו */
  Array.prototype.forEach.call(document.querySelectorAll('[data-m-form]'), function (f) {
    f.addEventListener('input', function () { dirty = true; });
  });
  window.addEventListener('beforeunload', function (e) {
    if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; }
  });
})();
