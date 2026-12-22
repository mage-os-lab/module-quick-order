<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Test\Integration;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Model\Cart;
use Magento\ConfigurableProduct\Test\Fixture\Attribute as AttributeFixture;
use Magento\ConfigurableProduct\Test\Fixture\Product as ConfigurableProductFixture;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Data\Form\FormKey;
use Magento\GroupedProduct\Test\Fixture\Product as GroupedProductFixture;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the quick order preview table.
 */
#[DbIsolation(true)]
class PreviewTest extends AbstractController
{
    /**
     * Known SKUs are described, the others carry an inline error, and the cart stays empty.
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-simple', 'name' => 'Quick Order Simple'])]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testDescribesLinesWithoutTouchingTheCart(): void
    {
        $body = $this->preview(['lines' => "quick-order-simple,2\nquick-order-missing,1"]);

        $this->assertStringContainsString('Quick Order Simple', $body);
        $this->assertMatchesRegularExpression('/value="quick-order-simple".*In stock.*value="2"/s', $body);
        $this->assertMatchesRegularExpression('/value="quick-order-missing".*Unknown SKU\./s', $body);
        $this->assertSame([], $this->_objectManager->get(Cart::class)->getQuote()->getAllVisibleItems());
    }

    /**
     * The unit price is the tier price the quantity reaches, next to the line's subtotal.
     */
    #[DataFixture(ProductFixture::class, [
        'sku' => 'quick-order-tier',
        'price' => 10,
        'tier_prices' => [['customer_group_id' => 32000, 'qty' => 2, 'value' => 6]],
    ])]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testPriceFollowsTheQuantity(): void
    {
        $body = $this->preview(['lines' => 'quick-order-tier,3']);

        $this->assertMatchesRegularExpression('/\$6\.00.*\$18\.00/s', $body);
        $this->assertStringNotContainsString('$10.00', $body);
    }

    /**
     * A quantity that is not a number above 0 is reported on its line.
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-simple'])]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testInvalidQuantityIsReported(): void
    {
        $body = $this->preview(['lines' => 'quick-order-simple,abc']);

        $this->assertMatchesRegularExpression(
            '/value="quick-order-simple".*Please enter a quantity greater than 0\./s',
            $body
        );
    }

    /**
     * A configurable SKU shows one quantity input per variant, filled from the lines of its children.
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-variant-1'], 'p1')]
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-variant-2'], 'p2')]
    #[DataFixture(AttributeFixture::class, as: 'attr')]
    #[DataFixture(
        ConfigurableProductFixture::class,
        ['sku' => 'quick-order-configurable', '_options' => ['$attr$'], '_links' => ['$p1$', '$p2$']]
    )]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testConfigurableSkuBecomesAVariantMatrix(): void
    {
        $body = $this->preview(['lines' => "quick-order-configurable\nquick-order-variant-2,3"]);

        $this->assertMatchesRegularExpression('/name="matrix\[\]"\s+value="quick-order-configurable"/', $body);
        $this->assertMatchesRegularExpression(
            '/name="cells\[(\d+)\]\[sku\]"\s+value="quick-order-variant-1">.*?name="cells\[\1\]\[qty\]"\s+value=""/s',
            $body
        );
        $this->assertMatchesRegularExpression(
            '/name="cells\[(\d+)\]\[sku\]"\s+value="quick-order-variant-2">.*?name="cells\[\1\]\[qty\]"\s+value="3"/s',
            $body
        );
    }

    /**
     * A grouped SKU lists its associated products, each with its default quantity times the grouped line's.
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-grouped-1'], 'p1')]
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-grouped-2'], 'p2')]
    #[DataFixture(GroupedProductFixture::class, [
        'sku' => 'quick-order-grouped',
        'product_links' => [
            ['sku' => 'quick-order-grouped-1', 'qty' => 2],
            ['sku' => 'quick-order-grouped-2', 'qty' => 0],
        ],
    ])]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testGroupedSkuListsItsProducts(): void
    {
        $body = $this->preview(['lines' => 'quick-order-grouped,3']);

        $this->assertMatchesRegularExpression('/name="matrix\[\]"\s+value="quick-order-grouped"/', $body);
        $this->assertMatchesRegularExpression($this->qtyPattern('quick-order-grouped-1', '6'), $body);
        $this->assertMatchesRegularExpression($this->qtyPattern('quick-order-grouped-2', ''), $body);
    }

    /**
     * Once listed, the grouped products keep the posted quantities: one set to 0 does not return to its default.
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-grouped-1'], 'p1')]
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-grouped-2'], 'p2')]
    #[DataFixture(GroupedProductFixture::class, [
        'sku' => 'quick-order-grouped',
        'product_links' => [
            ['sku' => 'quick-order-grouped-1', 'qty' => 2],
            ['sku' => 'quick-order-grouped-2', 'qty' => 1],
        ],
    ])]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testListedGroupedProductsKeepThePostedQuantities(): void
    {
        $body = $this->preview([
            'matrix' => ['quick-order-grouped'],
            'cells' => [
                1 => ['sku' => 'quick-order-grouped-1', 'qty' => '0'],
                2 => ['sku' => 'quick-order-grouped-2', 'qty' => '4'],
            ],
        ]);

        $this->assertMatchesRegularExpression($this->qtyPattern('quick-order-grouped-1', ''), $body);
        $this->assertMatchesRegularExpression($this->qtyPattern('quick-order-grouped-2', '4'), $body);
    }

    /**
     * Table rows come back with their quantity, rows set to 0 are dropped, and a malformed "lines" is ignored.
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-simple'], 'p1')]
    #[DataFixture(ProductFixture::class, ['sku' => 'quick-order-removed'], 'p2')]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testTableRowsArePreviewedAgain(): void
    {
        $body = $this->preview([
            'lines' => ['not a string'],
            'rows' => [
                1 => ['sku' => 'quick-order-simple', 'qty' => '2'],
                2 => ['sku' => 'quick-order-removed', 'qty' => '0'],
            ],
        ]);

        $this->assertMatchesRegularExpression('/value="quick-order-simple".*value="2"/s', $body);
        $this->assertStringNotContainsString('quick-order-removed', $body);
    }

    /**
     * A form refused as a whole only offers Add to Cart when its table had already been previewed.
     *
     * @param array<string, string> $posted
     * @param bool $offered
     */
    #[DataProvider('refusedForms')]
    #[Config('mageos_quickorder/general/customer_groups', '0', 'store', 'default')]
    public function testRefusedFormKeepsItsPreviewedState(array $posted, bool $offered): void
    {
        $body = $this->preview($posted + [
            'lines' => implode("\n", array_map(fn (int $i) => 'quick-order-' . $i, range(1, 201))),
            'rows' => [1 => ['sku' => 'quick-order-typed', 'qty' => '1']],
        ]);

        $this->assertStringContainsString('value="quick-order-typed"', $body);
        $this->assertSame($offered, str_contains($body, 'name="previewed"'));
        $this->assertSame($offered, str_contains($body, 'class="action primary btn btn-primary"'));
    }

    /**
     * @return array<string, array{array<string, string>, bool}>
     */
    public static function refusedForms(): array
    {
        return ['never previewed' => [[], false], 'previewed before' => [['previewed' => '1'], true]];
    }

    /**
     * Post the quick order form to the preview and return the page.
     *
     * @param array<string, mixed> $post
     */
    private function preview(array $post): string
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST)->setPostValue(
            ['form_key' => $this->_objectManager->get(FormKey::class)->getFormKey()] + $post
        );
        $this->dispatch('quickorder');
        return (string) $this->getResponse()->getBody();
    }

    /**
     * Pattern of a matrix cell: the hidden SKU field followed by its quantity field.
     *
     * @param string $sku
     * @param string $qty
     */
    private function qtyPattern(string $sku, string $qty): string
    {
        return '/name="cells\[(\d+)\]\[sku\]"\s+value="' . preg_quote($sku, '/')
            . '">.*?name="cells\[\1\]\[qty\]"\s+value="' . preg_quote($qty, '/') . '"/s';
    }
}
