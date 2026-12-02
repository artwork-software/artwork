<?php

namespace Artwork\Modules\AiAssistant\Services;

use Artwork\Core\FileHandling\Naming\DownloadFileName;
use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Modules\AiAssistant\DTOs\AiExportData;
use Artwork\Modules\AiAssistant\Exports\AiTableExport;
use Artwork\Modules\AiAssistant\Models\AiExport;
use Artwork\Modules\AiAssistant\Support\AiExportCell;
use Artwork\Modules\User\Models\User;
use Barryvdh\Snappy\PdfWrapper;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel;

/**
 * Rendert eine Tabelle aus der KI-Bar als PDF (core-ai-event-stats-exports) — gleiche Technik wie die
 * Kalender-Exporte (Snappy/wkhtmltopdf, Blade unter resources/views/pdf, StoredFileName) — oder als
 * XLSX (maatwebsite/excel) bzw. CSV (core-ai-export-formats).
 *
 * CSV: UTF-8 mit BOM, Trenner `;`, Zeilenende CRLF — so oeffnet das deutsche Excel die Datei richtig.
 * Titel, Untertitel und Notiz stehen nur im PDF und (Titel/Untertitel) im XLSX, nicht in der CSV.
 *
 * Anders als dort wird die Datei nach dem Download nicht geloescht: der Link steht in der Historie
 * der Bar und soll bis zum Ablauf funktionieren. Aufraeumen macht ai:purge-exports.
 *
 * Kontingente (config ai.export_max_*): je Person faellt ueber der Grenze der aelteste Export weg;
 * ist der Gesamtbestand voll, wird kein neuer Export mehr geschrieben.
 */
class AiExportService
{
    public const FORMATS = ['pdf', 'xlsx', 'csv'];

    public const MIME_TYPES = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
    ];

    public function __construct(
        private readonly PdfWrapper $pdf,
        private readonly FilesystemManager $files,
        private readonly Excel $excel,
    ) {
    }

    /**
     * @param list<string> $columns
     * @param list<list<string>> $rows
     */
    public function create(
        User $user,
        string $title,
        ?string $subtitle,
        ?string $note,
        array $columns,
        array $rows,
        string $format = 'pdf'
    ): AiExportData {
        $this->ensureTotalQuotaLeft();

        $file = StoredFileName::forGenerated($format);
        $path = AiExport::DIRECTORY . '/' . $file;

        if ($this->files->directoryMissing(AiExport::DIRECTORY)) {
            $this->files->makeDirectory(AiExport::DIRECTORY);
        }

        $timezone = (string) config('app.timezone');

        match ($format) {
            'xlsx' => $this->excel->store(new AiTableExport($title, $subtitle, $columns, $rows), $path),
            'csv' => $this->files->put($path, self::csv($columns, $rows)),
            default => $this->pdf->loadView('pdf.ai-table', [
                'title' => $title,
                'subtitle' => $subtitle,
                'note' => $note,
                'columns' => $columns,
                'rows' => $rows,
                'createdAt' => now($timezone)->format('d.m.Y H:i'),
                'createdBy' => $user->full_name,
            ])
                ->setPaper('a4', count($columns) > 5 ? 'landscape' : 'portrait')
                ->save($this->files->path($path)),
        };

        $export = AiExport::query()->create([
            'user_id' => $user->id,
            'file' => $file,
            'title' => $title,
            'row_count' => count($rows),
            'size_bytes' => $this->files->exists($path) ? (int) $this->files->size($path) : 0,
            'expires_at' => now()->addDays((int) config('ai.export_retention_days')),
        ]);

        $this->pruneOverUserQuota($user, $export);

        return new AiExportData(
            id: $export->id,
            url: route('ai.exports.download', ['export' => $export->id], false),
            filename: self::filename($title, $format),
            row_count: $export->row_count,
            expires_at: $export->expires_at->copy()->setTimezone($timezone)->toIso8601String(),
            format: $format,
            mime_type: self::MIME_TYPES[$format] ?? self::MIME_TYPES['pdf'],
        );
    }

    /**
     * Lehnt einen neuen Export ab, wenn alle gespeicherten Exporte zusammen die Gesamtgrenze erreicht haben.
     *
     * @throws ValidationException
     */
    private function ensureTotalQuotaLeft(): void
    {
        $maxBytes = (int) config('ai.export_max_bytes_total');

        if ($maxBytes > 0 && (int) AiExport::query()->sum('size_bytes') >= $maxBytes) {
            throw ValidationException::withMessages([
                'rows' => 'Der Speicher fuer Exporte ist voll. Bitte spaeter erneut versuchen.',
            ]);
        }
    }

    /**
     * Haelt Anzahl und Groesse der Exporte einer Person unter der Grenze: der neue Export bleibt,
     * die aeltesten fallen samt Datei weg.
     */
    private function pruneOverUserQuota(User $user, AiExport $keep): void
    {
        $maxCount = max(1, (int) config('ai.export_max_per_user'));
        $maxBytes = (int) config('ai.export_max_bytes_per_user');

        $count = 1;
        $bytes = $keep->size_bytes;

        $olderExports = AiExport::query()
            ->where('user_id', $user->id)
            ->whereKeyNot($keep->id)
            ->orderByDesc('created_at')
            ->get(['id', 'file', 'size_bytes', 'created_at']);

        foreach ($olderExports as $export) {
            if ($count < $maxCount && ($maxBytes <= 0 || $bytes + $export->size_bytes <= $maxBytes)) {
                $count++;
                $bytes += $export->size_bytes;

                continue;
            }

            $this->files->delete($export->storagePath());
            $export->delete();
        }
    }

    public static function filename(string $title, string $format = 'pdf'): string
    {
        return (DownloadFileName::sanitize($title) ?? 'artwork-export') . '.' . $format;
    }

    /**
     * @param list<string> $columns
     * @param list<list<string>> $rows
     */
    public static function csv(array $columns, array $rows): string
    {
        $line = static fn (array $cells): string => implode(';', array_map(
            static function (string $cell): string {
                $value = AiExportCell::safe($cell);

                return preg_match('/[;"\r\n]/', $value) === 1
                    ? '"' . str_replace('"', '""', $value) . '"'
                    : $value;
            },
            $cells
        )) . "\r\n";

        return "\u{FEFF}" . $line($columns) . implode('', array_map($line, $rows));
    }
}
