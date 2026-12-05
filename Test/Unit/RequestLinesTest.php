<?php
declare(strict_types=1);

namespace MageOS\QuickOrder\Test\Unit;

use MageOS\QuickOrder\Model\LineParser;
use MageOS\QuickOrder\Model\OrderLines;
use MageOS\QuickOrder\Model\RequestLines;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\File\UploaderFactory;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests how the quick order form is read.
 */
class RequestLinesTest extends TestCase
{
    /**
     * A file PHP refused is reported instead of being ignored; no file at all is fine.
     *
     * @param int $error
     * @param string|null $message
     */
    #[DataProvider('uploadErrors')]
    public function testRefusedUploadIsReported(int $error, ?string $message): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([['lines', null, "A,2\nB,abc"]]);
        $request->method('getFiles')->willReturn(['name' => 'lines.csv', 'tmp_name' => '', 'error' => $error]);
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $this->createStub(OrderLines::class)
        );

        if ($message !== null) {
            $this->expectException(LocalizedException::class);
            $this->expectExceptionMessage($message);
        }
        // an invalid quantity stays in the lines, with a quantity of 0
        $this->assertSame(['A' => 2.0, 'B' => 0.0], array_map('floatval', $lines->get()));
    }

    /**
     * @return array<string, array{int, string|null}>
     */
    public static function uploadErrors(): array
    {
        return [
            'no file' => [UPLOAD_ERR_NO_FILE, null],
            'over upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, 'The CSV file is too large.'],
            'partial upload' => [UPLOAD_ERR_PARTIAL, 'The file could not be uploaded. Please try again.'],
        ];
    }

    /**
     * The lines of the order picked add up with the typed ones and the table rows; listed matrices come back.
     */
    public function testOrderLinesAddUpWithTheForm(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([
            ['lines', null, 'A,1'],
            ['order', null, '42'],
            ['rows', null, [['sku' => 'B', 'qty' => '2'], ['sku' => 'C', 'qty' => '0']]],
            ['matrix', null, ['GROUPED', ' ', ['not a string']]],
        ]);
        $request->method('getFiles')->willReturn(null);
        $orderLines = $this->createStub(OrderLines::class);
        $orderLines->method('get')->willReturnMap([[42, ['A' => 2.0, 'B' => 1.0, 'D' => 3.0]]]);
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $orderLines
        );

        $this->assertSame(['A' => 3.0, 'B' => 3.0, 'D' => 3.0, 'GROUPED' => 1.0], $lines->get(true));
        $this->assertSame(['GROUPED'], $lines->matrices());
    }

    /**
     * Adding to the cart keeps a table row set to 0, to report it; matrix cells left at 0 and empty rows are dropped.
     */
    public function testRowSetToZeroIsKeptWhenAddingToTheCart(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([
            ['rows', null, [['sku' => 'A', 'qty' => '0'], ['sku' => '', 'qty' => '2'], ['sku' => 'B', 'qty' => '2']]],
            ['cells', null, [
                ['sku' => 'V1', 'qty' => ''],
                ['sku' => 'V2', 'qty' => '0'],
                ['sku' => 'V3', 'qty' => '1'],
            ]],
        ]);
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $this->createStub(OrderLines::class)
        );

        $this->assertSame(['A' => 0.0, 'B' => 2.0, 'V3' => 1.0], $lines->get());
        // the preview drops it: that is how a line is removed
        $this->assertSame(['B' => 2.0, 'V3' => 1.0], $lines->get(true));
    }

    /**
     * Removing the last line of a preview (quantity set to 0) gives the empty form back, without an error.
     */
    public function testRemovingTheLastPreviewedLineIsNotAnError(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([['rows', null, [['sku' => 'A', 'qty' => '0']]]]);
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $this->createStub(OrderLines::class)
        );

        $this->assertSame([], $lines->get(true));
    }

    /**
     * Clearing every SKU of a previewed table gives the empty form back, like setting their quantity to 0.
     */
    public function testClearingTheLastPreviewedSkuIsNotAnError(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([
            ['previewed', null, '1'],
            ['rows', null, [['sku' => '', 'qty' => '2']]],
        ]);
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $this->createStub(OrderLines::class)
        );

        $this->assertSame([], $lines->get(true));
        $this->expectExceptionMessage('Please enter at least one SKU.');
        $lines->get();
    }

    /**
     * A refused form comes back as typed: rows with a SKU, even at 0, and matrix cells with a quantity.
     */
    public function testTypedRowsComeBack(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([
            ['lines', null, 'A,1'],
            ['rows', null, [['sku' => ' B ', 'qty' => '0'], ['sku' => '', 'qty' => '1'], 'not a row']],
            ['cells', null, [['sku' => 'V1', 'qty' => ''], ['sku' => 'V2', 'qty' => '3']]],
        ]);
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $this->createStub(OrderLines::class)
        );

        $this->assertSame([['sku' => 'B', 'qty' => 0.0], ['sku' => 'V2', 'qty' => 3.0]], $lines->typed());
        $this->assertSame('A,1', $lines->text());
    }

    /**
     * A form without any SKU, previewed or added to the cart, says so instead of showing an empty table.
     *
     * @param bool $preview
     */
    #[DataProvider('actions')]
    public function testEmptyFormIsReported(bool $preview): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([
            ['lines', null, " \n"],
            ['rows', null, [['sku' => '', 'qty' => '1']]],
        ]);
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $this->createStub(OrderLines::class)
        );

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Please enter at least one SKU.');
        $lines->get($preview);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function actions(): array
    {
        return ['preview' => [true], 'add to cart' => [false]];
    }

    /**
     * An order the customer may not use stops the whole form with its message.
     */
    public function testRefusedOrderIsReported(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getParam')->willReturnMap([['order', null, '42']]);
        $orderLines = $this->createStub(OrderLines::class);
        $orderLines->method('get')->willThrowException(new LocalizedException(__('This order cannot be found.')));
        $lines = new RequestLines(
            $request,
            new LineParser(),
            $this->createStub(UploaderFactory::class),
            $this->createStub(File::class),
            $orderLines
        );

        $this->expectExceptionMessage('This order cannot be found.');
        $lines->get();
    }
}
