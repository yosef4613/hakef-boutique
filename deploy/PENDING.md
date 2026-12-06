# מחכה להעלאה לאתר החי

נוצר ב־6.12.2026. החיבור ל־Hostinger פג באמצע העבודה, ולכן השינויים האלה נבדקו מקומית ונשמרו במאגר, אבל עוד לא הועלו. אחרי ההעלאה מוחקים את הקובץ הזה.

## מה מעלים

| קובץ במאגר | לאן ב־public_html |
|---|---|
| `wp/mu-plugins/hakef-wa-notify.php` (חדש) | `wp-content/mu-plugins/hakef-wa-notify.php` |
| `wp/mu-plugins/hakef-request.php` | `wp-content/mu-plugins/hakef-request.php` |
| `wp/mu-plugins/hakef-manage.php` | `wp-content/mu-plugins/hakef-manage.php` |
| `dist/privacy-policy-1/index.html` | `privacy-policy-1/index.html` |
| `dist/privacy-policy-1/index.md` | `privacy-policy-1/index.md` |

`dist/` נבנה ב־`python3 build/build.py --production --out dist`.

## הסדר

1. הרשאת העלאה זמנית: `hosting_files_generate-upload-url` (משתמש u993990706, דומיין hakef.com) לקובץ JSON מחוץ למאגר.
2. השוואה של הקבצים באתר החי לגרסה שלפני השינוי (הקומיט `3892d48`), עם `deploy/tools/cmp_live.py`. אם משהו שונה, מישהו אחר שינה אותו: עוצרים ובודקים.
3. העלאה עם `deploy/tools/upload.py`, בסדר של הטבלה (קודם התוסף החדש).
4. `hosting_cache_clear`, ואז `node deploy/tools/verify_live.js`, ובדיקה שאזור הניהול (`/ניהול/?tab=orders`) עולה.
5. שולחים את טיוטת המייל לרחלי ולאלחנן ב־Gmail של יוסף יהודה: "וואטסאפ מהאתר על כל הזמנה חדשה: הוראות חיבור (בעיקר לאלחנן)".
6. מוחקים את הקובץ הזה, ושומרים בקומיט.
