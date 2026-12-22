<?php

namespace Modules\Seo\Models;

use Illuminate\Database\Eloquent\Model;

class SeoHeaderSnippet extends Model
{
    protected $table = 'seo_header_snippets';

    protected $fillable = [
        'site_id',
        'name',
        'code',
        'is_active',
        'show_on',
        'targets',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'targets' => 'array',
            'sort_order' => 'integer',
        ];
    }
}
