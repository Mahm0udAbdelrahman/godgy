<?php

namespace App\Traits;

/**
 * For models storing bilingual columns as {field}_ar / {field}_en.
 */
trait HasTranslation
{
    public function translated(string $field, ?string $locale = null): ?string
    {
        $locale = $locale ?? app()->getLocale();
        $locale = in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';

        return $this->{$field . '_' . $locale} ?? $this->{$field . '_ar'} ?? null;
    }
}
