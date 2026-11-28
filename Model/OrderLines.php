<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order\Config;

/**
 * Reads the lines of a past order of the logged-in customer, to fill the quick order table with them.
 */
class OrderLines
{
    /**
     * @param OrderRepositoryInterface $orders
     * @param Session $customerSession
     * @param Config $orderConfig
     * @param ProductRepositoryInterface $products
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly Session $customerSession,
        private readonly Config $orderConfig,
        private readonly ProductRepositoryInterface $products
    ) {
    }

    /**
     * Ordered quantities by SKU of an order that belongs to the logged-in customer and is shown in their account.
     *
     * Child lines (variants of a configurable product, bundle items) are skipped: their parent line carries the SKU.
     * A bundle line comes back with the bundle's own SKU: the line's SKU is built from its options.
     *
     * @param int $orderId
     * @return array<string, float>
     * @throws LocalizedException when the order is unknown or not the customer's, with the same message for both
     */
    public function get(int $orderId): array
    {
        $customerId = $this->customerSession->isLoggedIn() ? (int) $this->customerSession->getCustomerId() : 0;
        try {
            $order = $customerId > 0 ? $this->orders->get($orderId) : null;
        } catch (NoSuchEntityException $e) {
            $order = null;
        }
        if ($order === null
            || (int) $order->getCustomerId() !== $customerId
            || !in_array($order->getStatus(), $this->orderConfig->getVisibleOnFrontStatuses(), true)
        ) {
            throw new LocalizedException(__('This order cannot be found.'));
        }
        $lines = [];
        foreach ($order->getItems() as $item) {
            if ($item->getParentItemId()) {
                continue;
            }
            $sku = (string) $item->getSku();
            if ($item->getProductType() === Preview::BUNDLE) {
                try {
                    $sku = (string) $this->products->getById((int) $item->getProductId())->getSku();
                } catch (NoSuchEntityException $e) {
                    $sku = (string) $item->getSku(); // deleted bundle: the line's SKU is reported as unknown
                }
            }
            $lines[$sku] = ($lines[$sku] ?? 0) + (float) $item->getQtyOrdered();
        }
        return $lines;
    }
}
