<?php

namespace App\Services;

use App\Models\EmailTemplate;

class EmailTemplateService
{
    /**
     * @param  array<string, string>  $variables
     * @return array{subject: string, body: string}
     */
    public function render(
        string $templateKey,
        array $variables,
        string $fallbackSubject,
        string $fallbackBody
    ): array {
        $template = EmailTemplate::query()
            ->where('template_key', $templateKey)
            ->first();
        $replacements = [];

        foreach ($variables as $key => $value) {
            $replacements['{{'.$key.'}}'] = $value;
        }

        $subject = strtr($template?->subject ?? $fallbackSubject, $replacements);
        $body = strtr($template?->body ?? $fallbackBody, $replacements);

        return [
            'subject' => trim(str_replace(["\r", "\n"], ' ', $subject)),
            'body' => $body,
        ];
    }
}
