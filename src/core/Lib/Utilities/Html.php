<?php
declare(strict_types=1);
namespace Core\Lib\Utilities;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Supports displaying text that contains HTML, such as text from TinyMCE.
 */
final class Html {
    /**
     * Removes anything from HTML that could run code or change the page.  
     * Formatting, links, lists, tables, and images are kept.
     *
     * Text that was encoded by the get function of the Input class is decoded 
     * first.
     *
     * @param string|null $html The HTML to clean.
     * @return string HTML that is safe to display.
     */
    public static function clean(?string $html): string {
        if($html === null || $html === '') return '';

        // Encoded text never contains this character.
        if(!str_contains($html, '<')) {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(-1);

        return (new HtmlSanitizer($config))->sanitize($html);
    }
}
