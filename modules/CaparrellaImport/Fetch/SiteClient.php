<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

/**
 * Reads an address of the old site: the body, or FetchFailed. `OutboundSiteClient` in real use,
 * a fake in the tests (no test needs the network).
 */
interface SiteClient
{
    /**
     * @throws FetchFailed when the address cannot be read (refused, not found, too large…)
     */
    public function get(string $url): string;
}
