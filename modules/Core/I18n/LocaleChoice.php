<?php

declare(strict_types=1);

namespace Modules\Core\I18n;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use Config\Session as SessionConfig;

/**
 * The language a visitor chose for the pages that do not carry it in their URL (the sign-in
 * screens and the other non-public paths, D-61-01): `?lang=<code>` (the language switch of those
 * screens, or the "Sign in" link of a public page in another language) stores the choice in the
 * session; later requests read it back. The browser's `Accept-Language` is not used (a first
 * visit is in the site's default language); a signed-in user's profile language still wins
 * (`authsession`). Only available locales (`Locales`) are accepted.
 *
 * The session is only read when the visitor already has a session cookie, so feeds, the sitemap
 * and other cookie-less requests never start one.
 */
final class LocaleChoice
{
    /** Query parameter of the switch links. */
    public const PARAM = 'lang';

    /** Session key of the choice. */
    public const SESSION_KEY = 'core.locale';

    /**
     * The locale asked for in the query (`?lang=es`), when it is available; null otherwise.
     */
    public static function requested(IncomingRequest $request): ?string
    {
        $value = $request->getGet(self::PARAM);

        return is_string($value) && Locales::isAvailable($value) ? $value : null;
    }

    /**
     * The stored choice, when the visitor has a session and it is still available.
     */
    public static function remembered(IncomingRequest $request): ?string
    {
        if (! self::hasSession($request)) {
            return null;
        }

        $value = session()->get(self::SESSION_KEY);

        return is_string($value) && Locales::isAvailable($value) ? $value : null;
    }

    /**
     * Stores a choice (an available locale) in the session.
     */
    public static function remember(string $locale): void
    {
        if (Locales::isAvailable($locale)) {
            session()->set(self::SESSION_KEY, $locale);
        }
    }

    /**
     * A URL of this site with `?lang=<locale>` set (other query parameters kept), for the switch
     * of the non-public screens and for links that enter them from a page in another language.
     */
    public static function url(string $url, string $locale): string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return $url;
        }

        parse_str($parts['query'] ?? '', $query);
        $query[self::PARAM] = $locale;
        $base               = strtok($url, '?#');

        return ($base === false ? $url : $base) . '?' . http_build_query($query) . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }

    /**
     * The current request's internal path without the `lang` parameter (where the switch redirects
     * to, through `safe_redirect()`).
     */
    public static function withoutParam(IncomingRequest $request): string
    {
        $uri   = $request->getUri();
        $query = $request->getGet();
        $query = is_array($query) ? $query : [];
        unset($query[self::PARAM]);

        $route = $uri instanceof SiteURI ? $uri->getRoutePath() : ltrim($uri->getPath(), '/');

        return '/' . ltrim($route, '/') . ($query === [] ? '' : '?' . http_build_query($query));
    }

    private static function hasSession(IncomingRequest $request): bool
    {
        $name = config(SessionConfig::class)->cookieName;

        return $request->getCookie($name) !== null || session_status() === PHP_SESSION_ACTIVE || isset($_SESSION);
    }
}
