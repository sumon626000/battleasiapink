<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 18 / 07 — help center article (English in title/body, other locales in `translations`). */
class HelpArticle extends Model
{
    protected $table = 'help_articles';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (HelpArticle $a): void {
            $parts = [$a->title, strip_tags((string) $a->body), $a->tags, $a->excerpt];
            foreach ((array) ($a->translations ?: []) as $tr) {
                $parts[] = $tr['title'] ?? '';
                $parts[] = strip_tags((string) ($tr['body'] ?? ''));
            }
            $a->search_text = mb_strtolower(mb_substr(implode(' ', array_filter(array_map('strval', $parts))), 0, 60000));
        });
    }

    protected function casts(): array
    {
        return ['translations' => 'array', 'is_published' => 'boolean', 'is_featured' => 'boolean'];
    }
}
