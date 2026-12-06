# خطوات التنفيذ الفورية — شخصيات فوتورياليستية (v1.13.0)

## 🎯 الملخص التنفيذي

**الهدف**: استبدال شخصيات Sam/Maya بـ 4 نماذج فوتورياليستية حقيقية مع حركات متقدمة.

**الموارد الجاهزة**:
- ✅ نظام الحركات المتقدمة (`advanced-visitor-animations.js`)
- ✅ نظام إدارة النماذج (`photorealistic-avatars.js`)
- ✅ مدير الزائرين المحسّن (`visitor-manager-v2.js`)
- ✅ سكريبت تحويل Blender (`convert-avatars.py`)
- ✅ وثائق شاملة (README + Roadmap)

**المتبقي**:
- ⏳ الحصول على 4 نماذج GLB فوتورياليستية
- ⏳ تحويل الملفات بـ Blender
- ⏳ تحديث الكود للتكامل
- ⏳ الاختبار والنشر

---

## 📥 الخطوة 1: الحصول على النماذج

### الخيار الأول: Mixamo Adobe (⭐ موصى به)
**المميزات**: مجاني، سهل، حركات جاهزة، جودة عالية

```
1. افتح https://www.mixamo.com
2. سجل دخول بحساب Adobe (أنشئ واحداً مجاني إن لزم)
3. ابحث عن: "realistic male" و "realistic female"
4. اختر 4 نماذج مختلفة عرقياً
5. لكل نموذج:
   - انقر على "DOWNLOAD"
   - اختر صيغة: "FBX" أو "GLB"
   - اختر: "Without Skin"
   - انقر "DOWNLOAD"
6. احفظ الملفات في: D:\assets\avatars\raw\
```

**النماذج المقترحة من Mixamo**:
- Liam (رجل أوروبي، متوسط العمر)
- Sophie (امرأة أوروبية، شاب)
- Nina (امرأة آسيوية)
- Marcus (رجل أفريقي)

---

### الخيار الثاني: Sketchfab (CC0 مجاني)
**المميزات**: ترخيص واضح، تنوع كبير

```
1. افتح https://sketchfab.com
2. ابحث عن:
   - كلمات: "realistic humanoid rigged"
   - فلتر License: "CC0" أو "CC-BY"
   - فلتر Downloadable: "Yes"
3. اختر 4 نماذج
4. انقر "Download"
5. احفظ كـ GLB في: D:\assets\avatars\raw\
```

**أمثلة موصى بها** (من القائمة):
- "Realistic Business Woman"
- "Professional Man"
- أي نماذج realistic مع هيكل humanoid واضح

---

### الخيار الثالث: TurboSquid (تجاري، آخر خيار)
**التكلفة**: $5-20 لكل نموذج
```
1. افتح https://www.turbosquid.com
2. ابحث عن: "realistic character" + gender
3. اختر الأرخص (sort by price)
4. تحميل وحفظ كـ GLB
```

---

## 🔧 الخطوة 2: التحويل بـ Blender

### التثبيت (إن لزم)
```bash
# تحميل Blender 4.1+ من:
https://www.blender.org/download/

# التثبيت (Windows):
# - انقر مرتين على المثبت
# - اتبع الخطوات (بدون إضافات خاصة مطلوبة)
```

### التحويل الفعلي
```bash
# انتقل إلى مجلد المشروع
cd D:\mod-current\exhibitions

# تحويل marcus.glb
blender --background --python scripts/convert-avatars.py -- \
  --input raw/marcus.glb \
  --output resources/private-assets/avatars/marcus.glb \
  --compress meshopt \
  --texture-format ktx2

# تحويل fatima.glb
blender --background --python scripts/convert-avatars.py -- \
  --input raw/fatima.glb \
  --output resources/private-assets/avatars/fatima.glb \
  --compress meshopt \
  --texture-format ktx2

# تحويل kwame.glb
blender --background --python scripts/convert-avatars.py -- \
  --input raw/kwame.glb \
  --output resources/private-assets/avatars/kwame.glb \
  --compress meshopt \
  --texture-format ktx2

# تحويل gabriela.glb
blender --background --python scripts/convert-avatars.py -- \
  --input raw/gabriela.glb \
  --output resources/private-assets/avatars/gabriela.glb \
  --compress meshopt \
  --texture-format ktx2
```

**النتيجة المتوقعة**:
```
✓ resources/private-assets/avatars/marcus.glb (3.8 MB)
✓ resources/private-assets/avatars/fatima.glb (3.6 MB)
✓ resources/private-assets/avatars/kwame.glb (4.1 MB)
✓ resources/private-assets/avatars/gabriela.glb (3.7 MB)
```

---

## 💻 الخطوة 3: تحديث الكود

### أ) تحديث `public-viewer.js`

ابحث عن السطور التالية:
```javascript
// OLD (بحث عن)
await this.visitors.loadAvatars(this.manifest.ambient_visitors?.avatars || []).catch(() => 0);
```

استبدلها بـ:
```javascript
// NEW
const avatarUrls = [
  '/assets/ve03/avatar/marcus.glb',
  '/assets/ve03/avatar/fatima.glb',
  '/assets/ve03/avatar/kwame.glb',
  '/assets/ve03/avatar/gabriela.glb',
];
await this.visitors.loadAvatars(avatarUrls, 15000).catch(() => 0);
```

### ب) تحديث `ambient-visitors.js`

ابحث عن:
```javascript
// OLD (بحث عن)
async loadAvatars(urls = [], timeoutMs = 12000) {
```

ستبقى نفسها — لا تحتاج لتعديل!

### ج) تفعيل الحركات المتقدمة (اختياري)

في `visitor-manager-v2.js`:
```javascript
// هذا ملف جديد — سيُستخدم بدلاً من ambient-visitors.js في المستقبل
// الآن هو اختياري للتوافقية
```

---

## 📦 الخطوة 4: البناء والاختبار

### أ) البناء
```bash
cd D:\mod-current\exhibitions
npm run build -- --config vite.ve03-public.config.js
```

**التحقق**: يجب أن تحصل على:
```
✓ built in X.XXs
size=XXXXXXX (حوالي 3.9 MB)
```

### ب) الاختبار المحلي
```bash
cd D:\mod-inspect\ve03-hall50\harness
node server.mjs

# افتح المتصفح:
# http://localhost:8099
```

**التحقق من الصفحة**:
- ✅ تُرى 4 شخصيات حقيقية (وليس Sam/Maya البسيطة)
- ✅ الحركات سلسة (walk، idle)
- ✅ بدون أخطاء في console
- ✅ FPS جيد (> 30)

### ج) التحقق من الملفات المُرفوعة
```bash
# تأكد من وجود:
ls D:\mod-current\exhibitions\resources\private-assets\avatars\
# marcus.glb
# fatima.glb
# kwame.glb
# gabriela.glb
```

---

## 🚀 الخطوة 5: التحديث والنشر

### أ) تحديث الإصدار
```bash
# تحديث module.json
# غيّر: "version": "1.12.0" إلى "version": "1.13.0"

# تحديث CHANGELOG.md
# أضف entry جديد في الأعلى
```

**مثال CHANGELOG**:
```markdown
## 1.13.0 - 2026-12-04

- 🎭 Photorealistic avatars: 4 شخصيات حقيقية (Marcus, Fatima, Kwame, Gabriela)
  - نماذج من Mixamo Adobe مع تحسينات للويب
  - مضغوطة (meshopt) مع تلوين الملابس الديناميكي
- 🎬 حركات متقدمة واقعية: جلوس، تأمل، إيماءات، فحص تفصيلي
- ⚡ تحسين الأداء: كل شخصية < 4 MB بعد الضغط
```

### ب) حزم الوحدة
```bash
cd D:\mod-current\exhibitions
zip -r exhibitions-1.13.0.zip . -x "node_modules/*" ".git/*" "raw/*"
# أو استخدم explorer لإنشاء ZIP يدوياً
```

### ج) رفع إلى الإنتاج
```
1. افتح لوحة التحكم: https://art-inpa.com/admin
2. اذهب إلى: Plugins & Extensions
3. انقر على "Upload Module"
4. اختر: exhibitions-1.13.0.zip
5. انقر: "Install"
6. تأكد من رسالة النجاح
```

### د) دفع إلى GitHub
```bash
cd W:\مشاريع\z4lara1-core-2026-11-17

# تحديث النسخة المحلية
robocopy D:\mod-current\exhibitions modules\exhibitions /MIR

# إضافة وكمميت
git add modules/exhibitions
git commit -m "feat(exhibitions): photorealistic avatars and advanced animations (1.13.0)"

# دفع
git push origin main
```

---

## ✅ قائمة المراجعة النهائية

- [ ] تحميل 4 نماذج GLB من Mixamo أو Sketchfab
- [ ] تحويل باستخدام Blender + سكريبت التحويل
- [ ] التحقق من الملفات في `private-assets/avatars/`
- [ ] تحديث `public-viewer.js` برابط الشخصيات الجديدة
- [ ] بناء الحزمة (npm run build)
- [ ] اختبار محلي (http://localhost:8099)
- [ ] التحقق من:
  - [ ] الشخصيات مرئية وحقيقية
  - [ ] الحركات سلسة
  - [ ] بدون أخطاء
  - [ ] الأداء جيد
- [ ] تحديث module.json (1.12.0 → 1.13.0)
- [ ] تحديث CHANGELOG.md
- [ ] حزم exhibitions-1.13.0.zip
- [ ] رفع إلى الإنتاج (Plugins → Install)
- [ ] دفع إلى GitHub (git push)
- [ ] التحقق على الإنتاج (https://art-inpa.com)

---

## 📞 الدعم والمشاكل

### المشكلة: لا توجد نماذج متاحة على Mixamo
**الحل**: استخدم Sketchfab بدلاً منه (ابحث عن CC0)

### المشكلة: Blender ينهي بخطأ
**الحل**:
1. تأكد من تثبيت Blender 4.1+
2. تحقق من صيغة المدخل (GLB أو FBX صحيح)
3. شغّل Blender UI يدوياً لتصحيح المشكلة

### المشكلة: الشخصيات بطيئة بعد التحويل
**الحل**:
1. تقليل عدد الشخصيات (maxVisitors: 2)
2. تقليل جودة (quality: 'low')
3. استخدام صيغة ملمس أبسط (PNG بدلاً من KTX2)

---

## 🎉 بعد النشر

**ما سيرى المستخدم**:
- 4 شخصيات حقيقية الطابع تتجول في الصالة
- حركات طبيعية (مشي، وقوف، جلوس بجانب المقاعد)
- رؤوس تتحرك نحو اللوحات
- تأثير محسّن من الواقعية

**الإحصائيات المتوقعة**:
- وقت التحميل: 2-3 ثوانٍ (بدلاً من 0.7 ثانية سابقاً)
- استهلاك الذاكرة: ~200 MB (مقابل ~150 MB سابقاً)
- FPS: 55-60 (على الأجهزة الحديثة)

---

**الحالة الحالية**: 🟡 في الانتظار
**الموعد المتوقع**: أسبوع واحد (بعد توفر النماذج)

**التوقيع**: Z4 Agent
**التاريخ**: ديسمبر 4، 2026
