<?php

namespace App\Services;

use App\Models\Book;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exports the whole book catalog (every book that isn't deleted, archived and
 * condemned ones included, with their status) as CSV, Excel (.xlsx) or PDF.
 */
class BookCatalogExporter
{
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    /** Column heading => how to read it from a book. */
    private function columns(): array
    {
        return [
            'Barcode'          => fn (Book $b) => $b->barcode,
            'Accession No.'    => fn (Book $b) => $b->accession_number,
            'Title'            => fn (Book $b) => $b->title,
            'Author'           => fn (Book $b) => $b->author,
            'Call No.'         => fn (Book $b) => $b->loc_number,
            'ISBN'             => fn (Book $b) => $b->isbn,
            'Publisher'        => fn (Book $b) => $b->publisher,
            'Year'             => fn (Book $b) => $b->publication_year,
            'Edition'          => fn (Book $b) => $b->edition,
            'Collection'       => fn (Book $b) => $b->collection,
            'Research Type'    => fn (Book $b) => $b->research_type ? ucfirst($b->research_type) : null,
            'Subject'          => fn (Book $b) => $b->subject,
            'Keywords'         => fn (Book $b) => $b->keywords,
            'Shelf Location'   => fn (Book $b) => $b->shelf_location,
            'Available Copies' => fn (Book $b) => (int) $b->copies,
            'On Loan'          => fn (Book $b) => (int) $b->on_loan_count,
            'Status'           => fn (Book $b) => $this->status($b),
            'Date Added'       => fn (Book $b) => $b->created_at?->format('Y-m-d'),
        ];
    }

    /** The shorter set that fits a landscape A4 page. */
    private const PDF_COLUMNS = ['Barcode', 'Title', 'Author', 'Call No.', 'Collection', 'Year', 'Available Copies', 'On Loan', 'Status'];

    public function download(string $format): Response
    {
        $filename = 'library-catalog-' . now('Asia/Manila')->format('Y-m-d');

        return match ($format) {
            'csv'  => $this->csv("{$filename}.csv"),
            'xlsx' => $this->xlsx("{$filename}.xlsx"),
            'pdf'  => $this->pdf("{$filename}.pdf"),
            default => throw new \InvalidArgumentException("Unsupported export format \"{$format}\"."),
        };
    }

    private function books()
    {
        return Book::query()
            ->withCount(['usages as on_loan_count' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('title')
            ->orderBy('id');
    }

    /** @return iterable<array<int, mixed>> one array of cell values per book */
    private function rows(): iterable
    {
        $columns = $this->columns();
        foreach ($this->books()->lazy(500) as $book) {
            yield array_map(fn ($read) => $read($book), array_values($columns));
        }
    }

    private function status(Book $book): string
    {
        if ($book->is_condemned || $book->status === 'condemned') {
            return 'Condemned';
        }

        return ucfirst($book->status ?: 'available');
    }

    private function csv(string $filename): Response
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens accented names (ñ, é) correctly
            fputcsv($out, array_keys($this->columns()));
            foreach ($this->rows() as $row) {
                fputcsv($out, array_map([$this, 'csvSafe'], $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Book data comes partly from imported spreadsheets, so a cell such as
     * "=HYPERLINK(...)" must not run as a formula when the CSV is opened.
     */
    private function csvSafe(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    private function xlsx(string $filename): Response
    {
        $path = tempnam(sys_get_temp_dir(), 'catalog') . '.xlsx';
        $writer = new XlsxWriter();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(
            array_keys($this->columns()),
            (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('800000')
        ));
        foreach ($this->rows() as $row) {
            // XLSX cells are written as typed values, never formulas, so no escaping is needed.
            $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
        }
        $writer->close();

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function pdf(string $filename): Response
    {
        $all = array_keys($this->columns());
        $keep = array_map(fn ($c) => array_search($c, $all, true), self::PDF_COLUMNS);

        $rows = Collection::make($this->rows())
            ->map(fn ($row) => array_map(fn ($i) => $row[$i], $keep));

        return Pdf::loadView('exports.book-catalog', [
            'headings'    => self::PDF_COLUMNS,
            'rows'        => $rows,
            'generatedAt' => now('Asia/Manila')->format('F d, Y h:i A'),
        ])
            ->setPaper('a4', 'landscape')
            ->setOption('isFontSubsettingEnabled', true) // embed only the letters used: ~1 MB smaller
            ->download($filename);
    }
}
