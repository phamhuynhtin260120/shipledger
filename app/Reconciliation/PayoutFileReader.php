<?php

namespace App\Reconciliation;

use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV;
use OpenSpout\Reader\XLSX;
use Throwable;
use ZipArchive;

/** Đọc file đối soát thành các dòng sạch. Sai một dòng thì từ chối cả file. */
class PayoutFileReader
{
    public const array COLUMNS = ['code' => 'Mã vận đơn', 'cod' => 'Tiền COD', 'fee' => 'Phí dịch vụ'];

    public const int MAX_ROWS = 2000;

    private const int MAX_UNZIPPED_BYTES = 50 * 1024 * 1024;

    private const int MAX_AMOUNT = 1_000_000_000;

    /**
     * @param  'csv'|'xlsx'  $type
     * @return list<array{code: string, cod: int, fee: int}>
     */
    public function read(string $path, string $type): array
    {
        try {
            $lines = [];
            $positions = null;

            foreach ($this->rows($path, $type) as $lineNumber => $row) {
                $values = $this->values($row, $lineNumber);

                if (implode('', $values) === '') {
                    continue;
                }

                if ($positions === null) {
                    $positions = $this->findColumns($values);

                    continue;
                }

                $line = $this->parseLine($values, $positions, $lineNumber);

                if (isset($lines[$line['code']])) {
                    throw new PayoutFileException("Dòng {$lineNumber}: mã {$line['code']} bị lặp lại.");
                }

                if (count($lines) === self::MAX_ROWS) {
                    throw new PayoutFileException('File có quá '.self::MAX_ROWS.' đơn. Hãy tách thành nhiều file.');
                }

                $lines[$line['code']] = $line;
            }
        } catch (PayoutFileException $e) {
            throw $e;
        } catch (Throwable) {
            throw new PayoutFileException('Không đọc được file. Hãy lưu lại dạng CSV (UTF-8) hoặc XLSX rồi thử lại.');
        }

        if ($lines === []) {
            throw new PayoutFileException('File không có đơn nào.');
        }

        return array_values($lines);
    }

    /** @return iterable<int, Row> số dòng trong file => nội dung */
    private function rows(string $path, string $type): iterable
    {
        $reader = $type === 'csv'
            ? new CSV\Reader(new CSV\Options(SHOULD_PRESERVE_EMPTY_ROWS: true, FIELD_DELIMITER: $this->delimiter($path)))
            : new XLSX\Reader(new XLSX\Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        if ($type === 'xlsx') {
            $this->refuseZipBomb($path);
        }

        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $lineNumber = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    yield ++$lineNumber => $row;
                }

                return; // Chỉ đọc trang tính đầu tiên.
            }
        } finally {
            $reader->close();
        }
    }

    /** @return array<int, string> */
    private function values(Row $row, int $lineNumber): array
    {
        $values = [];

        foreach ($row->cells as $index => $cell) {
            // Công thức do người khác viết: không tính, không đoán, từ chối luôn.
            if ($cell instanceof FormulaCell) {
                throw new PayoutFileException("Dòng {$lineNumber}: có ô chứa công thức. Hãy dán lại dạng giá trị.");
            }

            $value = $cell->getValue();
            $values[$index] = is_scalar($value) ? trim((string) $value) : '';
        }

        return $values;
    }

    /**
     * @param  array<int, string>  $header
     * @return array{code: int, cod: int, fee: int}
     */
    private function findColumns(array $header): array
    {
        $header = array_map(mb_strtolower(...), $header);
        $positions = [];

        foreach (self::COLUMNS as $key => $name) {
            $position = array_search(mb_strtolower($name), $header, true);

            if ($position === false) {
                throw new PayoutFileException("File thiếu cột \"{$name}\". Hãy dùng file mẫu.");
            }

            $positions[$key] = $position;
        }

        return $positions;
    }

    /**
     * @param  array<int, string>  $values
     * @param  array{code: int, cod: int, fee: int}  $positions
     * @return array{code: string, cod: int, fee: int}
     */
    private function parseLine(array $values, array $positions, int $lineNumber): array
    {
        $code = $values[$positions['code']] ?? '';

        if (preg_match('/^[A-Za-z0-9_-]{1,50}$/', $code) !== 1) {
            throw new PayoutFileException("Dòng {$lineNumber}: mã vận đơn không hợp lệ.");
        }

        return [
            'code' => $code,
            'cod' => $this->parseMoney($values[$positions['cod']] ?? '', 'Tiền COD', $lineNumber),
            'fee' => $this->parseMoney($values[$positions['fee']] ?? '', 'Phí dịch vụ', $lineNumber),
        ];
    }

    /** Nhận 330000, 330.000 và 330,000. Mọi kiểu khác bị từ chối, vì đoán sai là sai tiền. */
    private function parseMoney(string $text, string $column, int $lineNumber): int
    {
        if (preg_match('/^(\d{1,10}|\d{1,3}([.,]\d{3})+)$/', $text) !== 1) {
            throw new PayoutFileException("Dòng {$lineNumber}: \"{$column}\" phải là số đồng, ví dụ 330000.");
        }

        $amount = (int) str_replace(['.', ','], '', $text);

        if ($amount > self::MAX_AMOUNT) {
            throw new PayoutFileException("Dòng {$lineNumber}: \"{$column}\" lớn bất thường.");
        }

        return $amount;
    }

    /** Excel tiếng Việt thường lưu CSV bằng dấu chấm phẩy. */
    private function delimiter(string $path): string
    {
        $firstLine = (string) file_get_contents($path, length: 1000);
        $firstLine = strtok($firstLine, "\r\n") ?: '';

        return substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    }

    /** File XLSX là một file zip: nhỏ khi tải lên nhưng có thể phình rất to khi mở. */
    private function refuseZipBomb(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new PayoutFileException('Đây không phải file XLSX hợp lệ.');
        }

        $size = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'];
        }

        $zip->close();

        if ($size > self::MAX_UNZIPPED_BYTES) {
            throw new PayoutFileException('File quá lớn khi giải nén.');
        }
    }
}
