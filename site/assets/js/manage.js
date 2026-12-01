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

  /* ---------- יציאה מטופס עם שינויים שלא נשמרו */
  Array.prototype.forEach.call(document.querySelectorAll('[data-m-form]'), function (f) {
    f.addEventListener('input', function () { dirty = true; });
  });
  window.addEventListener('beforeunload', function (e) {
    if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; }
  });
})();
