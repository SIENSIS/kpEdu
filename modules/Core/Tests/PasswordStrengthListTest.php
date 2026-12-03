<?php

declare(strict_types=1);

namespace Modules\Core\Tests;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * The password strength meter's bundled list of common passwords (D-62-01,
 * `modules/Core/Assets/data/common-passwords.json`): small, lower case, sorted, generated from
 * Shield's dictionary (every entry is also refused by the server's `DictionaryValidator`) and up
 * to date with `tools/common-passwords.php`; the page configuration gives the scripts its URL.
 *
 * @internal
 */
final class PasswordStrengthListTest extends CIUnitTestCase
{
    private const LIST = ROOTPATH . 'modules/Core/Assets/data/common-passwords.json';

    /**
     * @return list<string>
     */
    private function list(): array
    {
        $list = json_decode((string) file_get_contents(self::LIST), true, 2, JSON_THROW_ON_ERROR);
        $this->assertIsArray($list);

        return array_values(array_map(strval(...), $list));
    }

    public function testTheListIsSmallSortedAndLowerCase(): void
    {
        $list = $this->list();

        $this->assertGreaterThan(500, count($list));
        $this->assertLessThanOrEqual(5000, count($list), 'A few thousand entries at most.');
        $this->assertLessThan(64 * 1024, filesize(self::LIST));

        $sorted = $list;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $list);
        $this->assertSame(array_unique($list), $list);

        foreach ($list as $entry) {
            $this->assertMatchesRegularExpression('/^[a-z]{4,}$/', $entry);
        }

        $this->assertContains('password', $list);
        $this->assertContains('qwerty', $list);
    }

    public function testEveryEntryIsInShieldsDictionary(): void
    {
        $dictionary = ROOTPATH . 'vendor/codeigniter4/shield/src/Authentication/Passwords/_dictionary.txt';
        $this->assertFileExists($dictionary);
        $words = array_flip(array_map('trim', (array) file($dictionary, FILE_IGNORE_NEW_LINES)));

        foreach ($this->list() as $entry) {
            $this->assertArrayHasKey($entry, $words, "'{$entry}' is not refused by the server.");
        }
    }

    public function testTheListIsUpToDateWithTheGenerator(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(ROOTPATH . 'tools/common-passwords.php') . ' --check 2>&1', $output, $code);

        $this->assertSame(0, $code, implode("\n", $output));
    }

    public function testThePageConfigurationGivesTheMetersFiles(): void
    {
        helper('asset');
        $config = json_decode(html_entity_decode(page_config_json(), ENT_QUOTES), true, 16, JSON_THROW_ON_ERROR);

        $this->assertIsArray($config);
        $this->assertStringContainsString('core/data/common-passwords.json', (string) $config['passwordStrength']['list']);
        $this->assertStringContainsString('core/css/password-strength.css', (string) $config['passwordStrength']['css']);
        $this->assertArrayHasKey('strength.hint.common', $config['i18n']);
        $this->assertArrayHasKey('strength.min', $config['i18n']);
    }
}
