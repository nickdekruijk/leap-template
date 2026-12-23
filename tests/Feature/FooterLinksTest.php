<?php

namespace NickDeKruijk\LeapTemplate\Tests\Feature;

use Illuminate\Support\Facades\Blade;
use NickDeKruijk\LeapTemplate\Tests\TestCase;

/**
 * The row of links at the bottom of the footer, as the stub writes it.
 *
 * nickdekruijk/settings is only suggested, so the list is rendered on its own with what
 * setting_array('footer_links') returns: label => url, and a number as the label of a line
 * without a colon, such as an empty one.
 */
class FooterLinksTest extends TestCase
{
    /**
     * @param  array<int|string, string>  $footerLinks
     */
    private function render(array $footerLinks): string
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2).'/stubs/template/resources/views/layouts/app.blade.php');
        $this->assertSame(1, preg_match('#\$footerRows = \[\[\]\];.*?\$footerRows = array_filter\(\$footerRows\);#s', $layout, $rows));
        $this->assertSame(1, preg_match('#@if \(\$footerRows\).*?</ul>\s+@endforeach\s+</div>\s+@endif#s', $layout, $list));

        return Blade::render("@php\n{$rows[0]}\n@endphp\n{$list[0]}", ['footerLinks' => $footerLinks]);
    }

    public function test_only_a_link_to_another_site_opens_in_a_new_tab(): void
    {
        $html = $this->render(['Privacy' => '/privacy', 'Design & website by Acme' => 'https://example.com']);

        $this->assertStringContainsString('<li><a href="/privacy">Privacy</a></li>', $html);
        $this->assertStringContainsString('<li><a href="https://example.com" target="_blank" rel="noopener">Design &amp; website by Acme</a></li>', $html);
    }

    public function test_a_line_without_a_url_is_plain_text(): void
    {
        $html = $this->render(['KvK <12345678>']);

        $this->assertStringContainsString('<li>KvK &lt;12345678&gt;</li>', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    public function test_an_empty_line_starts_a_new_row(): void
    {
        $html = $this->render(['Privacy' => '/privacy', 'Terms' => '/terms', 0 => '', 1 => '', 'Acme' => '/acme']);

        // Two empty lines in a row still make one new row, not an empty list in between
        $this->assertSame(2, substr_count($html, '<ul class="footer-links">'));
        $this->assertMatchesRegularExpression('#>Terms</a></li>\s*</ul>\s*<ul class="footer-links">\s*<li><a href="/acme">#', $html);
    }

    public function test_an_empty_setting_leaves_the_list_out(): void
    {
        $this->assertSame('', trim($this->render([''])));
    }

    /** PHP turns the label "2026" into a number as well, but this line does have a url. */
    public function test_a_number_as_label_stays_a_link(): void
    {
        $this->assertStringContainsString('<li><a href="/2026">2026</a></li>', $this->render([2026 => '/2026']));
    }
}
