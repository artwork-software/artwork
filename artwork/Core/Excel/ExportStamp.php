<?php

namespace Artwork\Core\Excel;

use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeWriting;
use Maatwebsite\Excel\Sheet;
use Maatwebsite\Excel\Writer;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use WeakMap;

/**
 * Exportdatum für alle Tabellen-Exporte: jedes Blatt bekommt unter den Daten eine Zeile
 * „Exportdatum: …“. Greift zentral für alle Maatwebsite-Exporte (auch künftige), außer sie
 * tragen {@see WithoutExportStamp}.
 */
class ExportStamp
{
    private const DATE_FORMAT = 'd.m.Y H:i';

    /** @var WeakMap<Worksheet, true>|null */
    private static ?WeakMap $pendingSheets = null;

    public static function text(?string $locale = null): string
    {
        return __('export.date', [], $locale) . ': ' . now()->format(self::DATE_FORMAT);
    }

    /**
     * Blätter werden beim Abschluss nur vorgemerkt und erst unmittelbar vor dem Schreiben gestempelt:
     * so sehen eigene AfterSheet-Schritte der Exporte (Autofilter, Rahmen bis zur letzten Zeile)
     * die Zeile nicht.
     */
    public static function register(): void
    {
        Sheet::listen(AfterSheet::class, static function (AfterSheet $event): void {
            if ($event->getConcernable() instanceof WithoutExportStamp) {
                return;
            }

            self::$pendingSheets ??= new WeakMap();
            self::$pendingSheets[$event->sheet->getDelegate()] = true;
        });

        Writer::listen(BeforeWriting::class, static function (BeforeWriting $event): void {
            if (self::$pendingSheets === null || $event->getConcernable() instanceof WithoutExportStamp) {
                return;
            }

            foreach ($event->writer->getDelegate()->getAllSheets() as $worksheet) {
                if (isset(self::$pendingSheets[$worksheet])) {
                    unset(self::$pendingSheets[$worksheet]);
                    self::stampWorksheet($worksheet);
                }
            }
        });
    }

    /**
     * Schreibt das Exportdatum mit einer Leerzeile Abstand unter die Daten. Die Zeile wird über
     * die Tabellenbreite verbunden, damit sie die automatische Breite der ersten Spalte nicht aufzieht.
     */
    public static function stampWorksheet(Worksheet $worksheet, ?string $locale = null): void
    {
        $row = $worksheet->getHighestDataRow() + 2;
        $lastColumn = $worksheet->getHighestDataColumn();

        $worksheet->setCellValueExplicit('A' . $row, self::text($locale), DataType::TYPE_STRING);
        $worksheet->getStyle('A' . $row)->getFont()->setItalic(true)->setBold(false);
        $worksheet->getStyle('A' . $row)->getAlignment()->setWrapText(false);

        if ($lastColumn !== 'A') {
            $worksheet->mergeCells('A' . $row . ':' . $lastColumn . $row);
        }
    }
}
