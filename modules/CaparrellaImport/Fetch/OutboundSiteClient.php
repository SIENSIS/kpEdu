<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

use Config\Outbound;
use Modules\Core\Http\OutboundClient;
use Modules\Core\Http\OutboundException;

/**
 * The old site through the Core's OutboundClient (HTTPS, allow-list of the module's
 * `$outboundHosts`, every request in the activity log; docs/outbound-requests.md), with a pause
 * between requests so the site is never hammered, and room for large PDF attachments.
 */
final class OutboundSiteClient implements SiteClient
{
    private readonly OutboundClient $client;

    private float $last = 0.0;

    /**
     * @param int $pauseMs pause between two requests, in milliseconds
     */
    public function __construct(private readonly int $pauseMs = 1000, ?OutboundClient $client = null)
    {
        if ($client === null) {
            $config           = clone config(Outbound::class);
            $config->maxBytes = 60 * 1024 * 1024;
            $config->timeout  = 60;
            $client           = new OutboundClient($config);
        }

        $this->client = $client;
    }

    public function get(string $url): string
    {
        $wait = $this->last + $this->pauseMs / 1000 - microtime(true);

        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }

        $this->last = microtime(true);

        // Spaces in the old site's file names (`/uploads/3939/files/Revistes Fent Cap/…`).
        $url = str_replace(' ', '%20', $url);

        try {
            $response = $this->client->get($url, ['Accept' => '*/*']);
        } catch (OutboundException $e) {
            throw new FetchFailed($e->reason . ': ' . $e->getMessage(), 0, $e);
        }

        if (! $response->ok()) {
            throw new FetchFailed('HTTP ' . $response->status);
        }

        return $response->body;
    }
}
