<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Test\Integration;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the SKU / name suggestions of the quick order table.
 *
 * No DB isolation: the category index the suggestions read is only filled when the product save is committed.
 */
#[DbIsolation(false)]
class SuggestTest extends AbstractController
{
    /**
     * A product is suggested from the start of its SKU or of its name; other queries answer an empty list.
     *
     * @param mixed $query
     * @param bool $found
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-simple', 'name' => 'Suggested Backpack'])]
    #[DataProvider('queries')]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testSuggestsBySkuOrName(mixed $query, bool $found): void
    {
        $this->getRequest()->setParam('q', $query);
        $this->dispatch('quickorder/index/suggest');

        $this->assertSame(
            $found ? [['sku' => 'quick-order-simple', 'name' => 'Suggested Backpack']] : [],
            json_decode((string) $this->getResponse()->getBody(), true)
        );
    }

    /**
     * Products whose SKU starts with the query come before those whose name does.
     */
    #[DataFixture(ProductFixture::class, ['sku' => '0-named-qoprefix', 'name' => 'Qoprefix Named'])]
    #[DataFixture(ProductFixture::class, ['sku' => 'qoprefix-first', 'name' => 'First'])]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testSkuPrefixComesFirst(): void
    {
        $this->getRequest()->setParam('q', 'qoprefix');
        $this->dispatch('quickorder/index/suggest');

        $this->assertSame(
            ['qoprefix-first', '0-named-qoprefix'],
            array_column(json_decode((string) $this->getResponse()->getBody(), true), 'sku')
        );
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function queries(): array
    {
        return [
            'start of the SKU' => ['quick-ord', true],
            'start of the name' => ['suggested back', true],
            'middle of the SKU' => ['order-simp', false],
            'middle of the name' => ['backpack', false],
            'name under 3 characters' => ['su', false],
            'LIKE wildcard is a plain character' => ['quick%simple', false],
            'too short' => ['q', false],
            'malformed' => [['quick'], false],
        ];
    }
}
