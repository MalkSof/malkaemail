<?php

namespace App\Contacts;

use RuntimeException;

/**
 * Reads a CSV that is already UTF-8 without BOM (see toUtf8).
 */
class CsvFile
{
    public const MAX_COLUMNS = 100;

    /** @param resource $handle */
    private function __construct(private $handle, private string $delimiter) {}

    public static function open(string $path, string $delimiter): self
    {
        $handle = fopen($path, 'rb');

        return new self($handle !== false ? $handle : throw new RuntimeException('Cannot read the CSV.'), $delimiter);
    }

    /** Spreadsheets save CSV files as UTF-8, UTF-16 or Windows-1252. */
    public static function toUtf8(string $content): string
    {
        $content = match (true) {
            str_starts_with($content, "\xEF\xBB\xBF") => substr($content, 3),
            str_starts_with($content, "\xFF\xFE") => mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($content, "\xFE\xFF") => mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE'),
            default => $content,
        };

        return mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    /** The separator that splits the first line into more columns. */
    public static function detectDelimiter(string $content): string
    {
        $line = strtok(ltrim(substr($content, 0, 65536)), "\r\n");
        $best = ',';
        $columns = 1;

        foreach ([',', ';', "\t", '|'] as $delimiter) {
            $count = $line === false ? 0 : count(str_getcsv($line, $delimiter, '"', ''));

            if ($count > $columns) {
                [$best, $columns] = [$delimiter, $count];
            }
        }

        return $best;
    }

    /**
     * An empty list means a blank line; null, the end of the file.
     *
     * @return list<string>|null
     */
    public function row(): ?array
    {
        $row = fgetcsv($this->handle, null, $this->delimiter, '"', '');

        if ($row === false) {
            return null;
        }

        $cells = array_map(self::clean(...), $row);

        return implode('', $cells) === '' ? [] : $cells;
    }

    public function position(): int
    {
        return (int) ftell($this->handle);
    }

    public function seek(int $position): void
    {
        fseek($this->handle, $position);
    }

    public function close(): void
    {
        fclose($this->handle);
    }

    /** Removes control characters, which PostgreSQL rejects or nobody can see. */
    private static function clean(?string $cell): string
    {
        $cell = trim((string) preg_replace('/[\x00-\x1F\x7F\x{00A0}\x{200B}\x{FEFF}]+/u', ' ', (string) $cell));

        // Undoes the protection of our own export.
        return preg_match("/\A'[=+\-@]/", $cell) === 1 ? substr($cell, 1) : $cell;
    }

    /** Stops spreadsheets from running a cell as a formula. */
    public static function escapeFormula(string $cell): string
    {
        return preg_match('/\A[=+\-@\t\r]/', $cell) === 1 && ! is_numeric($cell) ? "'{$cell}" : $cell;
    }
}
