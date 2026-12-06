# شخصيات فوتورياليستية حقيقية — نظام الزائرين المتقدم

## 📋 الملخص

استبدال **شخصيات بسيطة (Sam/Maya من MakeHuman)** بـ **4 شخصيات بشرية حقيقية الطابع** مع:
- ✅ نماذج photorealistic (وجوه وأجسام حقيقية الملمس)
- ✅ حركات متقدمة واقعية (جلوس، تأمل، إيماءات)
- ✅ تنوع عرقي واجتماعي
- ✅ أداء محسّن (< 5 MB لكل شخصية)

---

## 🎭 الشخصيات الأربع

| # | الاسم | النوع | الأصل | ملخص |
|----|------|------|------|------|
| 1 | **Marcus** | رجل | أوروبي | عمره 45-50، مظهر احترافي، بدلة عمل أو بولو |
| 2 | **Fatima** | امرأة | عربي/شمال أفريقي | عمرها 35-45، أنيقة، فستان رسمي أو عباءة |
| 3 | **Kwame** | رجل | أفريقي | عمره 25-35، نمط نابض بالحياة، قميص طباعة أو T-shirt |
| 4 | **Gabriela** | امرأة | لاتيني أمريكي | عمرها 28-38، دافئة وحيوية، فستان مرجاني أو جينز |

---

## 🎬 الحركات الجديدة

### 1️⃣ المشي (Walking)
```
الخصائص:
- خطوة طبيعية مع حركة الوركين المعاكسة
- تأرجح الذراعين المحاكي للحقيقة
- حركة رأس طفيفة (نظر نحو الأمام)
- سرعات متعددة (slow، normal، brisk)

الكود:
visitor.animator.update(dt, VisitorBehaviors.WALK);
```

### 2️⃣ الوقوف/الأنشطة الخاملة (Idle)
```
الخصائص:
- تنفس حقيقي (حركة صدر/بطن)
- نقل وزن من جانب لآخر
- حركات كتفين واسترخاء الذراعين
- نظرات عشوائية، رمش

الكود:
visitor.animator.update(dt, VisitorBehaviors.IDLE);
```

### 3️⃣ الجلوس (Sitting)
```
الخصائص:
- جلسة على مقعد (انحناء الوركين 75°)
- ظهر منحني قليلاً
- أذرع مرتاحة على الحضن
- تنفس مرئي مستمر

الكود:
visitor.animator.update(dt, VisitorBehaviors.SITTING, { seatHeight: 0.4 });
```

### 4️⃣ الفحص (Inspection)
#### أ) قريب (Close)
```
الخصائص:
- جسم منحنٍ قليلاً للأمام
- رأس يتحرك في أنماط منتظمة (scan)
- يد قريبة من الوجه (thinking pose)

الكود:
visitor.animator.update(dt, VisitorBehaviors.INSPECT_CLOSE, { gazePath: artwork });
```

#### ب) بعيد (Far)
```
الخصائص:
- وقفة منتصبة (viewing posture)
- إيماءات رأس عاملة
- نقل وزن طبيعي

الكود:
visitor.animator.update(dt, VisitorBehaviors.INSPECT_FAR, { gazePath: artwork });
```

### 5️⃣ التأمل (Contemplating)
```
الخصائص:
- يد على الذقن (تفكير)
- رأس مائل إلى الجانب
- نظرة بعيدة
- حركة بطيئة

الكود:
visitor.animator.update(dt, VisitorBehaviors.CONTEMPLATING);
```

### 6️⃣ الإيماءات (Gesturing)
```
الخصائص:
- حركات ذراع متزامنة
- حركة رأس تتابع الإيماءات
- كثافة قابلة للتخصيص (quiet إلى expressive)

الكود:
visitor.animator.update(dt, VisitorBehaviors.GESTURING, { intensity: 0.6 });
```

---

## 🔧 البنية التقنية

### ملفات الكود الجديدة

```
exhibitions/resources/js/ve03/
├── advanced-visitor-animations.js    # نظام الحركات
├── photorealistic-avatars.js         # إدارة النماذج
└── visitor-manager-v2.js             # التكامل
```

### التكامل مع النظام الموجود

```javascript
// في public-viewer.js
import { RealisticVisitorManager } from './visitor-manager-v2.js';
import { AvatarLibrary } from './photorealistic-avatars.js';

const avatarLibrary = new AvatarLibrary(gltfLoader);
const visitorManager = new RealisticVisitorManager(scene, avatarLibrary, {
  maxVisitors: 6,
  quality: 'medium',
});

// تحميل شخصيات
await avatarLibrary.loadAll(10000); // timeout 10s

// إضافة زائر
const visitor = await visitorManager.addVisitor({
  position: [0, 0, 0],
  route: hallRoute,
});

// محلقة التحديث
renderer.render(() => {
  visitorManager.update(deltaTime, context);
});
```

---

## 📦 حجم الملفات المتوقع

| الشخصية | الحجم الأولي | بعد الضغط | التوفير |
|--------|-----------|----------|--------|
| Marcus | 42 MB | 3.8 MB | 91% |
| Fatima | 38 MB | 3.6 MB | 91% |
| Kwame | 45 MB | 4.1 MB | 91% |
| Gabriela | 40 MB | 3.7 MB | 91% |
| **الإجمالي** | **165 MB** | **15.2 MB** | **91%** |

**ملاحظة**: بعد إضافتهم إلى الحزمة، قد يزيد حجم exhibitions الكلي بـ 15-20 MB فقط (الحزيبة الحالية ~11 MB).

---

## 🚀 الخطوات المطلوبة للتنفيذ

### 1. الحصول على النماذج (اليوم)
```bash
# خيار أ: Mixamo Adobe (موصى به)
# 1. اذهب إلى https://www.mixamo.com
# 2. سجل دخول بحساب Adobe (أو أنشئ واحداً مجاني)
# 3. ابحث عن 4 نماذج realistic مختلفة
# 4. حمّل كـ GLB (3D/FBX → GLB)
# 5. ضع في: D:\assets\avatars\raw\

# خيار ب: Sketchfab (CC0)
# 1. اذهب إلى https://sketchfab.com
# 2. ابحث عن: "realistic humanoid rigged"
# 3. اختر 4 نماذج مع ترخيص CC0
# 4. حمّل كـ GLB
# 5. ضع في: D:\assets\avatars\raw\
```

### 2. التحويل والضغط (Blender)
```bash
# تثبيت Blender 4.1+ (إن لم يكن مثبتاً)
# ثم تشغيل السكريبت:

cd D:\mod-current\exhibitions
blender --background --python scripts/convert-avatars.py -- \
  --input raw/marcus.glb \
  --output resources/private-assets/avatars/marcus.glb \
  --compress meshopt \
  --texture-format ktx2

# تكرار لـ 4 نماذج
```

### 3. تحديث الكود
```bash
# 1. تحديث public-viewer.js
#    - استبدال loadAvatars call
#    - استخدام 4 نماذج جديدة بدلاً من Sam/Maya

# 2. تفعيل AdvancedAnimator
#    - تحديث ambient-visitors.js

# 3. تحديث الإصدار
#    - exhibitions/module.json: 1.12.0 → 1.13.0
#    - exhibitions/CHANGELOG.md: إضافة entry جديد
```

### 4. البناء والاختبار
```bash
# بناء الحزمة
npm run build -- --config vite.ve03-public.config.js

# اختبار محلي
cd D:\mod-inspect\ve03-hall50\harness
node server.mjs
# افتح http://localhost:8099

# التحقق:
# ✓ 4 شخصيات حقيقية مرئية
# ✓ حركات سلسة (walk, idle, sit)
# ✓ أداء جيد (60 FPS، <300 MB RAM)
```

### 5. النشر
```bash
# 1. حزم الوحدة
npm run package

# 2. رفع إلى الإنتاج
# Plugins → Install → exhibitions-1.13.0.zip

# 3. دفع إلى GitHub
git add modules/exhibitions
git commit -m "feat(exhibitions): photorealistic avatars and advanced animations"
git push origin main
```

---

## 🎨 التخصيص

### تغيير سلوك الزائر
```javascript
visitor.profile.mood = 'contemplative'; // 'focused', 'contemplative', 'curious', 'relaxed'
visitor.profile.gestureFrequency = 0.8; // 0-1
visitor.profile.gazeIntensity = 0.9;    // 0-1
```

### تخصيص الملابس
```javascript
const visitor = await visitorManager.addVisitor({
  clothing: 'formal_dress_burgundy', // أو 'casual_abaya', etc.
});
```

### تعديل جدول السلوك
في `visitor-manager-v2.js`:
```javascript
const BEHAVIOR_SCHEDULE = [
  { state: VisitorBehaviors.WALK, minDuration: 2, maxDuration: 6 },
  { state: VisitorBehaviors.IDLE, minDuration: 1, maxDuration: 3 },
  // أضف/عدّل السلوكيات حسب الحاجة
];
```

---

## ⚙️ الأداء والتحسينات

### تقليل عدد الشخصيات على الأجهزة البطيئة
```javascript
const visitorManager = new RealisticVisitorManager(scene, avatarLibrary, {
  maxVisitors: 2, // من 6 إلى 2 على mobile
  quality: 'low', // low, medium, high
});
```

### تحميل الشخصيات بالتوازي
```javascript
const loadedCount = await avatarLibrary.loadAll(10000);
console.log(`Loaded ${loadedCount}/4 avatars`);
```

### المراقبة والتشخيص
```javascript
// في harness/server.mjs
"avatarDebug": {
  "meshes": 14,
  "skinned": 14,
  "maps": 8,
  "scale": 0.946,
  "y": 0,
  "screen": [1194, 110],
  "visible": true
}
```

---

## 📚 الموارد المرجعية

| المورد | الرابط |
|--------|--------|
| Mixamo | https://www.mixamo.com |
| Sketchfab | https://sketchfab.com |
| Three.js GLTFLoader | https://threejs.org/docs/#examples/en/loaders/GLTFLoader |
| Blender glTF Export | https://docs.blender.org/manual/en/latest/addons/import_export/scene_gltf.html |
| humanoid.bone standard | https://github.com/KhronosGroup/glTF/blob/main/specification/2.0/README.md |

---

## ✅ قائمة المراجعة

- [ ] تحميل 4 نماذج من Mixamo/Sketchfab
- [ ] تحويل إلى GLB باستخدام سكريبت Blender
- [ ] اختبار كل نموذج محلياً (Babylon Sandbox)
- [ ] دمج الملفات في `private-assets/avatars/`
- [ ] تحديث `public-viewer.js` و `ambient-visitors.js`
- [ ] بناء واختبار محلي (http://localhost:8099)
- [ ] التحقق من الأداء (FPS، استهلاك RAM)
- [ ] تحديث CHANGELOG.md و module.json
- [ ] حزم exhibitions-1.13.0.zip
- [ ] رفع إلى الإنتاج
- [ ] دفع إلى GitHub

---

## 🐛 استكشاف الأخطاء

### المشكلة: الشخصيات لا تظهر
```javascript
// تحقق من console
if (window.__ve03Errors) console.log(window.__ve03Errors);

// تحقق من طلبات الشبكة
// تأكد أن /assets/ve03/avatar/*.glb يُحمّل بنجاح
```

### المشكلة: الحركات بطيئة أو متوقفة
```javascript
// تحقق من عدد الشخصيات
console.log('Visitors:', visitorManager.visitors.length);

// تحقق من mixer updates
visitor.rig.mixer.update(dt);
```

### المشكلة: الذاكرة تزيد بسرعة
```javascript
// تقليل عدد الشخصيات
maxVisitors: 2,

// تقليل جودة الملمس
texture-format: 'png' // بدلاً من ktx2
```

---

## 📞 الدعم والتطوير المستقبلي

### المرحلة القادمة (v1.14.0)
- [ ] مشاركات صوتية محاكاة (footsteps، breathing)
- [ ] تفاعلات متعددة الزائرين (محادثات بدون صوت)
- [ ] صور جماعية (groups around artwork)

### أفكار التطوير
- دعم ملابس ديناميكية (fabric simulation)
- محاكاة ظلال وإضاءة ديناميكية
- نظام عواطف متقدم (facial expressions morphs)

---

**آخر تحديث**: ديسمبر 2026
**الإصدار**: 1.13.0 (مخطط)
