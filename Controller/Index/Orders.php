<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Controller\Index;

use IntlDateFormatter;
use MageOS\QuickOrder\Model\Access;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order\Config;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactoryInterface;

/**
 * Recent orders of the logged-in customer, to fill the quick order table from one: /quickorder/index/orders
 */
class Orders implements HttpGetActionInterface
{
    private const MAX_ORDERS = 20;

    /**
     * @param Access $access
     * @param Session $customerSession
     * @param CollectionFactoryInterface $collectionFactory
     * @param Config $orderConfig
     * @param TimezoneInterface $timezone
     * @param JsonFactory $jsonFactory
     */
    public function __construct(
        private readonly Access $access,
        private readonly Session $customerSession,
        private readonly CollectionFactoryInterface $collectionFactory,
        private readonly Config $orderConfig,
        private readonly TimezoneInterface $timezone,
        private readonly JsonFactory $jsonFactory
    ) {
    }

    /**
     * The customer's 20 latest orders shown in their account, as [{id, label}]; none for a visitor.
     */
    public function execute()
    {
        $this->access->check();
        $orders = [];
        if ($this->customerSession->isLoggedIn()) {
            $collection = $this->collectionFactory->create((int) $this->customerSession->getCustomerId())
                ->addFieldToSelect(['entity_id', 'increment_id', 'created_at'])
                ->addFieldToFilter('status', ['in' => $this->orderConfig->getVisibleOnFrontStatuses()])
                ->setOrder('created_at', 'desc')
                ->setPageSize(self::MAX_ORDERS);
            foreach ($collection as $order) {
                $orders[] = [
                    'id' => (int) $order->getId(),
                    'label' => (string) __(
                        'Order #%1 of %2',
                        $order->getIncrementId(),
                        $this->timezone->formatDate($order->getCreatedAt(), IntlDateFormatter::MEDIUM)
                    ),
                ];
            }
        }
        // private to the customer: never kept by the full page cache or Varnish
        return $this->jsonFactory->create()
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true)
            ->setData($orders);
    }
}
