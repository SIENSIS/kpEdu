<?php

declare(strict_types=1);

namespace Modules\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Core\I18n\LocaleChoice;
use Modules\Core\I18n\Locales;

/**
 * Global filter `locale` (before `authsession`): sets the request's and the language service's
 * locale. On a public page it is the language of the URL (its prefix, else the site's default;
 * Modules\Core\I18n\LocaleUrls, D-37-02); elsewhere the visitor's choice (`?lang=`, stored in the
 * session: Modules\Core\I18n\LocaleChoice), else the site's default — never the browser's
 * `Accept-Language` (D-61-01). For a logged-in user `authsession` then applies the profile's
 * language; the API negotiates its own (`apilocale`, with `Accept-Language`).
 */
final class Locale implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     *
     * @return ResponseInterface|null
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $urlLocale = service('localeurls')->locale();

        if ($urlLocale === null) {
            // A page without the language in its URL (sign-in screens, back office…; D-61-01): the
            // switch's `?lang=` is stored and the URL cleaned; then the visitor's stored choice,
            // else the site's default. Never the browser's Accept-Language.
            $requested = LocaleChoice::requested($request);
            if ($requested !== null && $request->getMethod() === 'GET') {
                LocaleChoice::remember($requested);
                helper('redirect');

                return safe_redirect(LocaleChoice::withoutParam($request));
            }
        }

        $locale = $urlLocale ?? LocaleChoice::remembered($request) ?? Locales::default();
        $request->setLocale($locale);
        service('language')->setLocale($locale);

        return null;
    }

    /**
     * @param list<string>|null $arguments
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
