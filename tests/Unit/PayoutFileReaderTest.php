<?php

namespace Tests\Unit;

use App\Reconciliation\PayoutFileException;
use App\Reconciliation\PayoutFileReader;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PayoutFileReaderTest extends TestCase
{
    private const string HEADER = "Mã vận đơn,Tiền COD,Phí dịch vụ\n";

    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'test');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function test_it_reads_a_vietnamese_excel_csv(): void
    {
        $lines = $this->readCsv("\u{FEFF}Phí dịch vụ;Ghi chú;Mã vận đơn;Tiền COD\r\n30.000;abc;GHN1;330.000\r\n\r\n0;;GHN2;0\r\n");

        $this->assertSame([
            ['code' => 'GHN1', 'cod' => 330000, 'fee' => 30000],
            ['code' => 'GHN2', 'cod' => 0, 'fee' => 0],
        ], $lines);
    }

    public function test_it_reads_an_xlsx_with_numbers(): void
    {
        $this->writeXlsx(['GHN1', 330000, 30000]);

        $this->assertSame(
            [['code' => 'GHN1', 'cod' => 330000, 'fee' => 30000]],
            new PayoutFileReader()->read($this->path, 'xlsx'),
        );
    }

    public function test_an_xlsx_formula_is_refused(): void
    {
        $this->writeXlsx(['GHN1', '=100+200', 30000]);

        $this->expectException(PayoutFileException::class);
        $this->expectExceptionMessage('công thức');

        new PayoutFileReader()->read($this->path, 'xlsx');
    }

    #[DataProvider('badFiles')]
    public function test_a_bad_file_is_refused(string $content, string $message): void
    {
        $this->expectException(PayoutFileException::class);
        $this->expectExceptionMessage($message);

        $this->readCsv($content);
    }

    /** @return array<string, array{string, string}> */
    public static function badFiles(): array
    {
        return [
            'missing column' => ["Mã vận đơn,Tiền COD\nGHN1,1\n", 'thiếu cột "Phí dịch vụ"'],
            'formula' => [self::HEADER."GHN1,=1+1,0\n", 'Dòng 2'],
            'negative money' => [self::HEADER."GHN1,-5,0\n", 'Dòng 2: "Tiền COD"'],
            'decimal money' => [self::HEADER."GHN1,330.5,0\n", 'Dòng 2: "Tiền COD"'],
            'empty money' => [self::HEADER."GHN1,,0\n", 'Dòng 2: "Tiền COD"'],
            'repeated code' => [self::HEADER."GHN1,1,0\nGHN1,1,0\n", 'Dòng 3: mã GHN1 bị lặp lại'],
            'no lines' => [self::HEADER, 'không có đơn nào'],
        ];
    }

    public function test_a_file_that_is_not_really_xlsx_is_refused(): void
    {
        file_put_contents($this->path, 'xin chào');

        $this->expectException(PayoutFileException::class);

        new PayoutFileReader()->read($this->path, 'xlsx');
    }

    /** @return list<array{code: string, cod: int, fee: int}> */
    private function readCsv(string $content): array
    {
        file_put_contents($this->path, $content);

        return new PayoutFileReader()->read($this->path, 'csv');
    }

    /** @param  list<string|int>  $line */
    private function writeXlsx(array $line): void
    {
        $writer = new Writer;
        $writer->openToFile($this->path);
        $writer->addRow(Row::fromValues(array_values(PayoutFileReader::COLUMNS)));
        $writer->addRow(Row::fromValues($line));
        $writer->close();
    }
}
