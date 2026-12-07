<?php

namespace Kabinet\Form;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Formatted text; the value is HTML. Only the editor's markup is kept (see the protocol's RichEditor), on save and
 * when sent: the client shows it as HTML, so anything else that reached the column, by any path, is never run.
 */
class RichEditor extends TextInput
{
    private const ELEMENTS = ['p', 'br', 'strong', 'em', 'u', 's', 'code', 'pre', 'blockquote', 'h2', 'h3', 'ul', 'ol', 'li', 'hr'];

    public function written(mixed $value): mixed
    {
        return is_string($value) ? self::clean($value) : $value;
    }

    public function present(mixed $value): mixed
    {
        return is_string($value) ? self::clean($value) : $value;
    }

    public static function clean(string $html): string
    {
        static $sanitizer = null;
        $sanitizer ??= new HtmlSanitizer(array_reduce(
            self::ELEMENTS,
            fn (HtmlSanitizerConfig $config, string $element) => $config->allowElement($element),
            (new HtmlSanitizerConfig)->allowElement('a', ['href'])->allowLinkSchemes(['http', 'https', 'mailto']),
        ));

        return $sanitizer->sanitize($html);
    }
}
