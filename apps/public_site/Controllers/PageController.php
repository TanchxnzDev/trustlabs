<?php

declare(strict_types=1);

namespace Apps\public_site\Controllers;

use Apps\public_site\Support\Faq;
use Apps\public_site\Support\I18n;
use Apps\public_site\Support\Seo;
use Apps\public_site\Support\ServiceTerms;
use Core\Http\Request;
use Core\Http\Response;
use Core\Template\View;

/** Static public pages (old app/(public)/*). */
final class PageController
{
    public function home(Request $request): Response
    {
        return $this->page($request, '@public_site/home.html.twig', 'home');
    }

    public function about(Request $request): Response
    {
        return $this->page($request, '@public_site/about.html.twig');
    }

    public function services(Request $request): Response
    {
        return $this->page($request, '@public_site/services.html.twig');
    }

    public function authenticationProcess(Request $request): Response
    {
        // Reuses the home page "process" strings (ProcessSteps component).
        return $this->page($request, '@public_site/authentication_process.html.twig', 'home');
    }

    /** Frequently asked questions (new; also the FAQPage structured data). */
    public function faq(Request $request): Response
    {
        return $this->page($request, '@public_site/faq.html.twig', null, ['faq' => Faq::items(I18n::lang($request))]);
    }

    /** GET sitemap.xml: the public pages listed in Support\Seo. */
    public function sitemap(Request $request): Response
    {
        $urls = '';
        foreach (Seo::sitemapPaths() as $path) {
            $priority = $path === '/' ? '1.0' : (in_array($path, ['/services', '/verify', '/booking'], true) ? '0.9' : '0.6');
            $urls .= '  <url><loc>' . htmlspecialchars(Seo::SITE . ($path === '/' ? '/' : $path), ENT_XML1) . '</loc><priority>' . $priority . "</priority></url>
";
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "
" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "
" . $urls . "</urlset>
";
        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function terms(Request $request): Response
    {
        return $this->page($request, '@public_site/terms.html.twig', null, [
            'notice_en' => ServiceTerms::IMPORTANT_NOTICE,
            'notice_th' => ServiceTerms::SERVICE_TERMS_TH,
        ]);
    }

    public function privacyPolicy(Request $request): Response
    {
        return $this->page($request, '@public_site/privacy_policy.html.twig');
    }

    /** Render a public page with the header/footer strings and the page strings as "t". */
    public static function render(Request $request, string $template, ?string $strings = null, array $context = [], int $status = 200): Response
    {
        $lang = I18n::lang($request);
        $base = [
            'lang' => $lang,
            'i18n_layout' => I18n::load('layout', $lang),
            't' => $strings !== null ? I18n::load($strings, $lang) : [],
            'seo' => Seo::for($request->path),
        ];
        return View::render($template, $context + $base, $status);
    }

    private function page(Request $request, string $template, ?string $strings = null, array $context = []): Response
    {
        return self::render($request, $template, $strings, $context);
    }
}
