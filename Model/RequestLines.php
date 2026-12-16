<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Model;

use Exception;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\File\UploaderFactory;
use Magento\Framework\Filesystem\Driver\File;

/**
 * Reads the quick order form: pasted lines, uploaded CSV file, past order and preview table rows.
 */
class RequestLines
{
    private const MAX_LINES = 200;
    private const MAX_FILE_SIZE = 1048576;

    /**
     * @param Request $request
     * @param LineParser $parser
     * @param UploaderFactory $uploaderFactory
     * @param File $fileDriver
     * @param OrderLines $orderLines
     */
    public function __construct(
        private readonly Request $request,
        private readonly LineParser $parser,
        private readonly UploaderFactory $uploaderFactory,
        private readonly File $fileDriver,
        private readonly OrderLines $orderLines
    ) {
    }

    /**
     * Quantities by SKU from the "lines" text, "csv" file, "order" picked, preview table "rows" and matrix "cells".
     *
     * Rows and cells with an empty SKU are dropped, and so are cells that are not a quantity above 0.
     * A row whose quantity is not above 0 is dropped by a preview, which is how a line is removed; when adding to
     * the cart, it keeps a quantity of 0, like a typed or uploaded line whose quantity is invalid, for the caller
     * to report.
     *
     * @param bool $preview for a preview: drop rows set to 0, and also return the configurable and grouped SKUs
     * whose matrix is displayed ("matrix")
     * @return array<int|string, float> empty only for a preview whose last rows were removed
     * @throws LocalizedException when the form has no SKU, too many SKUs, or a file or order that is refused
     */
    public function get(bool $preview = false): array
    {
        $text = $this->text();
        $file = $this->request->getFiles('csv');
        // PHP refused the file (upload_max_filesize, partial upload...): say so instead of ignoring it
        $error = (int) ($file['error'] ?? UPLOAD_ERR_OK);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new LocalizedException(__('The CSV file is too large.'));
        }
        if ($error !== UPLOAD_ERR_OK && $error !== UPLOAD_ERR_NO_FILE) {
            throw new LocalizedException(__('The file could not be uploaded. Please try again.'));
        }
        if (!empty($file['tmp_name'])) {
            try {
                $uploader = $this->uploaderFactory->create(['fileId' => 'csv']);
                $uploader->setAllowedExtensions(['csv', 'txt']);
                $allowed = $uploader->checkAllowedExtension($uploader->getFileExtension());
            } catch (Exception $e) {
                $allowed = false;
            }
            if (!$allowed) {
                throw new LocalizedException(__('Please upload a .csv or .txt file.'));
            }
            if ($file['size'] > self::MAX_FILE_SIZE) {
                throw new LocalizedException(__('The CSV file is too large.'));
            }
            $text .= "\n" . $this->fileDriver->fileGetContents($file['tmp_name']);
        }

        $lines = $this->parser->parse($text);
        $order = $this->request->getParam('order');
        if (is_string($order) && ctype_digit($order) && (int) $order > 0) {
            foreach ($this->orderLines->get((int) $order) as $sku => $qty) {
                $lines[$sku] = ($lines[$sku] ?? 0) + $qty;
            }
        }
        $invalid = [];
        $removed = false;
        foreach (['rows', 'cells'] as $param) {
            foreach ((array) $this->request->getParam($param) as $row) {
                $sku = is_array($row) && is_string($row['sku'] ?? null) ? trim($row['sku']) : '';
                $qty = is_array($row) && is_numeric($row['qty'] ?? null) ? (float) $row['qty'] : 0;
                if ($sku !== '' && $qty > 0) {
                    $lines[$sku] = ($lines[$sku] ?? 0) + $qty;
                } elseif ($sku !== '' && $param === 'rows' && !$preview) {
                    $lines[$sku] ??= 0.0; // keeps the row in its place
                    $invalid[$sku] = 0.0;
                } elseif ($sku !== '' && $param === 'rows') {
                    $removed = true;
                }
            }
        }
        $lines = array_replace($lines, $invalid);
        if ($preview) {
            $lines += array_fill_keys($this->matrices(), 1.0);
        }
        // a previewed table whose SKUs were all cleared, or set to 0, gives the empty form back
        if (!$lines && ($removed || ($preview && $this->previewed()))) {
            return [];
        }
        if (!$lines) {
            throw new LocalizedException(__('Please enter at least one SKU.'));
        }
        if (count($lines) > self::MAX_LINES) {
            throw new LocalizedException(__('Please order at most %1 SKUs at a time.', self::MAX_LINES));
        }
        return $lines;
    }

    /**
     * Whether the form was posted from a table that had been previewed.
     */
    public function previewed(): bool
    {
        return (bool) $this->request->getParam('previewed');
    }

    /**
     * The "lines" text as typed.
     */
    public function text(): string
    {
        $text = $this->request->getParam('lines');
        return is_string($text) ? $text : '';
    }

    /**
     * The table rows and matrix cells as typed, to show the form again when it is refused.
     *
     * @return array<int, array{sku: string, qty: float}>
     */
    public function typed(): array
    {
        $typed = [];
        foreach (['rows', 'cells'] as $param) {
            foreach ((array) $this->request->getParam($param) as $row) {
                $sku = is_array($row) && is_string($row['sku'] ?? null) ? trim($row['sku']) : '';
                $qty = is_array($row) && is_numeric($row['qty'] ?? null) ? (float) $row['qty'] : 0.0;
                if ($sku !== '' && ($param === 'rows' || $qty > 0)) {
                    $typed[] = ['sku' => $sku, 'qty' => $qty];
                }
            }
        }
        return $typed;
    }

    /**
     * Configurable and grouped SKUs whose matrix is displayed in the preview table ("matrix").
     *
     * @return string[]
     */
    public function matrices(): array
    {
        $skus = [];
        foreach ((array) $this->request->getParam('matrix') as $sku) {
            if (is_string($sku) && trim($sku) !== '') {
                $skus[] = trim($sku);
            }
        }
        return $skus;
    }
}
