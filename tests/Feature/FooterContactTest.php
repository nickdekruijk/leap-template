<?php

namespace NickDeKruijk\LeapTemplate\Tests\Feature;

use Illuminate\Support\Facades\Blade;
use NickDeKruijk\LeapTemplate\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The address block of the footer, from the "footer_contact" setting, as the stub writes it.
 */
class FooterContactTest extends TestCase
{
    private function render(string $footerContact): string
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2).'/stubs/template/resources/views/layouts/app.blade.php');
        $this->assertSame(1, preg_match('#@if \(\$footerContact\).*?</div>\s+@endif#s', $layout, $match));

        return trim(Blade::render($match[0], ['footerContact' => $footerContact]));
    }

    #[DataProvider('lines')]
    public function test_a_line_becomes(string $line, string $expected): void
    {
        $this->assertSame("<div>{$expected}</div>", $this->render($line));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function lines(): array
    {
        return [
            'a link' => ['Design & website by Acme:https://example.com', '<a href="https://example.com" target="_blank" rel="noopener">Design &amp; website by Acme</a>'],
            'a link with spaces around the colon' => ['Website : https://example.com ', '<a href="https://example.com" target="_blank" rel="noopener">Website</a>'],
            'text when there is no url' => ['Tel: 030 123 45 67', 'Tel: 030 123 45 67'],
            'text when there is only a url' => ['https://example.com', 'https://example.com'],
            'a mailto link' => ['info@example.com', '<a href="mailto:info@example.com">info@example.com</a>'],
            'one link when the url holds an e-mail address' => ['Mail:https://example.com/?to=info@example.com', '<a href="https://example.com/?to=info@example.com" target="_blank" rel="noopener">Mail</a>'],
            'escaped html' => ['<b>Acme</b>:https://example.com/"onclick="x', '<a href="https://example.com/&quot;onclick=&quot;x" target="_blank" rel="noopener">&lt;b&gt;Acme&lt;/b&gt;</a>'],
        ];
    }

    #[DataProvider('newlines')]
    public function test_a_link_keeps_the_empty_lines_around_it(string $newline): void
    {
        $html = $this->render(implode($newline, ['Utrecht', '', 'Acme:https://example.com', '', 'KvK 1']));

        $this->assertSame(4, substr_count($html, '<br />'));
        $this->assertStringContainsString('>Acme</a>', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function newlines(): array
    {
        return ['unix' => ["\n"], 'windows' => ["\r\n"]];
    }
}
