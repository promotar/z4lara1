<?php

return [
    'media' => [
        'disk' => 'local',
        'path' => 'media/library',
        'max_kb' => 4096,
        'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
    ],

    'pages' => [
        'words_per_page' => 300,
        'min_words_per_page' => 120,
    ],

    'search' => [
        'results_per_page' => 20,
        'min_query_length' => 2,
        'near_distance' => 3,
        'max_terms' => 24,
    ],

    'ai' => [
        'base_url' => (string) env('LIBRARY_AI_BASE_URL', ''),
        'timeout' => 300,
        'stages' => [
            'correct' => ['temperature' => 0.1, 'max_tokens' => 8192],
            'rewrite' => ['temperature' => 0.3, 'max_tokens' => 8192],
            'organize' => ['temperature' => 0.1, 'max_tokens' => 4096],
            'embed' => ['dimensions' => 1024],
        ],
        'prompts' => [
            'correct' => <<<'PROMPT'
أنت مدقق لغوي عربي محترف. صحّح النص التالي تصحيحاً كاملاً: الأخطاء الإملائية والنحوية والصرفية، وعلامات الترقيم، وأسماء الأشخاص والأماكن والمصطلحات، ووصف الصفات، مع الحفاظ التام على المعنى والمعلومات. لا تحذف أفكاراً ولا تضف معلومات جديدة، ولا تكتب أي شرح أو تعليق. أعد النص المصحّح فقط.
PROMPT,
            'rewrite' => <<<'PROMPT'
أنت محرر محتوى أكاديمي محترف. أعد صياغة النص التالي على شكل درس تعليمي منظم بالعربية الفصحى، بأسلوب أكاديمي واضح ومحترم ومتماسك، مع الحفاظ على كل المعلومات والأسماء والأرقام.
أخرج JSON فقط (بلا أي نص خارج JSON) بالمفاتيح التالية:
{"title": "عنوان الدرس", "summary": "ملخص من 2-4 أسطر", "html": "<h2>..</h2><h3>..</h3><p>..</p><ul><li>..</li></ul>"}
استخدم HTML آمناً بعناصر h2, h3, h4, p, ul, ol, li, strong, em, blockquote فقط. لا تذكر أن النص تفريغ صوتي، ولا تكتب كلمة "المتحدث" أو أسماء المتحدثين.
PROMPT,
            'organize' => <<<'PROMPT'
أنت أمين مكتبة أكاديمي. لديك قائمة الكتب (الدبلومات) المتاحة، ومعلومات فيديو دراسي (اسم القناة، عنوان الفيديو، ملخص المحتوى).
اختر الكتاب المناسب، واقترح الفصل (المحور) المناسب داخل الكتاب، واستخرج بيانات أرشفة تفصيلية.
أخرج JSON فقط بالمفاتيح:
{
  "book_slug": "أحد slugs القائمة أو فراغ",
  "chapter_title": "اسم المحور/الفصل",
  "lesson_title": "عنوان الدرس",
  "audience": ["public","student","teacher"],
  "level": "intro|intermediate|advanced",
  "difficulty": 1,
  "topics": ["..."],
  "concepts": [{"term":"...","definition":"..."}],
  "keywords": ["..."],
  "people": ["..."],
  "outcomes": ["..."],
  "prerequisites": ["..."],
  "questions": ["..."]
}
جميع القيم بالعربية. لا تكتب أي نص خارج JSON.
PROMPT,
        ],
    ],

    'ingest' => [
        'max_text_chars' => 200000,
        'inline_max_chars' => 500000,
        'chunk_chars' => 12000,
        'chunk_overlap' => 400,
        'allowed_hosts' => array_values(array_filter(array_map(
            static fn (string $host): string => trim($host),
            explode(',', (string) env('LIBRARY_INGEST_ALLOWED_HOSTS', '')),
        ))),
        'log_channel' => 'single',
    ],

    'vector' => [
        'driver' => 'bridge',
        'collection' => 'library',
        'chunk_chars' => 1200,
        'chunk_overlap' => 150,
        'batch' => 16,
        'bridge_url' => '',
        'bridge_token' => '',
    ],

    // Conservative HTML whitelist. Everything else is unwrapped or removed.
    'html' => [
        'allowed_tags' => [
            'p', 'br', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i',
            'blockquote', 'img', 'a', 'code', 'pre', 'table', 'thead', 'tbody', 'tr',
            'th', 'td', 'hr', 'figure', 'figcaption', 'span',
        ],
        'allowed_attributes' => [
            'a' => ['href', 'title', 'target', 'rel'],
            'img' => ['src', 'alt', 'title', 'width', 'height'],
            'td' => ['colspan', 'rowspan'],
            'th' => ['colspan', 'rowspan'],
        ],
        'dangerous_tags' => ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta'],
    ],
];
