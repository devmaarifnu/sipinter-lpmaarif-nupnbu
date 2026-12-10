<?php

namespace App\Helpers;

/**
 * Sanitasi HTML untuk konten yang dirender mentah (mis. isi berita dari CKEditor)
 * guna mencegah stored XSS. Tidak bergantung pada package eksternal — memanfaatkan
 * DOMDocument bawaan PHP.
 */
class HtmlSanitizer
{
    /**
     * Tag yang diperbolehkan (menyesuaikan output umum CKEditor).
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'mark', 'small', 'sub', 'sup',
        'a', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'img', 'figure', 'figcaption',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
        'span', 'div',
    ];

    /**
     * Tag yang dihapus seluruhnya beserta isinya.
     */
    private const REMOVE_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'link', 'meta',
        'form', 'input', 'button', 'select', 'textarea', 'noscript', 'template',
        'base', 'applet', 'param', 'audio', 'video', 'source', 'track',
        'canvas', 'svg', 'math',
    ];

    private const ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Sanitasi string HTML.
     */
    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument();

        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="sanitizer-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return e($html);
        }

        $xpath = new \DOMXPath($dom);
        $root = $xpath->query('//*[@id="sanitizer-root"]')->item(0);

        if (!$root) {
            return e($html);
        }

        // Snapshot semua elemen, lalu proses dari yang paling dalam.
        $elements = [];
        foreach ($xpath->query('.//*', $root) as $el) {
            $elements[] = $el;
        }

        for ($i = count($elements) - 1; $i >= 0; $i--) {
            $el = $elements[$i];
            $tag = strtolower($el->nodeName);

            if (in_array($tag, self::REMOVE_TAGS, true)) {
                $el->parentNode->removeChild($el);
                continue;
            }

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                self::unwrap($el);
                continue;
            }

            self::cleanAttributes($el, $tag);
        }

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return $result;
    }

    /**
     * Ganti elemen dengan isinya (tanpa menghapus teks anak).
     */
    private static function unwrap(\DOMElement $el): void
    {
        $parent = $el->parentNode;
        while ($el->childNodes->length > 0) {
            $parent->insertBefore($el->childNodes->item(0), $el);
        }
        $parent->removeChild($el);
    }

    /**
     * Buang atribut event handler, style, dan URL berbahaya.
     */
    private static function cleanAttributes(\DOMElement $el, string $tag): void
    {
        $names = [];
        foreach ($el->attributes as $attr) {
            $names[] = $attr->name;
        }

        foreach ($names as $name) {
            $lower = strtolower($name);

            if (str_starts_with($lower, 'on') || $lower === 'style') {
                $el->removeAttribute($name);
                continue;
            }

            if ($lower === 'href' || $lower === 'src') {
                $value = (string) $el->getAttribute($name);
                if (!self::isSafeUrl($value, $tag, $lower)) {
                    $el->removeAttribute($name);
                }
            }
        }
    }

    private static function isSafeUrl(string $url, string $tag, string $attr): bool
    {
        $url = trim($url);
        if ($url === '') {
            return true;
        }

        // URL relatif tanpa skema dianggap aman.
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $url)) {
            return true;
        }

        // Izinkan data:image/* hanya untuk atribut src pada <img>.
        if ($tag === 'img' && $attr === 'src' && str_starts_with(strtolower($url), 'data:image/')) {
            return true;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, self::ALLOWED_SCHEMES, true);
    }
}
