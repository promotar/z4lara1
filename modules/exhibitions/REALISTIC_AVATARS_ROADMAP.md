# خريطة طريق: شخصيات فوتورياليستية حقيقية (v1.13.0)

## الهدف
استبدال شخصيات Sam و Maya (نصف-واقعية من MakeHuman) بـ **4 شخصيات بشرية حقيقية الطابع** مع حركات متقدمة واقعية.

---

## المواصفات الفنية

### الشخصيات (4 نماذج متنوعة)
| الرقم | الاسم | النوع | الأصل | العمر | الملابس |
|------|------|------|------|------|--------|
| 1 | Marcus | رجل | أوروبي | 45-50 | بدلة عمل / بولو كاجوال |
| 2 | Fatima | امرأة | عربي/شمال أفريقي | 35-45 | فستان رسمي / عباءة كاجوال |
| 3 | Kwame | رجل | أفريقي | 25-35 | قميص طباعة تقليدية / T-shirt |
| 4 | Gabriela | امرأة | لاتيني أمريكي | 28-38 | فستان مرجاني / جينز كاجوال |

### المتطلبات التقنية
- **صيغة**: GLB (ثنائي مضغوط)
- **الهيكل العظمي**: humanoid قياسي (Mixamo-compatible)
- **الحد الأقصى للملف**: 5 MB لكل شخصية بعد الضغط
- **الحركات**: idle، walk (slow/fast)، sit، gesture
- **الملمس**: sRGB للجلد والملابس، linear لـ normals
- **الرأس**: وجه مفصل (عيون قابلة للحركة، ملامح واضحة)

---

## مصادر النماذج المقترحة

### أ) Mixamo Adobe (مجاني - الموصى به)
**الموقع**: https://www.mixamo.com
**المميزات**:
- نماذج realistic 100% مجاني مع حساب Adobe
- حركات متعددة مدمجة (40+ animation)
- auto-rigging محسّن
- تحميل مباشر GLB

**الخطوات**:
1. تسجيل دخول بحساب Adobe (أو إنشاء حساب مجاني)
2. البحث عن: "realistic character" أو "photorealistic"
3. اختيار 4 نماذج مختلفة عرقياً
4. تحميل كـ GLB

**الخيارات المتاحة** (نموذجي):
- Liam (رجل أوروبي، متوسط العمر)
- Sophie (امرأة أوروبية، شاب)
- Nina (امرأة آسيوية)
- Marcus (رجل أفريقي)

### ب) Sketchfab (CC0 - بديل مجاني)
**الموقع**: https://sketchfab.com
**البحث**:
```
filter: Rigged, Realistic, Humanoid, Downloadable
license: CC0 OR CC-BY
```

**أمثلة موصى بها** (تاريخياً):
- "Realistic Man" (CC0)
- "Business Woman" (CC0)
- أي نماذج realistic مع هيكل humanoid واضح

### ج) TurboSquid (تجاري - إذا لزم الأمر)
**التكلفة**: $5-20 لكل نموذج
**البحث**: "realistic character," "photogrammetry person"

---

## خطة التنفيذ

### المرحلة 1: الحصول على النماذج (اليوم)
```bash
# 1. تحميل من Mixamo
# - الذهاب إلى https://www.mixamo.com
# - اختيار 4 نماذج realistic
# - تحميل كـ GLB (3D/FBX)
# - حفظ في: D:\assets\avatars\raw\

# 2. إذا استخدمنا Sketchfab (بديل)
# - البحث والتحميل يدوياً كـ GLB
# - حفظ في: D:\assets\avatars\raw\
```

### المرحلة 2: التحويل والتحسين (Blender)
```bash
# 2.1. تثبيت Blender CLI والإضافات
# - Blender 4.1+
# - glTF-Blender-IO
# - meshopt، draco

# 2.2. سكريبت تحويل (convert-avatars.py)
blender --background \
  --python convert-avatars.py \
  -- \
  --input raw/marcus.glb \
  --output marcus.glb \
  --compress meshopt \
  --texture-format ktx2
```

**الخطوات المدرجة في السكريبت**:
1. استيراد GLB
2. إزالة شبكات غير ضرورية
3. إعادة وزن الهيكل العظمي (optimization)
4. ضغط الهندسة (meshopt)
5. تحويل الملمس (KTX2/BasisU)
6. تصدير GLB نظيف

### المرحلة 3: التحسينات في الكود

#### أ) تحديث `ambient-visitors.js`
```javascript
// دعم نوعين من الشخصيات
const USE_REALISTIC_AVATARS = true; // toggle
const AVATAR_POOL = ['marcus', 'fatima', 'kwame', 'gabriela'];

// اختيار avatar عشوائي لكل زائر
const selectedAvatar = AVATAR_POOL[index % AVATAR_POOL.length];
```

#### ب) تحديث `public-viewer.js`
```javascript
// تحميل الشخصيات الحقيقية بدلاً من Sam/Maya
const avatarUrls = [
  '/assets/ve03/avatar/marcus.glb',
  '/assets/ve03/avatar/fatima.glb',
  '/assets/ve03/avatar/kwame.glb',
  '/assets/ve03/avatar/gabriela.glb',
];

await this.visitors.loadAvatars(avatarUrls, 15000); // 15s timeout
```

#### ج) تفعيل الحركات المتقدمة
```javascript
// استخدام AdvancedAnimator بدلاً من الحركات الأساسية
this.visitors.enableAdvancedAnimations(true);

// حركات جديدة
- Sitting on benches (رصد مقاعد في hall.json)
- Contemplating (يد على الذقن)
- Gesturing (حركات يد)
- Detailed head tracking
```

### المرحلة 4: الاختبار والنشر

#### اختبار محلي
```bash
# 1. بناء الحزمة
npm run build -- --config vite.ve03-public.config.js

# 2. تشغيل اختبار الصالة
cd D:\mod-inspect\ve03-hall50\harness
node server.mjs

# 3. فتح http://localhost:8099
# - تحقق من تحميل 4 شخصيات حقيقية
# - تحقق من الحركات (جلوس، إيماءات، أعمال رأس)
# - قيس الأداء (FPS، استهلاك الذاكرة)
```

#### النشر
```bash
# 1. تحديث رقم الإصدار
# exhibitions/module.json: 1.12.0 → 1.13.0

# 2. تحديث CHANGELOG.md
# - إضافة 4 شخصيات جديدة
# - توثيق الحركات الجديدة
# - ذكر الترخيص (Adobe/Sketchfab)

# 3. حزم الوحدة
npm run package

# 4. رفع إلى الإنتاج
# Plugins → Install → exhibitions-1.13.0.zip

# 5. الدفع إلى GitHub
git push origin main
```

---

## ملفات جديدة

| الملف | الغرض |
|------|------|
| `advanced-visitor-animations.js` | نظام الحركات المتقدمة |
| `photorealistic-avatars.js` | إدارة وتحميل النماذج |
| `visitor-manager-v2.js` | دمج الشخصيات بالنظام |
| `convert-avatars.py` | سكريبت Blender للتحويل |

---

## خصائص الحركات الجديدة

### 1. المشي (Walking)
- خطوة طبيعية مع حركة الوركين
- تأرجح الذراعين المعاكس
- حركة الرأس الطفيفة (نظر للأمام)

### 2. الوقوف (Idle)
- التنفس (حركة صدر طفيفة)
- نقل الوزن من جانب لآخر
- حركات الكتفين والذراعين الاسترخائية
- نظرات عشوائية حول الصالة

### 3. الجلوس (Sitting)
- جلسة على مقعد (انحناء الوركين 75°)
- الظهر منحني قليلاً للأمام
- الأذرع مرتاحة على الحضن
- التنفس مرئي

### 4. الفحص (Inspection)
- **قريب**: نسخ الرأس في أنماط منتظمة، يد قريبة من الوجه
- **بعيد**: إيماءات الرأس الكاملة، الجسم مشغول بالنظر

### 5. التأمل (Contemplating)
- يد على الذقن (تفكير)
- إمالة الرأس نحو الجانب
- نظرة بعيدة (نحو الفن)

### 6. الإيماءات (Gesturing)
- حركات الذراع المتزامنة
- حركة الرأس مع الإيماءات
- كثافة قابلة للتخصيص (quiet إلى expressive)

---

## الحدود والتحسينات المستقبلية

### حالياً غير مدعوم
- محادثات بين الزائرين (لا صوت)
- تفاعلات اللاعب (يقترب الزائر منك)
- أعمال معقدة (التقاط الصور، قراءة الكتب)

### مخطط للمستقبل
- صور جماعية (يقف مجموعة حول فن واحد)
- وسائل سمعية (أصوات الخطوات، أنفاس)
- محاكاة بيئة (ظلال، انعكاسات ديناميكية)

---

## الملاحظات الأمنية والترخيص

### Adobe Mixamo
- **الترخيص**: Adobe Standard License (للاستخدام التجاري مقبول)
- **الشرط**: الإشارة إلى Adobe في الموقع اختياري (موصى به)

### Sketchfab (إن استُخدمت)
- **الترخيص**: CC0 بلا شروط أو CC-BY (نسب فقط)
- **التوثيق**: وضع رابط ترخيص في `LICENSE.txt`

---

## الموارد المرجعية

| المورد | الرابط |
|--------|--------|
| Mixamo | https://www.mixamo.com |
| Sketchfab | https://sketchfab.com |
| Three.js GLTFLoader | https://threejs.org/docs/#examples/en/loaders/GLTFLoader |
| Blender glTF | https://docs.blender.org/manual/en/latest/addons/import_export/scene_gltf.html |

---

## الحالة الحالية

- ✅ ملفات JavaScript المتقدمة كتبت وجاهزة
- ⏳ نماذج فوتورياليستية: قيد البحث
- ⏳ سكريبت Blender: قيد الكتابة
- ⏳ الاختبار المحلي: قيد الانتظار
- ⏳ النشر: بعد تأكيد النماذج

**الموعد المتوقع**: أسبوع (بعد توفر النماذج)
