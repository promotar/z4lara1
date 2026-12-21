<?php

return [
    'ai' => [
        'base_url' => (string) env('ART_ASSISTANT_AI_URL', ''),
        'model' => env('ART_ASSISTANT_AI_MODEL', 'z4flash'),
        'vision_model' => env('ART_ASSISTANT_VISION_MODEL', 'z4flash'),
        'timeout' => 300,
        'temperature' => 0.3,
        'max_tokens' => 8192,
    ],

    'upload' => [
        'max_kb' => 20480,
        'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'max_pixels' => 60000000,
    ],

    'image' => [
        'display_max_px' => 2000,
        'thumb_max_px' => 600,
        'quality' => 88,
    ],

    'currency' => 'JOD',

    'options' => [
        'work_type' => ['painting', 'drawing', 'print', 'photography', 'digital', 'mixed_media', 'sculpture', 'textile', 'calligraphy', 'other'],
        'availability' => ['available', 'not_for_sale', 'reserved'],
        'edition_type' => ['original', 'limited', 'open'],
        'condition' => ['excellent', 'good', 'fair', 'restored'],
        'orientation' => ['portrait', 'landscape', 'square'],
        'dimension_unit' => ['cm', 'in'],
        'owns_artwork' => ['1', '0'],
    ],

    'steps' => [
        'identity' => [
            'question' => 'art-assistant::chat.q_identity',
            'fields' => ['title', 'completion_year', 'collection_name'],
        ],
        'classification' => [
            'question' => 'art-assistant::chat.q_classification',
            'fields' => ['work_type', 'category', 'artistic_style', 'subject'],
        ],
        'materials' => [
            'question' => 'art-assistant::chat.q_materials',
            'fields' => ['technique', 'material', 'surface'],
        ],
        'dimensions' => [
            'question' => 'art-assistant::chat.q_dimensions',
            'fields' => ['width', 'height', 'depth', 'dimension_unit', 'orientation'],
        ],
        'presentation' => [
            'question' => 'art-assistant::chat.q_presentation',
            'fields' => ['is_framed', 'frame_material', 'ready_to_hang', 'condition'],
        ],
        'availability' => [
            'question' => 'art-assistant::chat.q_availability',
            'fields' => ['availability', 'requested_price', 'currency', 'preparation_days'],
        ],
        'edition' => [
            'question' => 'art-assistant::chat.q_edition',
            'fields' => ['edition_type', 'edition_number', 'edition_total'],
        ],
        'story' => [
            'question' => 'art-assistant::chat.q_story',
            'fields' => ['short_description', 'detailed_description', 'artwork_story', 'inspiration_source'],
        ],
        'care' => [
            'question' => 'art-assistant::chat.q_care',
            'fields' => ['care_instructions', 'shipping_notes'],
        ],
        'discovery' => [
            'question' => 'art-assistant::chat.q_discovery',
            'fields' => ['keywords', 'primary_colors', 'image_alt_text', 'seo_title', 'meta_description'],
        ],
        'ownership' => [
            'question' => 'art-assistant::chat.q_ownership',
            'fields' => ['owns_artwork', 'inspiration_disclosure', 'digital_tools_disclosure', 'current_physical_location', 'evidence_file'],
        ],
        'review' => [
            'question' => 'art-assistant::chat.q_review',
            'fields' => [],
        ],
    ],

    'required' => [
        'title', 'completion_year', 'work_type', 'category', 'technique', 'material',
        'width', 'height', 'dimension_unit', 'short_description', 'detailed_description',
        'availability', 'requested_price', 'currency',
        'owns_artwork', 'inspiration_disclosure', 'digital_tools_disclosure', 'current_physical_location',
    ],

    'prompts' => [
        'vision' => <<<'PROMPT'
أنت خبير فنون تشكيلية ومحرر أكاديمي. حلّل صورة العمل الفني وأعد JSON فقط بالمفاتيح:
{
  "title": "عنوان مقترح بالعربية",
  "subject": "الموضوع",
  "style": "الأسلوب الفني",
  "medium": "الخامة/التقنية",
  "surface": "السطح",
  "palette": ["ألوان أساسية"],
  "orientation": "portrait|landscape|square",
  "keywords": ["كلمات مفتاحية"],
  "short_description": "وصف قصير مهني",
  "detailed_description": "وصف مفصل مهني",
  "story": "قصة العمل بصياغة مهنية",
  "quality_notes": ["ملاحظات عن جودة الصورة: إضاءة/انعكاس/قص"],
  "crop": { "x": 0, "y": 0, "w": 100, "h": 100 },
  "price_hint": { "min": 0, "max": 0, "currency": "JOD", "reason": "سبب مختصر" }
}
قيم crop نسب مئوية من أبعاد الصورة تحدد حدود اللوحة فقط وتزيل الخلفية/الجدار/الإطار الزائد، مع الحفاظ على نسبة أبعاد اللوحة.
PROMPT,
        'rewrite' => <<<'PROMPT'
أنت محرر فني محترف. أعد صياغة النص التالي بالعربية الفصحى بأسلوب مهني جذاب ودقيق، دون مبالغة أو معلومات غير موجودة. أعد النص فقط بلا شرح.
PROMPT,
        'translate' => <<<'PROMPT'
You are a professional art editor. Translate the following artwork texts into natural professional English. Return JSON only with the same keys and English values.
PROMPT,
        'price' => <<<'PROMPT'
أنت خبير تسعير أعمال فنية. بناءً على نوع العمل والخامة والأبعاد والأسلوب، اقترح نطاقاً سعرياً استرشادياً بالدينار الأردني. أعد JSON فقط: {"min":0,"max":0,"currency":"JOD","reason":"سطران مختصران"}.
PROMPT,
    ],
];
