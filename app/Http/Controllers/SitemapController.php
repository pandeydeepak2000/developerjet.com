<?php

namespace App\Http\Controllers;

use App\Models\DocArticle;
use App\Support\Features;
use Illuminate\Http\Response;

/**
 * sitemap.xml for Google Search Console (2026-11-30): public marketing pages, product pages, comparisons, service
 * pages and published help articles. Never account, checkout, admin or staff pages; hidden products are left out.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $routes = [
            ['home', null], ['plans', null], ['hermes', null], ['hermes.cli', null], ['hermes.workspace', null], ['n8n', null],
            ['digital-services', null], ['ai-app-hosting', null], ['business-automation', null], ['ai-connectors', null], ['compare.index', null],
            ['services.ecommerce', null], ['services.mobile-app', null], ['docs.index', null], ['about', null], ['contact', null], ['terms', null], ['privacy', null], ['refund', null],
        ];
        if (Features::aiAllAccess()) {
            $routes[] = ['ai-all-access', null];
        }
        foreach (['claude-code', 'docker-vps', 'nodejs-hosting', 'openclaw', 'ai-complete-bundle'] as $product) {
            $routes[] = ['product.show', $product];
        }
        foreach (array_keys(config('comparisons', [])) as $slug) {
            $routes[] = ['compare.show', $slug];
        }
        foreach (array_keys(ServicesController::PAGES) as $page) {
            $routes[] = ['services.show', $page];
        }

        $urls = [];
        foreach ($routes as [$name, $param]) {
            if (app('router')->has($name)) {
                $urls[] = ['loc' => route($name, $param ?? []), 'lastmod' => null];
            }
        }

        $hiddenDocs = Features::aiAllAccess() ? [] : ['ai-all-access'];
        DocArticle::where('is_published', true)->whereNotIn('slug', $hiddenDocs)->orderBy('slug')->get(['slug', 'updated_at'])
            ->each(function (DocArticle $a) use (&$urls) {
                $urls[] = ['loc' => route('docs.show', $a->slug), 'lastmod' => $a->updated_at?->toDateString()];
            });

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (collect($urls)->unique('loc') as $url) {
            $xml .= '  <url><loc>'.e($url['loc']).'</loc>'.($url['lastmod'] ? '<lastmod>'.$url['lastmod'].'</lastmod>' : '').'</url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
