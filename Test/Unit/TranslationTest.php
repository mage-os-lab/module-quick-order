<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SplFileObject;

/**
 * Tests that the cart's messages shown in the preview are translated by the module.
 */
class TranslationTest extends TestCase
{
    /**
     * Stock and quantity messages of the core cart, which a store without a complete language pack shows in English.
     */
    private const CART_MESSAGES = [
        'The fewest you may purchase is %1.',
        'The requested qty exceeds the maximum qty allowed in shopping cart',
        'You can buy this product only in quantities of %1 at a time.',
        'You cannot use decimal quantity for this product.',
        'The requested qty. is not available',
        'Not enough items for sale',
        'Only %1 of %2 available',
        'This product is out of stock.',
        'Product that you are trying to add is not available.',
    ];

    /**
     * Each cart message has a translation of its own in the locale.
     *
     * @param string $locale
     */
    #[DataProvider('locales')]
    public function testCartMessagesAreTranslated(string $locale): void
    {
        $file = new SplFileObject(__DIR__ . '/../../i18n/' . $locale . '.csv');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $file->setCsvControl(',', '"', '');
        $translations = [];
        foreach ($file as $row) {
            if (is_array($row)) {
                $translations[(string) $row[0]] = (string) ($row[1] ?? '');
            }
        }

        foreach (self::CART_MESSAGES as $message) {
            $this->assertArrayHasKey($message, $translations);
            $this->assertNotSame($message, $translations[$message], $message);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        return ['fr_FR' => ['fr_FR'], 'es_ES' => ['es_ES'], 'de_DE' => ['de_DE'], 'it_IT' => ['it_IT']];
    }
}
