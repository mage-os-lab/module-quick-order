<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Controller\Index;

use MageOS\QuickOrder\Model\Access;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Helper;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * SKU / name autocomplete of the quick order table: /quickorder/index/suggest?q=...
 */
class Suggest implements HttpGetActionInterface
{
    private const MAX_QUERY_LENGTH = 64;
    private const MIN_SKU_LENGTH = 2;
    private const MIN_NAME_LENGTH = 3;
    private const LIMIT = 10;

    /**
     * @param Request $request
     * @param CollectionFactory $collectionFactory
     * @param Visibility $visibility
     * @param JsonFactory $jsonFactory
     * @param Helper $dbHelper
     * @param Access $access
     */
    public function __construct(
        private readonly Request $request,
        private readonly CollectionFactory $collectionFactory,
        private readonly Visibility $visibility,
        private readonly JsonFactory $jsonFactory,
        private readonly Helper $dbHelper,
        private readonly Access $access
    ) {
    }

    /**
     * Up to 10 products visible on the storefront whose SKU or name starts with the query, as [{sku, name}].
     *
     * SKU matches come first, by SKU, then name matches (from 3 characters), by name.
     */
    public function execute()
    {
        $this->access->check();
        $query = $this->request->getParam('q');
        $query = is_string($query) ? mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH) : '';
        $products = [];
        if (mb_strlen($query) >= self::MIN_SKU_LENGTH) {
            $like = $this->dbHelper->escapeLikeValue($query, ['position' => 'start']);
            // prefix on e.sku: served by the unique SKU index, no catalog scan
            $products = $this->find('sku', $like, self::LIMIT);
            if (count($products) < self::LIMIT && mb_strlen($query) >= self::MIN_NAME_LENGTH) {
                // ponytail: the EAV name has no value index, this reads the name rows of the catalog;
                // query the search engine instead if large catalogs make it slow.
                $products += $this->find('name', $like, self::LIMIT - count($products), array_keys($products));
            }
        }
        return $this->jsonFactory->create()->setData(array_values($products));
    }

    /**
     * Visible products of the store whose attribute matches the LIKE pattern, as [id => {sku, name}].
     *
     * @param string $attribute
     * @param string $like
     * @param int $limit
     * @param int[] $excludeIds
     * @return array<int, array{sku: string, name: string}>
     */
    private function find(string $attribute, string $like, int $limit, array $excludeIds = []): array
    {
        /** @var Collection $collection */
        $collection = $this->collectionFactory->create()
            ->addAttributeToSelect('name')
            ->addStoreFilter()
            ->setVisibility($this->visibility->getVisibleInSiteIds())
            ->addAttributeToFilter($attribute, ['like' => $like])
            ->setOrder($attribute, 'ASC')
            ->setPageSize($limit);
        if ($excludeIds) {
            $collection->addIdFilter($excludeIds, true);
        }
        $products = [];
        foreach ($collection as $product) {
            $products[(int) $product->getId()] = [
                'sku' => (string) $product->getSku(),
                'name' => (string) $product->getName(),
            ];
        }
        return $products;
    }
}
