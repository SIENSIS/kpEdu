<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

use RuntimeException;

/**
 * An address of the old site that could not be read (the message says why).
 */
final class FetchFailed extends RuntimeException
{
}
