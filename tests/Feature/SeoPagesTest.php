<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** SEO rules of 2026-12-30, checked on every page of the sitemap. */
class SeoPagesTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    public function test_every_sitemap_page_follows_the_seo_rules(): void
    {
        preg_match_all('#<loc>https?://[^/<]+([^<]*)</loc>#', $this->get('/sitemap.xml')->getContent(), $m);
        $paths = array_map(fn ($p) => $p === '' ? '/' : $p, $m[1]);
        $this->assertGreaterThan(55, count($paths));
        $seen = [];
        $linked = [];

        foreach ($paths as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $dom = new DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
            $x = new DOMXPath($dom);
            $title = trim($x->evaluate('string(//title)'));
            $description = trim($x->evaluate('string(//meta[@name="description"]/@content)'));

            $this->assertArrayHasKey($path, config('seo_pages'), 'Give this page a main keyword.');
            $this->assertLessThanOrEqual(60, mb_strlen($title), "$path: $title");
            $this->assertGreaterThanOrEqual(70, mb_strlen($description), "$path: $description");
            $this->assertLessThanOrEqual(160, mb_strlen($description), "$path: $description");
            foreach (['title' => $title, 'description' => $description, 'keyword' => mb_strtolower(config('seo_pages')[$path][0])] as $kind => $value) {
                $this->assertArrayNotHasKey($value, $seen[$kind] ?? [], "$kind of $path is also used by ".($seen[$kind][$value] ?? ''));
                $seen[$kind][$value] = $path;
            }
            $this->assertSame(1, $x->query('//h1')->length, "$path: one H1");
            $this->assertSame('https://developerjet.com'.$path, $x->evaluate('string(//link[@rel="canonical"]/@href)'));
            $this->assertStringNotContainsString('noindex', $html, $path);
            $this->assertSame(0, $x->query('//img[not(@alt)]')->length, "$path: alt text");
            $this->assertSame(0, $x->query('//img[not(@width) or not(@height)]')->length, "$path: image sizes");
            $level = 1;
            foreach ($x->query('//main//*[self::h1 or self::h2 or self::h3 or self::h4]') as $h) {
                $this->assertLessThanOrEqual($level + 1, (int) $h->nodeName[1], "$path: heading level skipped at ".trim($h->textContent));
                $level = (int) $h->nodeName[1];
            }
            foreach ($x->query('//script[@type="application/ld+json"]') as $json) {
                $data = json_decode($json->textContent, true, 512, JSON_THROW_ON_ERROR);
                $this->assertDoesNotMatchRegularExpression('/"(aggregateRating|review|telephone|address)"/', json_encode($data), $path);
            }
            if (str_starts_with($path, '/docs/')) {
                $this->assertStringContainsString('"@type":"Article"', $html, $path);
                $this->assertStringContainsString('"name":"Documentation"', $html, $path);
            }
            foreach ($x->query('//a[starts-with(@href, "'.url('/').'")]') as $a) {
                $to = explode('#', substr($a->getAttribute('href'), strlen(url('/'))))[0] ?: '/';
                if ($to !== $path) {
                    $linked[$to] = $path;
                }
            }
        }

        foreach ($paths as $path) {
            $this->assertArrayHasKey($path, $linked, "No other page links to $path");
        }
        foreach ($linked as $to => $from) {
            if (! preg_match('#^/(chat|dashboard)#', $to)) {
                $this->assertContains($this->get($to)->getStatusCode(), [200, 302], "Broken link $to on $from");
            }
        }
    }

    public function test_help_search_results_are_not_indexed(): void
    {
        $this->get('/docs?q=invoice')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
    }
}
