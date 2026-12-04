# دليل الرفع على الاستضافة المشتركة — ClickUp Core (Shared Hosting Ready)

المشروع مصمّم ليعمل بنسبة **100% على الاستضافة المشتركة** (Hostinger / cPanel / Plesk) **بدون أي عمليات خلفية (Zero Daemons)** — لا يحتاج `reverb:start` ولا `queue:work` ولا WebSockets ولا Supervisor.

---

## 1. متطلبات السيرفر (PHP & Extensions)
* **PHP:** `8.2` أو `8.3` أو `8.4`
* **MySQL:** `8.0+` / `8.4` أو **MariaDB `10.4+`** (`utf8mb4_unicode_ci`)
* **إضافات PHP المطلوبة:**
  `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, **`zip`**, **`gd`** *(إضافتا `zip` و`gd` ضروريتان لتصدير واستيراد ملفات Excel عبر `PhpSpreadsheet`)*.

---

## 2. الطريقة الأسرع: الرفع بملف ZIP الجاهز (بدون Node.js على السيرفر)
لتوليد نسخة إنتاج نظيفة (تتضمن `public/build` المبنية و`vendor/` بدون حزم التطوير، وخالية من `node_modules` و`.git` و`.env` والملفات المؤقتة):
```powershell
powershell -ExecutionPolicy Bypass -File deploy\build-release-zip.ps1
```
سينتج ملف: `deploy/clickup-core-release.zip`.

### خطوات الرفع على الاستضافة (Hostinger / cPanel):
1. **توجيه الدومين (الأفضل والأكثر أماناً):**
   * ارفع وفك الضغط عن `clickup-core-release.zip` في مجلد التطبيق (مثلاً `domains/your-domain.com/` أو فوق `public_html`).
   * وجّه **Document Root** للدومين إلى مجلد **`public/`**.
   * *(إن لم تسمح استضافتك بتغيير Document Root واضطررت للرفع داخل `public_html/` مباشرةً: انسخ الملف `deploy/shared-hosting-root.htaccess` إلى `public_html/.htaccess`)*
2. **إنشاء ملف `.env`:**
   * انسخ `.env.production.example` إلى `.env` وعدّل بيانات قاعدة البيانات (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) والدومين (`APP_URL=https://your-domain.com`) والبريد (`MAIL_*`).
3. **ضبط الصلاحيات:**
   * تأكد أن مجلدي `storage/` و`bootstrap/cache/` قابلان للكتابة (`chmod -R 775 storage bootstrap/cache`).
4. **تشغيل أوامر التهيئة عبر SSH (أو Terminal في cPanel):**
   ```bash
   php artisan key:generate --force
   php artisan migrate --force
   php artisan optimize
   php artisan event:cache
   ```
   * *(اختياري — إن أردت استيراد بيانات `beet_db` من ملف JSON بعد إنشاء أول مساحة عمل):*
     ارفع `u260370518_beet_db.json` إلى جذر المشروع ثم نفّذ:
     ```bash
     php artisan db:seed --class=BeetDbJsonSeeder
     ```
     ثم احذف `u260370518_beet_db.json` من السيرفر بعد انتهاء الاستيراد.

---

## 3. الطريقة البديلة: الرفع عبر Git + SSH
```bash
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build   # أو ارفع مجلد public/build جاهزاً إن لم يتوفر Node.js
php artisan migrate --force
php artisan optimize
php artisan event:cache
```

---

## 4. فحص ما بعد الرفع (Post-Deploy Smoke Check)
1. افتح `https://your-domain.com/up` ← يجب أن يعرض استجابة خضراء `200 OK`.
2. افتح `https://your-domain.com/login` ← تحقق من عدم ظهور أي بيانات تجريبية، وأن التحميل يتم عبر HTTPS دون أخطاء في Console.
3. جرّب إنشاء حساب ومساحة عمل جديدة (`/register`)، ثم تأكد من:
   * تحميل طرق العرض الأربع (`List / Board / Calendar / Gantt`).
   * رفع مرفق واختبار **Proofing Lightbox**.
   * فتح `/tools` وتصدير ملف Excel للتأكد من تفعيل إضافتي `zip` و`gd`.
   * فتح `/workspace/activity` للتأكد من عمل التسجيل غير الحاجز (`defer()`).
