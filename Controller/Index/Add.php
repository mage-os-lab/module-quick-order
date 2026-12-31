<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Controller\Index;

use MageOS\QuickOrder\Model\Access;
use MageOS\QuickOrder\Model\FormPage;
use MageOS\QuickOrder\Model\Preview;
use MageOS\QuickOrder\Model\RequestLines;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Cart;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;

/**
 * Adds the posted SKU lines, uploaded CSV file and preview table rows to the cart.
 *
 * A product with required options (configurable...) is refused with the cart's message: its variants are ordered
 * through the preview's matrix. Bundles are never added.
 */
class Add implements HttpPostActionInterface
{
    /**
     * @param RequestLines $lines
     * @param ProductRepositoryInterface $products
     * @param Cart $cart
     * @param ManagerInterface $messages
     * @param RedirectFactory $redirectFactory
     * @param Access $access
     * @param Preview $preview
     * @param FormPage $formPage
     */
    public function __construct(
        private readonly RequestLines $lines,
        private readonly ProductRepositoryInterface $products,
        private readonly Cart $cart,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirectFactory,
        private readonly Access $access,
        private readonly Preview $preview,
        private readonly FormPage $formPage
    ) {
    }

    /**
     * Add every valid line, then go to the cart; refused lines come back in the table, with the cart's error.
     */
    public function execute()
    {
        $this->access->check();
        $redirect = $this->redirectFactory->create();
        try {
            $lines = $this->lines->get();
        } catch (LocalizedException $e) {
            $this->messages->addErrorMessage($e->getMessage());
            // shows the form again rather than redirecting, which would empty it
            return $this->formPage->create(
                $this->lines->typed(),
                $this->lines->text(),
                $this->lines->previewed()
            );
        }

        $added = 0;
        $refused = $errors = [];
        foreach ($lines as $sku => $qty) {
            try {
                if ($qty <= 0) {
                    throw new LocalizedException(__('Please enter a quantity greater than 0.'));
                }
                $product = $this->products->get((string) $sku);
                if (!$product instanceof Product) {
                    throw new LocalizedException(__('Unknown SKU.'));
                }
                if ($product->getTypeId() === Preview::BUNDLE) {
                    throw new LocalizedException(__('This product is ordered from its product page.'));
                }
                $this->addToCart($product, $qty);
                $added++;
            } catch (LocalizedException $e) {
                $refused[$sku] = $qty;
                $errors[$sku] = $e->getMessage();
            }
        }
        if ($added) {
            $this->cart->save();
            $this->messages->addSuccessMessage(__('%1 product(s) added to your cart.', $added));
        }
        if (!$refused) {
            return $redirect->setPath('checkout/cart');
        }
        try {
            $rows = $this->preview->build($refused, $errors);
        } catch (LocalizedException $e) {
            $this->messages->addErrorMessage($e->getMessage());
            return $redirect->setPath('quickorder');
        }
        $this->messages->addErrorMessage(
            __('%1 line(s) could not be added. Fix them below, then add them to the cart again.', count($refused))
        );
        return $this->formPage->create($rows);
    }

    /**
     * Add a product, or leave the cart as it was when it is refused.
     *
     * The cart adds the quantity to the item it already holds and, when the total is refused, removes that item
     * altogether. Saving the other lines would then make the customer lose what was in the cart before.
     *
     * @param Product $product
     * @param float $qty
     * @throws LocalizedException when the cart refuses the product
     */
    private function addToCart(Product $product, float $qty): void
    {
        /** @var Quote $quote */
        $quote = $this->cart->getQuote();
        $giftMessageId = $quote->getData('gift_message_id');
        $kept = [];
        /** @var Item $item */
        foreach ($quote->getItemsCollection() as $item) {
            if (!$item->isDeleted()) {
                $kept[] = [$item, (float) $item->getQty()];
            }
        }
        try {
            $this->cart->addProduct($product, ['qty' => $qty]);
        } catch (LocalizedException $e) {
            $items = $quote->getItemsCollection();
            foreach ($kept as [$item, $itemQty]) {
                if (!in_array($item, $items->getItems(), true)) {
                    // added by a previous line and not saved yet: taken out of the collection, not marked as deleted
                    $items->addItem($item);
                }
                if ($item->isDeleted() || (float) $item->getQty() !== $itemQty) {
                    $item->isDeleted(false);
                    $item->setQty($itemQty);
                }
            }
            // removing the only item also drops the gift message of the cart
            $quote->setData('gift_message_id', $giftMessageId);
            throw $e;
        }
    }
}
