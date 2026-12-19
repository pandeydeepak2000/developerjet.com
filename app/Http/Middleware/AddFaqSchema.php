<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * FAQPage JSON-LD for every public page that shows FAQs (SEO/conversion checklist, 2026-12-19).
 *
 * The FAQs are written in many Blade pages, all with the same `<details class="dj-faq__item"><summary>Q</summary>A</details>`
 * markup. Building the schema from that rendered markup keeps it identical to what visitors see (a Google rule)
 * without copying every question into a second place. Skipped for non-HTML, non-200, noindex and account pages.
 */
class AddFaqSchema
{
    private const PATTERN = '#<details\b[^>]*\bclass="dj-faq__item\b[^"]*"[^>]*>\s*<summary\b[^>]*>(.*?)</summary>(.*?)</details>#s';

    public function handle(Request $request, Closure $next): BaseResponse
    {
        $response = $next($request);

        if (! $response instanceof Response || ! $request->isMethod('GET') || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || $request->is('dashboard', 'dashboard/*', 'admin', 'admin/*', 'staff/*')) {
            return $response;
        }

        $html = $response->getContent();
        if (! is_string($html) || ! str_contains($html, 'dj-faq__item') || str_contains($html, '"FAQPage"')
            || preg_match('#<meta name="robots" content="[^"]*noindex#', $html)) {
            return $response;
        }

        $questions = [];
        if (preg_match_all(self::PATTERN, $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as [, $question, $answer]) {
                $question = self::text($question);
                $answer = self::text($answer);
                if ($question !== '' && $answer !== '') {
                    $questions[] = ['@type' => 'Question', 'name' => $question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer]];
                }
            }
        }

        if ($questions === [] || ($pos = stripos($html, '</head>')) === false) {
            return $response;
        }

        $json = json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $questions],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        $response->setContent(substr_replace($html, '    <script type="application/ld+json">'.$json."</script>\n", $pos, 0));

        return $response;
    }

    private static function text(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
