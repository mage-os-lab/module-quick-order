<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Test\Unit;

use MageOS\QuickOrder\Model\OrderLines;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests which past orders may fill the quick order table, and with what.
 */
class OrderLinesTest extends TestCase
{
    /**
     * The customer's own order gives its SKUs and ordered quantities; child lines are skipped, duplicates summed.
     */
    public function testOwnOrderGivesItsLines(): void
    {
        $order = $this->order(7, 'complete', [
            ['sku' => 'A', 'qty' => 2, 'parent' => null],
            ['sku' => 'SHIRT-M', 'qty' => 1, 'parent' => null],
            ['sku' => 'SHIRT-M', 'qty' => 1, 'parent' => 10],
            ['sku' => 'A', 'qty' => 1.5, 'parent' => null],
        ]);

        $this->assertSame(['A' => 3.5, 'SHIRT-M' => 1.0], $this->orderLines(7, $order)->get(1));
    }

    /**
     * A bundle line comes back with the bundle product's SKU, not the order line's SKU built from its options.
     */
    public function testBundleLineGivesTheBundleSku(): void
    {
        $order = $this->order(7, 'complete', [
            ['sku' => 'BUNDLE-OPT1-OPT2', 'qty' => 2, 'parent' => null, 'type' => 'bundle', 'product' => 42],
            ['sku' => 'OPT1', 'qty' => 2, 'parent' => 10],
        ]);

        $this->assertSame(['BUNDLE' => 2.0], $this->orderLines(7, $order)->get(1));
    }

    /**
     * Another customer's order, a guest's or a hidden status, and an unknown order are refused alike.
     *
     * @param int|null $customerId logged-in customer, null for a visitor
     * @param int|null $owner customer of the order, null for a guest order
     * @param string $status
     */
    #[DataProvider('refusedOrders')]
    public function testOrderNotShownToTheCustomerIsRefused(?int $customerId, ?int $owner, string $status): void
    {
        $order = $this->order($owner, $status, [['sku' => 'A', 'qty' => 1, 'parent' => null]]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('This order cannot be found.');
        $this->orderLines($customerId, $order)->get(1);
    }

    /**
     * @return array<string, array{int|null, int|null, string}>
     */
    public static function refusedOrders(): array
    {
        return [
            'another customer\'s order' => [7, 8, 'complete'],
            'customer 1 is not customer 11' => [1, 11, 'complete'],
            'guest order, customer logged in' => [7, null, 'complete'],
            'guest order, visitor' => [null, null, 'complete'],
            'visitor' => [null, 7, 'complete'],
            'status hidden from the storefront' => [7, 7, 'fraud'],
        ];
    }

    /**
     * An order id that does not exist is refused with the same message as someone else's order.
     */
    public function testUnknownOrderIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('This order cannot be found.');
        $this->orderLines(7, null)->get(404);
    }

    /**
     * Order reader for a logged-in customer (or a visitor when null); a null order is an unknown id.
     *
     * @param int|null $customerId
     * @param OrderInterface|null $order
     */
    private function orderLines(?int $customerId, ?OrderInterface $order): OrderLines
    {
        $orders = $this->createStub(OrderRepositoryInterface::class);
        if ($order) {
            $orders->method('get')->willReturn($order);
        } else {
            $orders->method('get')->willThrowException(new NoSuchEntityException());
        }
        $session = $this->createStub(Session::class);
        $session->method('isLoggedIn')->willReturn($customerId !== null);
        $session->method('getCustomerId')->willReturn($customerId);
        $config = $this->createStub(Config::class);
        $config->method('getVisibleOnFrontStatuses')->willReturn(['pending', 'processing', 'complete']);
        $product = $this->createStub(ProductInterface::class);
        $product->method('getSku')->willReturn('BUNDLE');
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturnCallback(
            fn (int $id) => $id === 42 ? $product : throw new NoSuchEntityException()
        );
        return new OrderLines($orders, $session, $config, $products);
    }

    /**
     * Order of a customer (null: guest order) with the given lines.
     *
     * @param int|null $customerId
     * @param string $status
     * @param array<int, array{sku: string, qty: float|int, parent: int|null, type?: string, product?: int}> $lines
     */
    private function order(?int $customerId, string $status, array $lines): OrderInterface
    {
        $items = [];
        foreach ($lines as $line) {
            $item = $this->createStub(OrderItemInterface::class);
            $item->method('getSku')->willReturn($line['sku']);
            $item->method('getQtyOrdered')->willReturn((float) $line['qty']);
            $item->method('getParentItemId')->willReturn($line['parent']);
            $item->method('getProductType')->willReturn($line['type'] ?? 'simple');
            $item->method('getProductId')->willReturn($line['product'] ?? null);
            $items[] = $item;
        }
        $order = $this->createStub(OrderInterface::class);
        $order->method('getCustomerId')->willReturn($customerId);
        $order->method('getStatus')->willReturn($status);
        $order->method('getItems')->willReturn($items);
        return $order;
    }
}
