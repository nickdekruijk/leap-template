<?php

namespace NickDeKruijk\LeapTemplate\Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use NickDeKruijk\LeapTemplate\Tests\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The count above the search results ("3 results for “x”"), in the language the rest of
 * the page is in.
 *
 * It was a trans_choice(), and Translator::choice() picks the fallback locale when the
 * current one has no translation for the key. English is the source language, so the
 * template ships no en.json and an English site has no translation for any key: on a
 * site with fallback nl the count came out Dutch under an English heading. __() does not
 * do that, a JSON key is only looked up in the current locale.
 */
class SearchCountLocaleTest extends TestCase
{
    private const STUBS = __DIR__.'/../../stubs/template';

    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->getLoader()->addJsonPath(self::STUBS.'/lang');
        app('translator')->setFallback('nl');
    }

    /**
     * The count line as the stub writes it, rendered for a number of results.
     */
    private function countLine(int $total, string $locale): string
    {
        $view = (string) file_get_contents(self::STUBS.'/resources/views/search.blade.php');
        $this->assertSame(1, preg_match('#<p class="search-page-count">.*?</p>#s', $view, $match));

        app()->setLocale($locale);

        return trim(strip_tags(Blade::render($match[0], [
            'results' => new LengthAwarePaginator([], $total, 10),
            'searchTerm' => 'x',
        ])));
    }

    public function test_an_english_site_with_a_dutch_fallback_counts_in_english(): void
    {
        $this->assertSame('3 results for “x”', $this->countLine(3, 'en'));
        $this->assertSame('1 result for “x”', $this->countLine(1, 'en'));
    }

    public function test_a_dutch_site_counts_in_dutch(): void
    {
        $this->assertSame('3 resultaten voor ‘x’', html_entity_decode($this->countLine(3, 'nl'), ENT_QUOTES));
        $this->assertSame('1 resultaat voor ‘x’', html_entity_decode($this->countLine(1, 'nl'), ENT_QUOTES));
    }

    /**
     * Every other string falls back the same way, so the next trans_choice() in a stub
     * would bring the bug back somewhere else.
     */
    public function test_no_stub_uses_a_choice(): void
    {
        foreach (Finder::create()->files()->in(self::STUBS)->notPath('lang') as $file) {
            $this->assertSame(
                0,
                preg_match('/trans_choice\(|@choice\(|Lang::choice\(|->choice\(/', (string) file_get_contents($file->getPathname())),
                $file->getRelativePathname().' uses a plural choice, which shows the fallback locale on an English site.',
            );
        }
    }
}
