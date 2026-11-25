<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Commands;

use CodeIgniter\CLI\CLI;
use CodeIgniter\I18n\Time;
use Modules\Core\Commands\ModulesSync;

/**
 * The "since" date of both commands: `--since=<date>`, `--all`, or asked (default: the first of
 * September of the current school year, e.g. 2026-09-01).
 */
final class Since
{
    /** Answers meaning "every post". */
    public const ALL = ['all', 'totes', 'todas', '*'];

    /**
     * The first of September of the school year of a day (`Y-m-d`).
     */
    public static function courseStart(?Time $now = null): string
    {
        $now ??= Time::now();
        $year = (int) $now->format('n') >= 9 ? (int) $now->format('Y') : (int) $now->format('Y') - 1;

        return sprintf('%04d-09-01', $year);
    }

    /**
     * `2026-09-01`, `1/9/2026`, `1/9/26` (also `-` or `.`) → `Y-m-d`; `false` for an invalid date;
     * null for "all".
     */
    public static function parse(string $text): string|false|null
    {
        $text = strtolower(trim($text));

        if (in_array($text, self::ALL, true)) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m) === 1) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2}|\d{4})$#', $text, $m) === 1) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $year += $year < 100 ? 2000 : 0;
        } else {
            return false;
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : false;
    }

    /**
     * From the options, else asked with a default.
     *
     * @param array<int|string, string|null> $params
     *
     * @return string|false|null `Y-m-d`, null for all, false for an invalid answer
     */
    public static function resolve(array $params, string $default): string|false|null
    {
        if (ModulesSync::option($params, 'all') !== null) {
            return null;
        }

        $given = ModulesSync::option($params, 'since');

        if ($given === true) {
            return false; // `--since` without a value
        }

        if (is_string($given)) {
            return self::parse($given);
        }

        return self::parse(CLI::prompt(lang('CaparrellaImport.cli.askSince'), $default));
    }
}
