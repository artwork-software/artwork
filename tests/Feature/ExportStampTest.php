<?php

namespace Tests\Feature;

use Artwork\Core\Excel\ExportStamp;
use Artwork\Core\Excel\WithoutExportStamp;
use Artwork\Modules\Project\Exports\ProjectContentExcelWriter;
use Artwork\Modules\Project\Exports\ProjectContentWordWriter;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/**
 * Exportdatum in Tabellen- und Word-Exporten: zentral für alle Excel-Exporte, einzeln für
 * die direkt geschriebenen Dateien.
 */
final class ExportStampTest extends TestCase
{
    private const STAMP = 'Export date: 14.12.2026 09:30';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:30:00');
    }

    #[Test]
    public function every_excel_export_gets_the_export_date_below_its_data(): void
    {
        $sheet = $this->spreadsheet(Excel::raw($this->plainExport(), ExcelFormat::XLSX))->getActiveSheet();

        $this->assertSame('Value', $sheet->getCell('B2')->getValue());
        $this->assertNull($sheet->getCell('A3')->getValue());
        $this->assertSame(self::STAMP, $sheet->getCell('A4')->getValue());
        $this->assertSame(['A4:B4' => 'A4:B4'], $sheet->getMergeCells());
    }

    #[Test]
    public function the_text_follows_the_language(): void
    {
        $this->assertSame('Exportdatum: 14.12.2026 09:30', ExportStamp::text('de'));
    }

    #[Test]
    public function exports_marked_without_stamp_stay_untouched(): void
    {
        $export = new class implements FromArray, WithoutExportStamp {
            /**
             * @return array<int, array<int, string>>
             */
            public function array(): array
            {
                return [['Name', 'Value']];
            }
        };

        $this->assertStringNotContainsString('Export date', Excel::raw($export, ExcelFormat::CSV));

        $sheet = $this->spreadsheet(Excel::raw($export, ExcelFormat::XLSX))->getActiveSheet();
        $this->assertSame(1, $sheet->getHighestDataRow());
    }

    #[Test]
    public function single_sheets_of_a_workbook_can_opt_out(): void
    {
        $data = $this->plainExport();
        $info = new class implements FromArray, WithoutExportStamp {
            /**
             * @return array<int, array<int, string>>
             */
            public function array(): array
            {
                return [['Created at', 'today']];
            }
        };
        $workbook = new class ([$info, $data]) implements WithMultipleSheets {
            /**
             * @param array<int, object> $sheets
             */
            public function __construct(private readonly array $sheets)
            {
            }

            /**
             * @return array<int, object>
             */
            public function sheets(): array
            {
                return $this->sheets;
            }
        };

        $spreadsheet = $this->spreadsheet(Excel::raw($workbook, ExcelFormat::XLSX));

        $this->assertSame(1, $spreadsheet->getSheet(0)->getHighestDataRow());
        $this->assertSame(self::STAMP, $spreadsheet->getSheet(1)->getCell('A4')->getValue());
    }

    #[Test]
    public function own_after_sheet_steps_of_an_export_do_not_see_the_stamp(): void
    {
        $export = new class implements FromArray, WithEvents {
            /**
             * @return array<int, array<int, string>>
             */
            public function array(): array
            {
                return [['Name', 'Value'], ['Row', 'Value']];
            }

            /**
             * @return array<class-string, callable>
             */
            public function registerEvents(): array
            {
                return [
                    AfterSheet::class => static function (AfterSheet $event): void {
                        $sheet = $event->sheet->getDelegate();
                        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
                    },
                ];
            }
        };

        $sheet = $this->spreadsheet(Excel::raw($export, ExcelFormat::XLSX))->getActiveSheet();

        $this->assertSame('A1:B2', $sheet->getAutoFilter()->getRange());
        $this->assertSame(self::STAMP, $sheet->getCell('A4')->getValue());
    }

    #[Test]
    public function project_content_excel_carries_the_export_date(): void
    {
        $path = (new ProjectContentExcelWriter())->write(['Name', 'Text'], [['Projekt', 'Inhalt']]);
        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        $this->assertSame('Projekt', $sheet->getCell('A2')->getValue());
        $this->assertSame(self::STAMP, $sheet->getCell('A4')->getValue());
        $this->assertSame('A1:B2', $sheet->getAutoFilter()->getRange());
    }

    #[Test]
    public function project_content_word_carries_the_export_date_in_the_footer(): void
    {
        $path = (new ProjectContentWordWriter())->write([
            [['title' => 'Name', 'show_label' => true, 'value' => 'Projekt']],
        ]);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $footer = (string) $zip->getFromName('word/footer1.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString(self::STAMP, $footer);
    }

    private function plainExport(): FromArray
    {
        return new class implements FromArray {
            /**
             * @return array<int, array<int, string>>
             */
            public function array(): array
            {
                return [['Name', 'Value'], ['Row', 'Value']];
            }
        };
    }

    private function spreadsheet(string $binary): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'export-stamp-');
        file_put_contents($path, $binary);
        $spreadsheet = IOFactory::createReader('Xlsx')->load($path);
        @unlink($path);

        return $spreadsheet;
    }
}
