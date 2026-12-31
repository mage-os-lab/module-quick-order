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
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\ResourceModel\Quote\Item\Collection;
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
        $cart->method('getQuote')->willReturn($this->quote([]));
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

    /**
     * A refused line does not take away what the cart already held: the core cart removes the whole item, and the
     * other lines are saved.
     */
    public function testRefusedLineKeepsTheItemAlreadyInTheCart(): void
    {
        $item = $this->getMockBuilder(Item::class)->disableOriginalConstructor()
            ->onlyMethods(['getQty', 'setQty'])->getMock();
        $item->method('getQty')->willReturnCallback(fn () => $item->getData('qty'));
        $item->method('setQty')->willReturnCallback(fn ($qty) => $item->setData('qty', $qty));
        $item->setData('qty', 1.0);
        $quote = $this->quote([$item]);
        $quote->setData('gift_message_id', 7);
        $lines = $this->createStub(RequestLines::class);
        $lines->method('get')->willReturn(['A' => 50.0, 'B' => 1.0]);
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('simple');
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('get')->willReturn($product);
        $cart = $this->createMock(Cart::class);
        $cart->method('getQuote')->willReturn($quote);
        // what Quote::addProduct() does when the quantity is refused
        $cart->method('addProduct')->willReturnCallback(function ($product, $request) use ($cart, $item, $quote) {
            if ($request['qty'] > 1) {
                $item->setData('qty', 51.0);
                $item->isDeleted(true);
                $quote->setData('gift_message_id', 0);
                throw new LocalizedException(new Phrase('Not enough items for sale'));
            }
            return $cart;
        });
        $cart->expects($this->once())->method('save');

        $add = new Add(
            $lines,
            $products,
            $cart,
            $this->createStub(ManagerInterface::class),
            $this->createStub(RedirectFactory::class),
            $this->createStub(Access::class),
            $this->createStub(Preview::class),
            $this->createStub(FormPage::class)
        );
        $add->execute();

        $this->assertFalse($item->isDeleted());
        $this->assertSame(1.0, $item->getQty());
        $this->assertSame(7, $quote->getData('gift_message_id'));
    }

    /**
     * A quote holding the given items.
     *
     * @param Item[] $items
     */
    private function quote(array $items): Quote
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('getItems')->willReturn($items);
        $collection->method('getIterator')->willReturn(new \ArrayIterator($items));
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['getItemsCollection'])->getMock();
        $quote->method('getItemsCollection')->willReturn($collection);
        return $quote;
    }
}
