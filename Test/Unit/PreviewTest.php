<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Test\Unit;

use MageOS\QuickOrder\Model\Preview;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\Code\Generator\Io;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\TestFramework\Unit\Autoloader\FactoryGenerator;
use Magento\Framework\TestFramework\Unit\Autoloader\GeneratedClassesAutoloader;
use PHPUnit\Framework\TestCase;

/**
 * Tests the messages of the preview rows that cannot be described or added to the cart.
 */
class PreviewTest extends TestCase
{
    /**
     * Generate QuoteFactory as Magento's unit test framework does: there is no generated/ folder here.
     */
    public static function setUpBeforeClass(): void
    {
        $io = new Io(new File(), sys_get_temp_dir() . '/mageos-quick-order-generated');
        $loader = new GeneratedClassesAutoloader([new FactoryGenerator()], $io);
        spl_autoload_register(static function (string $class) use ($loader): void {
            $loader->load($class);
        });
    }

    /**
     * A disabled product of this website is no longer available; another website's product stays unknown.
     */
    public function testDisabledProductIsNoLongerAvailable(): void
    {
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('get')->willReturnCallback(fn (string $sku) => match ($sku) {
            'DISABLED' => $this->product(Status::STATUS_DISABLED, [1]),
            'OTHER-WEBSITE' => $this->product(Status::STATUS_ENABLED, [2]),
            default => throw new NoSuchEntityException(),
        });
        $rows = $this->preview($products, $this->createStub(Quote::class))
            ->build(['DISABLED' => 1.0, 'OTHER-WEBSITE' => 1.0, 'MISSING' => 1.0]);

        $this->assertSame(
            [
                'DISABLED' => 'This product is no longer available.',
                'OTHER-WEBSITE' => 'Unknown SKU.',
                'MISSING' => 'Unknown SKU.',
            ],
            array_column($rows, 'error', 'sku')
        );
        $this->assertSame([null, null, null], array_column($rows, 'salable'));
        $this->assertSame(['', '', ''], array_column($rows, 'name'));
    }

    /**
     * A bundle is never added to the quote: its row sends to the product page, linked when it is visible and salable.
     */
    public function testBundleIsOrderedFromItsProductPage(): void
    {
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('get')->willReturnCallback(fn (string $sku) => match ($sku) {
            'BUNDLE' => $this->product(Status::STATUS_ENABLED, [1], 'bundle', true),
            default => $this->product(Status::STATUS_ENABLED, [1], 'bundle', false),
        });
        $quote = $this->createMock(Quote::class);
        $quote->expects($this->never())->method('addProduct');

        $rows = $this->preview($products, $quote)->build(['BUNDLE' => 1.0, 'HIDDEN-BUNDLE' => 1.0]);

        $message = 'This product is ordered from its product page.';
        $this->assertSame(['BUNDLE' => $message, 'HIDDEN-BUNDLE' => $message], array_column($rows, 'error', 'sku'));
        $this->assertSame(['https://shop.test/bundle.html', ''], array_column($rows, 'url'));
    }

    /**
     * Preview over a catalog of the website 1.
     *
     * @param ProductRepositoryInterface $products
     * @param Quote $quote
     */
    private function preview(ProductRepositoryInterface $products, Quote $quote): Preview
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $quoteFactory = $this->createStub(QuoteFactory::class);
        $quoteFactory->method('create')->willReturn($quote);
        $image = $this->createStub(Image::class);
        $image->method('init')->willReturnSelf();
        return new Preview(
            $products,
            $storeManager,
            $quoteFactory,
            $image,
            $this->createStub(PriceCurrencyInterface::class)
        );
    }

    /**
     * Product with a status and websites.
     *
     * @param int $status
     * @param int[] $websiteIds
     * @param string $type
     * @param bool $visible visible in the catalog and salable
     */
    private function product(int $status, array $websiteIds, string $type = 'simple', bool $visible = true): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getStatus')->willReturn($status);
        $product->method('getWebsiteIds')->willReturn($websiteIds);
        $product->method('getTypeId')->willReturn($type);
        $product->method('isVisibleInSiteVisibility')->willReturn($visible);
        $product->method('isSalable')->willReturn($visible);
        $product->method('getProductUrl')->willReturn('https://shop.test/bundle.html');
        return $product;
    }
}
