<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Test\Unit;

use MageOS\QuickOrder\Controller\Index\Add;
use MageOS\QuickOrder\Model\Access;
use MageOS\QuickOrder\Model\FormPage;
use MageOS\QuickOrder\Model\Preview;
use MageOS\QuickOrder\Model\RequestLines;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Cart;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests how Add to Cart hands the lines to the cart.
 */
class AddTest extends TestCase
{
    /**
     * The product loaded by SKU goes to the cart as is: the cart does not load it a second time by id.
     */
    public function testLoadedProductIsAddedWithoutReloading(): void
    {
        $lines = $this->createStub(RequestLines::class);
        $lines->method('get')->willReturn(['A' => 2.0]);
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('simple');
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects($this->once())->method('get')->with('A')->willReturn($product);
        $cart = $this->createMock(Cart::class);
        $cart->expects($this->once())->method('addProduct')->with($this->identicalTo($product), ['qty' => 2.0]);
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirectFactory = $this->createStub(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);

        $add = new Add(
            $lines,
            $products,
            $cart,
            $this->createStub(ManagerInterface::class),
            $redirectFactory,
            $this->createStub(Access::class),
            $this->createStub(Preview::class),
            $this->createStub(FormPage::class)
        );

        $this->assertSame($redirect, $add->execute());
    }
}
