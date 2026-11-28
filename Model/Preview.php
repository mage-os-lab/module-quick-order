<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Pricing\Price\TierPriceInterface;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Describes the lines of a quick order before they go to the cart.
 *
 * Errors are the ones the cart would raise: each line is added to a quote that is never saved.
 */
class Preview
{
    /**
     * Rows of one preview: 2 form fields each, plus the form key, the text area and the 3 empty rows (8 fields),
     * which stays within PHP's default max_input_vars (1000).
     */
    private const MAX_ROWS = 490;

    /**
     * Product type ordered from its product page only: the quick order has no field for bundle options.
     */
    public const BUNDLE = 'bundle';

    /**
     * @param ProductRepositoryInterface $products
     * @param StoreManagerInterface $storeManager
     * @param QuoteFactory $quoteFactory
     * @param Image $imageHelper
     * @param PriceCurrencyInterface $priceCurrency
     */
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly StoreManagerInterface $storeManager,
        private readonly QuoteFactory $quoteFactory,
        private readonly Image $imageHelper,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * One row per SKU, matrix rows last.
     *
     * A configurable SKU becomes a row with a "matrix" of its variants, which takes over the lines of its children.
     * A grouped SKU becomes a row with a one-column "matrix" of its associated products: the first time, each
     * quantity is the product's default quantity times the grouped line's; once listed, the posted quantities.
     *
     * @param array<int|string,float> $lines qty by SKU; a quantity of 0 is reported as invalid
     * @param array<int|string,string> $errors errors the cart raised, by SKU: they replace the preview's own
     * @param string[] $listed configurable and grouped SKUs whose matrix is already on the page (posted "matrix")
     * @return array<int, array<string, mixed>> rows: sku, qty, name, image, price, total, salable, error, url, matrix
     * @throws LocalizedException when the lines and the products of their matrices exceed MAX_ROWS
     */
    public function build(array $lines, array $errors = [], array $listed = []): array
    {
        // ponytail: one full product load per row (repository, cached by SKU). Kept on purpose: each row is then
        // added to a quote (stock, price, options), which costs as much as the load and needs the full product
        // that Add to Cart loads too, so the preview raises the same errors. Bounded by MAX_ROWS; batch-load with
        // a collection only if profiling shows the loads, not addProduct(), dominate.
        $quote = $this->quoteFactory->create();
        $budget = self::MAX_ROWS - count($lines);
        $matrices = [];
        foreach ($lines as $sku => $qty) {
            $product = $this->find((string) $sku);
            $matrix = match ($product?->getTypeId()) {
                Configurable::TYPE_CODE => $this->matrix($product, $lines, $quote, $budget),
                Grouped::TYPE_CODE => $this->group(
                    $product,
                    $lines,
                    in_array((string) $sku, $listed, true) ? 0.0 : $qty,
                    $quote,
                    $budget
                ),
                default => null,
            };
            if ($matrix !== null) {
                $matrices[] = ['matrix' => $matrix] + $this->describe((string) $sku, 0, $quote);
                unset($lines[$sku]);
            }
        }
        $rows = [];
        foreach ($lines as $sku => $qty) {
            $row = $this->describe((string) $sku, $qty, $quote);
            if ($qty <= 0) {
                $row['error'] = (string) __('Please enter a quantity greater than 0.');
            } elseif (isset($errors[$sku]) && $row['salable'] !== null && $row['url'] === null) {
                // "salable" is null for an unknown SKU, "url" set for a bundle: their messages are clearer
                $row['error'] = $errors[$sku];
            }
            $rows[] = $row;
        }
        return [...$rows, ...$matrices];
    }

    /**
     * Associated products of a grouped product, as a matrix with one quantity column.
     *
     * @param Product $parent
     * @param array<int|string,float> $lines qty by SKU; the associated products found in it are removed
     * @param float $times multiplies the default quantities; 0 when the list is already on the page
     * @param Quote $quote
     * @param int $budget rows left before MAX_ROWS; the associated products are taken from it
     * @return array<string, mixed> same shape as matrix()
     * @throws LocalizedException
     */
    private function group(Product $parent, array &$lines, float $times, Quote $quote, int &$budget): array
    {
        /** @var Grouped $type */
        $type = $parent->getTypeInstance();
        $children = $type->getAssociatedProducts($parent);
        $budget -= count($children);
        if ($budget < 0) {
            throw new LocalizedException(__('Please preview fewer grouped products at a time.'));
        }
        $grid = [];
        foreach ($children as $child) {
            $sku = (string) $child->getSku();
            if (!$this->find($sku)) {
                continue;
            }
            // same rule as the cart: the default quantity of the link times the quantity of the grouped product
            $qty = $lines[$sku] ?? (float) $child->getQty() * $times;
            $grid[] = ['label' => (string) $child->getName(), 'cells' => [$this->describe($sku, $qty, $quote)]];
            unset($lines[$sku]);
        }
        return ['corner' => (string) __('Product'), 'columns' => [(string) __('Qty')], 'lines' => $grid];
    }

    /**
     * Variants grid of a configurable product: the last attribute makes the columns, the others the lines.
     *
     * @param Product $parent
     * @param array<int|string,float> $lines qty by SKU; the variants found in it are removed
     * @param Quote $quote
     * @param int $budget rows left before MAX_ROWS; the variants are taken from it
     * @return array<string, mixed> corner (attribute labels), columns (labels), lines (label, cells: rows)
     * @throws LocalizedException
     */
    private function matrix(Product $parent, array &$lines, Quote $quote, int &$budget): array
    {
        /** @var Configurable $type */
        $type = $parent->getTypeInstance();
        $children = $type->getUsedProducts($parent);
        $budget -= count($children);
        if ($budget < 0) {
            throw new LocalizedException(__('Please preview fewer configurable products at a time.'));
        }
        $positions = $labels = [];
        foreach ($type->getConfigurableAttributes($parent) as $attribute) {
            $eavAttribute = $attribute->getProductAttribute();
            $options = array_column($eavAttribute->getSource()->getAllOptions(), 'value');
            $positions[$eavAttribute->getAttributeCode()] = array_flip($options);
            $labels[] = (string) $attribute->getLabel();
        }
        $columns = $grid = [];
        foreach ($children as $child) {
            $sku = (string) $child->getSku();
            $variant = $this->find($sku);
            if (!$variant) {
                continue;
            }
            // zero-padded option positions: sorting them puts the options in their admin order
            $key = $label = [];
            foreach ($positions as $code => $order) {
                $key[] = sprintf('%05d', $order[$variant->getData($code)] ?? 0);
                $text = $variant->getAttributeText($code);
                $label[] = is_string($text) ? $text : '';
            }
            $column = (string) array_pop($key);
            $columns[$column] = (string) array_pop($label);
            $line = implode('-', $key);
            $grid[$line]['label'] = implode(' / ', $label);
            $grid[$line]['cells'][$column] = $this->describe($sku, $lines[$sku] ?? 0, $quote);
            unset($lines[$sku]);
        }
        ksort($columns);
        ksort($grid);
        return ['corner' => implode(' / ', $labels), 'columns' => $columns, 'lines' => array_values($grid)];
    }

    /**
     * Row for one SKU; with a quantity, "error" says why the cart would refuse it.
     *
     * @param string $sku
     * @param float $qty
     * @param Quote $quote
     * @return array<string, mixed>
     */
    private function describe(string $sku, float $qty, Quote $quote): array
    {
        $row = ['sku' => $sku, 'qty' => $qty, 'name' => '', 'image' => '', 'price' => '', 'total' => '',
            'salable' => null, 'error' => '', 'url' => null, 'matrix' => null];
        $product = $this->find($sku);
        if (!$product) {
            // a disabled product of this website is "no longer available", as the core cart says when it is added;
            // another website's product stays unknown, like a SKU that does not exist: this catalog does not show it
            $error = $this->find($sku, false) ? __('This product is no longer available.') : __('Unknown SKU.');
            return ['error' => (string) $error] + $row;
        }
        $image = $this->imageHelper->init($product, 'product_thumbnail_image')->getUrl();
        if ($product->getTypeId() === self::BUNDLE) {
            // never added, no price: both depend on the bundle options, which the quick order cannot pick
            $salable = (bool) $product->isSalable();
            return [
                'name' => (string) $product->getName(),
                'image' => $image,
                'salable' => $salable,
                'error' => (string) __('This product is ordered from its product page.'),
                'url' => $salable && $product->isVisibleInSiteVisibility() ? (string) $product->getProductUrl() : '',
            ] + $row;
        }
        if ($qty > 0) {
            try {
                $result = $quote->addProduct($product, $qty);
                $row['error'] = is_string($result) ? $result : '';
            } catch (LocalizedException $e) {
                $row['error'] = $e->getMessage();
            }
        }
        $price = $this->unitPrice($product, $qty);
        return [
            'name' => (string) $product->getName(),
            'image' => $image,
            'price' => $this->priceCurrency->format($price, false),
            'total' => $qty > 0 ? $this->priceCurrency->format($price * $qty, false) : '',
            'salable' => (bool) $product->isSalable(),
        ] + $row;
    }

    /**
     * Price of one unit when $qty are ordered: the final price, or the tier price that quantity reaches.
     *
     * @param Product $product
     * @param float $qty
     */
    private function unitPrice(Product $product, float $qty): float
    {
        $prices = $product->getPriceInfo();
        $unit = (float) $prices->getPrice('final_price')->getAmount()->getValue();
        $tiers = $prices->getPrice('tier_price');
        foreach ($tiers instanceof TierPriceInterface ? $tiers->getTierPriceList() : [] as $tier) {
            if ($tier['price_qty'] <= $qty) {
                $unit = min($unit, (float) $tier['price']->getValue());
            }
        }
        return $unit;
    }

    /**
     * Enabled product of the current website, or null.
     *
     * @param string $sku
     * @param bool $enabled false: also return a disabled product of the current website
     */
    private function find(string $sku, bool $enabled = true): ?Product
    {
        try {
            $product = $this->products->get($sku);
        } catch (NoSuchEntityException $e) {
            return null;
        }
        return $product instanceof Product
            && (!$enabled || (int) $product->getStatus() === Status::STATUS_ENABLED)
            && in_array($this->storeManager->getStore()->getWebsiteId(), $product->getWebsiteIds())
            ? $product
            : null;
    }
}
