<?php

namespace App\Services;

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use App\Models\Book;
use App\Services\QrCryptoService;
use Exception;

class ReceiptPrinterService
{
    protected ?string $printerName = null;

    public function __construct(?string $printerName = null)
    {
        $this->printerName = $printerName;
    }

    /**
     * Returns a connected Printer instance based on configuration.
     *
     * Supported connections:
     * - Windows / USB Shared: PRINTER_CONNECTION=windows (uses PRINTER_NAME, e.g. 'POS58', 'POS-58', 'smb://localhost/POS58')
     * - Network: PRINTER_CONNECTION=network (uses PRINTER_IP and PRINTER_PORT, e.g. 192.168.1.200:9100)
     * - File / Dummy: PRINTER_CONNECTION=file (writes to PRINTER_FILE, useful for debugging)
     *
     * @throws Exception if the printer cannot be opened.
     */
    protected function getPrinter(): Printer
    {
        $connectionType = strtolower(config('services.printer.connection', env('PRINTER_CONNECTION', 'windows')));
        $printerName    = config('services.printer.name', env('PRINTER_NAME', $this->printerName ?: 'POS58'));
        $printerIp      = config('services.printer.ip', env('PRINTER_IP'));
        $printerPort    = (int) config('services.printer.port', env('PRINTER_PORT', 9100));

        try {
            if ($connectionType === 'network' || (!empty($printerIp) && $connectionType !== 'windows' && $connectionType !== 'file')) {
                if (empty($printerIp)) {
                    throw new Exception("PRINTER_IP is not configured in .env for network printing.");
                }
                $connector = new NetworkPrintConnector($printerIp, $printerPort, 3);
            } elseif ($connectionType === 'file') {
                $filePath = config('services.printer.file', env('PRINTER_FILE', storage_path('logs/escpos-print.raw')));
                $dir = dirname($filePath);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $connector = new FilePrintConnector($filePath);
            } else {
                // Windows print connector: handles shared printer name (e.g. 'POS58', 'smb://localhost/POS58', 'LPT1')
                $connector = new WindowsPrintConnector($printerName);
            }

            return new Printer($connector);
        } catch (\Throwable $e) {
            throw new Exception("Unable to connect to thermal printer [{$connectionType}/{$printerName}]: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Safely execute a print job and always close the printer.
     *
     * @param callable $callback receives Printer instance
     * @throws \Throwable
     */
    protected function printSafely(callable $callback): void
    {
        $printer = null;
        try {
            $printer = $this->getPrinter();
            $callback($printer);
        } finally {
            if ($printer !== null) {
                $printer->close();
            }
        }
    }

    /**
     * Sanitize and transliterate text for ESC/POS ASCII/CP437 printing.
     */
    protected function sanitizeText(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $replacements = [
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{2014}" => '-',
            "\u{2013}" => '-',
            "\u{2026}" => '...',
        ];
        $text = strtr($text, $replacements);

        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        return $converted !== false ? $converted : $text;
    }

    /**
     * Print QR labels for a batch of books using ESC/POS commands.
     *
     * @param array $bookIds
     * @return int Number of labels printed
     * @throws Exception
     */
    public function printBookLabelsBatch(array $bookIds): int
    {
        if (empty($bookIds)) {
            return 0;
        }

        $books = Book::whereIn('id', $bookIds)
            ->where('status', '!=', 'condemned')
            ->where('is_condemned', false)
            ->get();
        if ($books->isEmpty()) {
            throw new Exception("None of the selected books are available for printing (Condemned books cannot be printed).");
        }

        // Print all labels within a single printer session, slicing between labels
        $this->printSafely(function (Printer $printer) use ($books) {
            foreach ($books as $book) {
                $this->printBookLabelEscpos($printer, $book);
            }
        });

        return $books->count();
    }

    /**
     * Print one QR label per physical copy (each encodes COPY:{id} and shows
     * the copy's own accession and call number). Condemned titles/copies are skipped.
     */
    public function printCopyLabelsBatch(array $copyIds): int
    {
        $copies = \App\Models\BookCopy::with('book')
            ->whereIn('id', $copyIds)
            ->whereNotIn('status', ['condemned', 'lost', 'withdrawn'])
            ->whereHas('book', fn ($q) => $q->where('status', '!=', 'condemned')->where('is_condemned', false))
            ->orderBy('book_id')->orderBy('copy_number')
            ->get();
        if ($copies->isEmpty()) {
            throw new Exception("None of the selected copies can be printed (condemned, lost or withdrawn).");
        }

        $this->printSafely(function (Printer $printer) use ($copies) {
            foreach ($copies as $copy) {
                $this->printBookLabelEscpos($printer, $copy->book, $copy);
            }
        });

        return $copies->count();
    }

    /**
     * Format and send ESC/POS commands for a single book label.
     */
    public function printBookLabelEscpos(Printer $printer, Book $book, ?\App\Models\BookCopy $copy = null): void
    {
        // 1. Header: Centered & Bold
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("PUPSJ LIBRIS NEXUS\n");

        // 2. Subtitle: Non-bold, then feed 1 line
        $printer->setEmphasis(false);
        $printer->text($this->sanitizeText("Polytechnic University of the Philippines — San Juan") . "\n");
        $printer->feed(1);

        // 3. Middle Section: Center the QR Code (size 4 for 58mm width)
        $payload = $copy ? $copy->qrPayload() : QrCryptoService::encrypt('BOOK:' . $book->id);
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->qrCode($payload, Printer::QR_ECLEVEL_M, 4);
        $printer->feed(1);

        // Print Title, Author, Accession number below QR (Left-aligned)
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->setEmphasis(true);
        $title = $this->sanitizeText($book->title ?? 'Untitled');
        $printer->text($title . "\n");
        $printer->setEmphasis(false);

        if (!empty($book->author)) {
            $author = $this->sanitizeText($book->author);
            $printer->text("By: " . $author . "\n");
        }

        $accession  = $copy ? $copy->accession_number : $book->accession_number;
        $callNumber = $copy ? $copy->call_number : $book->loc_number;
        if (!empty($accession)) {
            $printer->text("ACC: " . $this->sanitizeText($accession) . "\n");
        }

        if (!empty($callNumber)) {
            $printer->text("CALL: " . $this->sanitizeText($callNumber) . "\n");
        }
        $printer->feed(1);

        // 4. Footer: Centered
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("Scan at Kiosk for instant borrow / return\n");
        $printer->feed(2);

        // 5. Slice paper
        $printer->cut();
    }

    public function testPlainText(): void
    {
        $this->printSafely(function (Printer $printer) {
            $printer->text("Hello from web!\n");
            $printer->cut();
        });
    }

    public function printBookLabel(string $barcode, string $title, string $author): void
    {
        $this->printSafely(function (Printer $printer) use ($barcode, $title, $author) {
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setTextSize(1, 2);
            $printer->text("PUPSJ Libris\n");

            $printer->setTextSize(1, 1);
            $printer->text("-------------------------------\n");
            $printer->text("{$title}\n");
            $printer->text("By: {$author}\n\n");

            $printer->qrCode($barcode, Printer::QR_ECLEVEL_L, 8);

            $printer->text("-------------------------------\n");
            $printer->text(date('Y-m-d H:i') . "\n");
            $printer->cut();
        });
    }

    public function printStudentCard(string $studentNumber, string $name, string $course, string $barcode): void
    {
        $this->printSafely(function (Printer $printer) use ($studentNumber, $name, $course, $barcode) {
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setTextSize(1, 2);
            $printer->text("PUPSJ Libris\n");
            $printer->text("Student ID Card\n\n");

            $printer->setTextSize(1, 1);
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->text("Name: {$name}\n");
            $printer->text("S/N:  {$studentNumber}\n");
            $printer->text("Course: {$course}\n\n");

            $printer->setBarcodeHeight(50);
            $printer->setBarcodeWidth(2);
            $printer->barcode($barcode, Printer::BARCODE_CODE128);
           
            $printer->cut();
        });
    }

    public function printTransactionReceipt(string $studentName, string $bookTitle, string $action, string $date): void
    {
        $this->printSafely(function (Printer $printer) use ($studentName, $bookTitle, $action, $date) {
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setTextSize(1, 2);
            $printer->text("PUPSJ Libris\n");
            $printer->text("Transaction Receipt\n\n");

            $printer->setTextSize(1, 1);
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->text("-------------------------------\n");
            $printer->text("Action:   " . strtoupper($action) . "\n");
            $printer->text("Student:  {$studentName}\n");
            $printer->text("Book:     {$bookTitle}\n");
            $printer->text("Date:     {$date}\n");
            $printer->text("-------------------------------\n");
            $printer->cut();
        });
    }
}
