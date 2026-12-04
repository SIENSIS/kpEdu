<?php

declare(strict_types=1);

namespace Modules\Pages\Tests;

use Modules\Core\Storage\Picker\PickerField;
use Modules\Core\Tests\StorageFixturesTrait;
use Modules\Core\Tests\TestUploadedFile;
use Modules\Pages\Storage\FeaturedImages;

/**
 * The featured image of a page is a file picker (upload or choose in `modules/pages`); a forged
 * key is refused; the editor has "Insert image".
 *
 * @internal
 */
final class PagesPickerTest extends PagesTestCase
{
    use StorageFixturesTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStorage();
    }

    protected function tearDown(): void
    {
        $this->removeStorageRoot();
        parent::tearDown();
    }

    public function testTheFeaturedImageComesFromThePicker(): void
    {
        $this->editor();
        $user  = auth()->user();
        $this->assertNotNull($user);
        $image = PickerField::backend()->upload($user, FeaturedImages::pickerField('featured_image')->scope($user), TestUploadedFile::fromContents(self::png(), 'hero.png'));
        $other = service('storage')->storeContents(self::png(), 'other.png', 'private', 'shared/other');

        // The featured image is a setting of the "Page" tab (D-67-01).
        $id   = $this->page('Amb imatge');
        $page = $this->body('GET', 'backend/pages/edit/' . $this->code($id));
        $this->assertStringContainsString('data-component="core/forms/file-picker"', $page);

        $this->send('POST', 'backend/pages/edit/' . $this->code($id), $this->form(['title' => 'Amb imatge', 'slug' => 'amb-imatge'], ['featured_image' => $other->key]));
        $this->assertNull($this->row($id)['featured_image'], 'A forged key is refused.');

        $this->send('POST', 'backend/pages/edit/' . $this->code($id), $this->form(['title' => 'Amb imatge', 'slug' => 'amb-imatge'], ['featured_image' => $image->key]))->assertRedirect();
        $this->assertSame($image->key, $this->row($id)['featured_image']);
    }
}
