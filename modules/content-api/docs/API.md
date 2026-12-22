# Content API — Reference & Best Practices

القاعدة: `{BASE_URL}/api/v1/content` — استبدل `BASE_URL` برابط موقعك الديناميكي من إعدادات الموقع (لا يوجد دومين أو بورت ثابت داخل البلجن).  
المصادقة: `Authorization: Bearer <token>` (أو `X-API-Key: <token>` للتوافق؛ يفضّل Bearer)  
الصيغة: `application/json` للطلبات العادية، و`multipart/form-data` عند رفع الملفات.

> الـ API **متوقف افتراضياً**. فعّله من: **لوحة الإدارة → System → Content API**، ثم أنشئ رمز وصول (يظهر مرة واحدة فقط). كل طلب يتطلب رمزاً صالحاً وصلاحية Scope مناسبة.

## 1. الاستجابة والأخطاء

النجاح:

```json
{
  "data": {},
  "meta": {
    "request_id": "01....",
    "api_version": "1.0.0"
  }
}
```

الخطأ:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The submitted data is invalid.",
    "details": {}
  },
  "meta": { "request_id": "01...." }
}
```

رموز الحالة الشائعة: `200`, `201`, `401` رمز مفقود/غير صالح, `403` صلاحية ناقصة أو مورد موقوف, `404`, `409` تعارض إصدار/تعارض فريد, `413` حجم كبير, `415` نوع ملف ممنوع, `422` تحقق/بيانات غير صالحة, `429` تجاوز حد الطلبات, `503` الـ API متوقف.

ترويسات مفيدة: `X-Request-Id`، `X-RateLimit-Limit`، `X-RateLimit-Remaining`، وعند 429 `Retry-After`.

## 2. الصلاحيات (Scopes)

- `posts:read` قراءة وتصدير المقالات.
- `posts:write` إنشاء/تعديل/حذف/استعادة المقالات.
- `posts:media` رفع/حذف وسائط المقالات.
- `products:read` قراءة وتصدير المنتجات.
- `products:write` إنشاء/تعديل/أرشفة/استعادة المنتجات.
- `products:media` رفع/حذف صور المنتجات.
- `categories:read` قراءة التصنيفات.
- `categories:write` إنشاء/تعديل/أرشفة/استعادة التصنيفات.
- `brands:read` قراءة البراندات.
- `brands:write` إنشاء/تعديل/أرشفة/استعادة البراندات.
- `*` كل الصلاحيات الحالية والمستقبلية.

## 3. اكتشاف الـ API والمواصفة

### `GET /`
يعيد معلومات الـ API والموارد المفعلة ونقاط النهاية والحدود وصلاحيات الرمز الحالي. يتطلب أي رمز صالح.

### `GET /openapi.json`
يعيد مواصفة OpenAPI 3.0 كاملة. يتطلب أي رمز صالح.

## 4. المقالات (Posts)

### `GET /posts`
قائمة المقالات.

محددات الاستعلام:
`status` (`draft|published|scheduled|private`), `visibility` (`public|private|password`), `category_id`, `tag`, `search`, `include_trashed=1`, `trashed_only=1`, `per_page` (1–100، افتراضي 20), `page`, `sort` (`id|created_at|updated_at|published_at|title`), `order` (`asc|desc`).

### `POST /posts`
إنشاء مقال. يقبل JSON أو multipart (لأجل الحقول والوسائط عند الحاجة).

الحقول الأساسية:
- `title` (مطلوب)، `slug` (اختياري؛ يُولد تلقائياً إن لم يُرسل؛ يدعم العربية).
- `excerpt`, `content` (HTML يُنقّى خادمياً).
- `status` (`draft` افتراضي، `published`, `scheduled`, `private`), `visibility`, `password` (عند `visibility=password`).
- `published_at`, `scheduled_at` (ISO 8601).
- `category_id`, `category_ids[]`, `tags` (نص مفصول بفواصل أو مصفوفة).
- `featured_image_id` (من `blog_media`)، `featured_image` (مسار `/storage/...` أو رابط https)، `featured_image_alt`.
- `template` (افتراضي `default`).
- `seo_title`, `seo_description`, `focus_keyword`, `canonical_url`, `robots_index`, `robots_follow`, `schema_type` (`BlogPosting|Article|NewsArticle`).
- `author_id` (اختياري).
- `translations` كائن: `{ "en": { "title": "...", "slug": "...", "excerpt": "...", "content": "...", "seo_title": "...", "seo_description": "...", "focus_keyword": "...", "canonical_url": "..." } }`. الحقول الأساسية أعلاه باللغة الافتراضية للموقع، والترجمات للغات الأخرى المتاحة في المنصة.

مثال:

```bash
curl -X POST "$BASE_URL/api/v1/content/posts" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "title": "مقال جديد",
    "slug": "new-article",
    "excerpt": "ملخص قصير",
    "content": "<p>نص المقال</p>",
    "status": "draft",
    "category_id": 1,
    "tags": ["ديكور", "تصميم"],
    "seo_title": "عنوان SEO",
    "seo_description": "وصف SEO"
  }'
```

### `GET /posts/{id}`
عرض مقال. `{id}` هو رقم المقال أو الـ slug الأساسي. يشمل `translations` والوسائط والتصنيفات والوسوم وSEO.

### `PATCH /posts/{id}` (أو `PUT`)
تعديل جزئي. الحقول المرسلة فقط تُحدّث. الحقول المشتركة (الحالة، التصنيف، الوسوم، الصورة البارزة، robots) تُحدّث المقال؛ حقول المحتوى (title, slug, excerpt, content, SEO) تُحدّث ترجمة اللغة المحددة عبر `locale` (افتراضياً لغة الموقع الافتراضية). لإضافة/تعديل ترجمات استخدم أيضاً `translations`.

### `DELETE /posts/{id}`
نقل المقال إلى سلة المحذوفات (Soft delete). مع `?force=1` (أو `{"force": true}`) حذف نهائي.

### `POST /posts/{id}/restore`
استعادة مقال من سلة المحذوفات.

### `GET /posts/export?format=json|csv`
تصدير المقالات مع نفس محددات القائمة (بدون ترقيم). `json` يبث JSON متدفقاً، و`csv` يبث CSV مع BOM.

### `POST /posts/{id}/media`
رفع وسائط للمقال (`multipart/form-data`):
- `file` (مطلوب): JPG/JPEG/PNG/GIF/WebP أو PDF أو TXT.
- `usage`: `library` (افتراضي) أو `featured` (يجب أن يكون صورة؛ يربطها كصورة بارزة).
- `alt_text`, `title`, `caption` (اختيارية).

```bash
curl -X POST "$BASE_URL/api/v1/content/posts/12/media" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F "file=@cover.webp" -F "usage=featured" -F "alt_text=صورة المقال"
```

### `DELETE /posts/{id}/media/{mediaId}`
حذف وسائط مقال (صورة/PDF/TXT) تم رفعها للمقال. يرفض الحذف إذا كانت الوسائط مستخدمة في مقال آخر. يُنظّف الملف من التخزين إن كان من مسار الـ API وغير مستخدم.

## 5. المنتجات (Products)

الـ API يتعامل مع منتجات الكتالوج العادية (`type=simple`) فقط؛ منتجات artworks/external غير مدعومة في v1. كل كتابة تستخدم خدمات المتجر الرسمية للحفاظ على الإصدارات والأسعار والمخزون.

### `GET /products`
محددات الاستعلام: `status` (`draft|published|archived`), `visibility` (`public|hidden`), `search`, `category` (public_id), `brand` (public_id), `sku`, `include_archived=1`, `per_page` (1–100)، `page`, `sort` (`id|created_at|updated_at|published_at|catalog_position`), `order`.

### `POST /products`
إنشاء منتج بسيط. الحقول:
- `name` (مطلوب)، `slug` (اختياري؛ تلقائي إن لم يُرسل)، `locale` (لغة المنتج الافتراضية؛ افتراضياً لغة الموقع).
- `sku` (مطلوب، فريد)، `internal_code` (اختياري فريد).
- `short_description` (نص)، `description` (HTML يُنقّى).
- `visibility` (`public` افتراضي أو `hidden`), `featured` (boolean), `artist_name`.
- `brand` (public_id لبراند نشط)، `tags` (نص/مصفوفة حتى 30).
- `categories` (مصفوفة public_id)، `primary_category` (public_id).
- `regular_price` (رقم عشري حتى 3 خانات، مثال `"0.000"` أو `"12.500"`)، `sale_price`, `sale_starts_at`, `sale_ends_at`.
- `stock_status` (`in_stock|out_of_stock`), `stock_quantity` (عدد صحيح ≥0)، `allow_backorder` (boolean).
- `shipping_policy_mode` (`inherit|custom`), `shipping_policy`, `return_policy_mode`, `return_policy`.
- `published_at`، `publish` (boolean؛ للنشر المباشر يتطلب `regular_price` وSKU).
- `meta_title`, `meta_description`.
- `translations`: `{ "en": { "name": "...", "slug": "...", "short_description": "...", "description": "...", "meta_title": "...", "meta_description": "..." } }`.
- ملفات اختيارية: `main_image` (JPG/JPEG/PNG/WebP)، و`gallery[]` (حتى 8 صور).

```bash
curl -X POST "$BASE_URL/api/v1/content/products" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "منتج تجريبي",
    "slug": "test-product",
    "sku": "API-TEST-001",
    "short_description": "وصف قصير",
    "description": "<p>تفاصيل المنتج</p>",
    "visibility": "public",
    "regular_price": "0.000",
    "stock_status": "in_stock",
    "publish": false
  }'
```

### `GET /products/{id}`
عرض منتج بواسطة `public_id` (أو الرقم الداخلي أو الـ slug). يعيد الترجمات، المتغيرات، الأسعار، المخزون، التصنيفات، البراند، الوسائط، SEO، والإصدار `version`.

### `PATCH /products/{id}` (أو `PUT`)
تعديل جزئي. يُفضّل إرسال `version` الحالي (Optimistic locking) وإلا يُستخدم الإصدار الحالي؛ عند التعارض يعيد `409 version_conflict`. الحقول المرسلة فقط تُطبق؛ الحقول غير المرسلة تُحفظ. `locale` يحدد الترجمة المستهدفة. `publish: true` ينشر المنتج بعد اجتياز سياسة النشر. لتغيير المخزون أرسل `stock_quantity` و/أو `stock_status` و/أو `allow_backorder`. لتغيير السعر أرسل `regular_price`. `sku` غير قابل للتغيير في v1 (أرسل نفس القيمة أو لا ترسله). الصور الجديدة تُضاف عبر `main_image`/`gallery` أو نقطة رفع الوسائط.

### `DELETE /products/{id}`
أرشفة آمنة للمنتج (إخفاؤه من الكتالوج مع إمكانية الاستعادة). لا يوجد حذف نهائي عبر API حفاظاً على الطلبات والمراجع.

### `POST /products/{id}/restore`
استعادة منتج مؤرشف (يتحقق من سياسة النشر).

### `GET /products/export?format=json|csv`
- `json`: تصدير متدفق للمنتجات مع نفس محددات القائمة.
- `csv`: تصدير كامل بصيغة CSV الرسمية للمتجر (`ProductCatalogCsvExporter`) دون محددات.

### `POST /products/{id}/media`
رفع صورة لمنتج (`multipart/form-data`):
- `image` (مطلوب): JPG/JPEG/PNG/WebP فقط، حتى 15 ميجابايت.
- `role`: `cover|gallery|thumbnail|swatch` (افتراضي `gallery`).
- `primary` (boolean)، `position` (عدد صحيح ≥0)، `variant` (public_id لمتغير اختياري)، `locale`، `alt_text`.

### `DELETE /products/{id}/media/{mediaId}`
حذف صورة المنتج. `{mediaId}` هو `id` (public_id) لربط الوسائط العائد من المنتج. إذا كانت الصورة مرفوعة عبر الـ API وغير مستخدمة في أي منتج آخر فسيتم حذف الملف الثنائي وسجل الوسائط أيضاً (`binary_preserved: false`)؛ أما الصور المشتركة أو المرفوعة من لوحة المتجر فيُحذف ربطها فقط مع الحفاظ على الملف كما في لوحة إدارة المتجر.


## 6. تصنيفات المتجر (Categories)

الـ API يتعامل مع تصنيفات المتجر (`store_categories`) وترجماتها وصورها وترتيبها.

- `GET /categories` قائمة/بحث. محددات: `status` (`active|inactive|archived`), `include_archived=1`, `root=1`, `parent` (public_id), `catalog_section` (`standard|clothing`), `search`, `per_page`, `page`, `sort` (`id|created_at|updated_at|depth|position`), `order`.
- `POST /categories` إنشاء تصنيف (JSON أو multipart):
  - `name` (مطلوب)، `slug` (اختياري؛ تلقائي)، `locale` (افتراضياً لغة الموقع).
  - `description`, `meta_title`, `meta_description`.
  - `parent` (public_id لتصنيف أب اختياري)، `position` (افتراضي 0)، `catalog_section` (`standard|clothing`).
  - `code` (اختياري فريد عند الإنشاء فقط).
  - `image` (اختياري: JPG/JPEG/PNG/WebP حتى 5MB).
  - `translations`: `{ "en": { "name": "...", "slug": "...", "description": "...", "meta_title": "...", "meta_description": "..." } }`.
- `GET /categories/{id}` عرض التصنيف (public_id أو الرقم الداخلي) مع الترجمات والصورة والتصنيف الأب وعدد المنتجات.
- `PATCH /categories/{id}` (أو `PUT`) تعديل جزئي:
  - الحقول المرسلة فقط تُطبق: `name`, `slug`, `description`, `meta_title`, `meta_description`, `parent`, `position`, `display_position`, `featured`, `status`, `catalog_section`, `locale`, `version`, `translations`.
  - `image` لاستبدال الصورة، أو `remove_image: true` لحذفها.
  - تغيير `parent` يعيد حساب العمق/المسار وفق قواعد المتجر ويمنع الدوران.
  - `status=archived` يؤرشف التصنيف ويفصل ارتباط المنتجات مع بقائها سليمة (نفس سلوك لوحة المتجر).
  - `version` اختياري (Optimistic locking) و`409 version_conflict` عند التعارض.
- `DELETE /categories/{id}` أرشفة آمنة للتصنيف (يرفض إن كان له تصنيفات فرعية نشطة).
- `POST /categories/{id}/restore` استعادة تصنيف مؤرشف إلى `active`.

مثال إنشاء تصنيف:

```bash
curl -X POST "$BASE_URL/api/v1/content/categories" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F "name=إكسسوارات جديدة" -F "slug=new-accessories" \
  -F "meta_title=عنوان SEO" -F "image=@category.webp" \
  -F "translations[en][name]=New Accessories" \
  -F "translations[en][slug]=new-accessories-en"
```

## 7. براندات المتجر (Brands)

- `GET /brands` قائمة/بحث. محددات: `status` (`active|hidden|archived`), `include_archived=1`, `search`, `per_page`, `page`, `sort` (`id|created_at|updated_at|position|name`), `order`.
- `POST /brands` إنشاء براند (JSON أو multipart):
  - `name` (مطلوب)، `slug` (اختياري؛ أحرف إنجليزية صغيرة/أرقام/شرطات، تلقائي إن لم يُرسل).
  - `description`, `status` (`active` افتراضي أو `hidden`), `position`.
  - `logo` (اختياري: JPG/JPEG/PNG/WebP حتى 5MB).
- `GET /brands/{id}` عرض البراند (public_id أو الرقم الداخلي أو slug) مع الشعار وعدد المنتجات.
- `PATCH /brands/{id}` تعديل جزئي: `name`, `slug`, `description`, `status`, `position`, `display_position`, `version`, `logo` لاستبدال الشعار، أو `remove_logo: true` لحذفه. يدعم تعديل براند مؤرشف مع `status=active` للاستعادة.
- `DELETE /brands/{id}` أرشفة البراند مع إبقاء المنتجات وفصل ارتباط البراند عنها (نفس سلوك لوحة المتجر).
- `POST /brands/{id}/restore` استعادة براند مؤرشف.

مثال:

```bash
curl -X POST "$BASE_URL/api/v1/content/brands" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F "name=علامة تجارية جديدة" -F "slug=new-brand" \
  -F "description=وصف البراند" -F "logo=@logo.png"

curl -X PATCH "$BASE_URL/api/v1/content/brands/BRAND_PUBLIC_ID" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"version":1,"name":"اسم معدل","position":5}'
```

## 8. أفضل الممارسات

1. **HTTPS فقط** في الإنتاج، ولا تشارك الرموز في الواجهات أو المتصفح؛ استخدمها من الخادم أو أدوات الأتمتة.
2. **أقل صلاحية**: أنشئ رمزاً منفصلاً لكل تكامل (WordPress، n8n، Zapier...) بصلاحيات محددة وتاريخ انتهاء مناسب. ألغِ الرمز فوراً عند التوقف.
3. **الاحتفاظ بالرمز**: يظهر مرة واحدة فقط عند الإنشاء؛ خزّنه في مدير أسرار. لا يمكن استرجاعه لاحقاً.
4. **`Accept: application/json`** مع كل طلب للحصول على أخطاء JSON واضحة.
5. **`version`** مع كل `PATCH` للمنتج لتجنب الكتابة فوق تغييرات أخرى.
6. **التدفق الآمن للمنتجات**: أنشئ المنتج `publish=false` (أو مع `regular_price` و`stock_status` إن أردت النشر)، ارفع الصورة، عدّل التصنيفات، ثم `PATCH` مع `"publish": true`. النشر يفشل برسالة واضحة إن نقص السعر/المخزون/الترجمة الافتراضية.
7. **المقالات**: استخدم `status=draft` ثم انشر عند الجاهزية. المحتوى HTML يُنقّى؛ لا تعتمد على وسوم script/iframe/form.
8. **الرفع**: الرفع مقصور على الصور/PDF/TXT للمقالات والصور فقط للمنتجات. لا ترفع SVG/HTML/PHP أو أرشيفات. تحقق من الامتداد والمحتوى على العميل أيضاً.
9. **الحدود**: احترم `429` و`Retry-After`. الحد الافتراضي 120 طلب/دقيقة لكل رمز، وحجم الرفع 10MB افتراضياً (وصور المنتجات 15MB كحد أقصى للمتجر).
10. **التصدير**: استخدم JSON للتدفق الكامل أو CSV للتقارير. للتصدير الكبير استخدم خادماً وليس المتصفح.
11. **الحذف**: حذف المقالات Soft delete قابل للاستعادة؛ حذف المنتجات أرشفة. لا توجد حذف نهائي للمنتجات عبر API.
12. **الترجمات**: أرسل الحقول الأساسية بلغة الموقع الافتراضية، واستخدم كائن `translations` للغات الأخرى (ar/en المتاحة في المنصة).
13. **التصنيفات والبراندات**: عند تعديل تصنيف أو براند أرسل `version` الحالي. استخدم `PATCH` جزئياً ولا ترسل حقولاً لا تريد تغييرها. صور التصنيفات وشعارات البراندات مسموحة بصيغ JPG/JPEG/PNG/WebP حتى 5MB فقط.
14. **الترتيب**: `position` ترتيب رقمي، و`display_position` (يبدأ من 1) يعيد ترتيب العنصر بين إخوته كما في لوحة المتجر.

## 9. جدول الأوامر المختصر

| المورد | الأمر | الغرض |
|---|---|---|
| — | `GET /` | معلومات الـ API والموارد |
| — | `GET /openapi.json` | مواصفة OpenAPI |
| posts | `GET /posts` | قائمة/بحث |
| posts | `POST /posts` | إنشاء |
| posts | `GET /posts/{id}` | عرض |
| posts | `PATCH /posts/{id}` | تعديل |
| posts | `DELETE /posts/{id}` | حذف/سلة |
| posts | `POST /posts/{id}/restore` | استعادة |
| posts | `GET /posts/export` | تصدير JSON/CSV |
| posts | `POST /posts/{id}/media` | رفع وسائط |
| posts | `DELETE /posts/{id}/media/{mediaId}` | حذف وسائط |
| products | `GET /products` | قائمة/بحث |
| products | `POST /products` | إنشاء |
| products | `GET /products/{id}` | عرض |
| products | `PATCH /products/{id}` | تعديل/نشر |
| products | `DELETE /products/{id}` | أرشفة |
| products | `POST /products/{id}/restore` | استعادة |
| products | `GET /products/export` | تصدير JSON/CSV |
| products | `POST /products/{id}/media` | رفع صورة |
| products | `DELETE /products/{id}/media/{mediaId}` | حذف صورة |
| categories | `GET /categories` | قائمة/بحث التصنيفات |
| categories | `POST /categories` | إنشاء تصنيف |
| categories | `GET /categories/{id}` | عرض تصنيف |
| categories | `PATCH /categories/{id}` | تعديل تصنيف |
| categories | `DELETE /categories/{id}` | أرشفة تصنيف |
| categories | `POST /categories/{id}/restore` | استعادة تصنيف |
| brands | `GET /brands` | قائمة/بحث البراندات |
| brands | `POST /brands` | إنشاء براند |
| brands | `GET /brands/{id}` | عرض براند |
| brands | `PATCH /brands/{id}` | تعديل براند |
| brands | `DELETE /brands/{id}` | أرشفة براند |
| brands | `POST /brands/{id}/restore` | استعادة براند |
