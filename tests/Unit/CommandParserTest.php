<?php

namespace Tests\Unit;

use App\Support\Palette\CommandParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CommandParserTest extends TestCase
{
    public function test_full_invoice_command_in_english(): void
    {
        $i = CommandParser::parse('new invoice for Budi Motor 2x 205/55R16 Rp 5.895.000');
        $this->assertTrue($i['create']);
        $this->assertSame('invoice', $i['entity']);
        $this->assertSame(2, $i['qty']);
        $this->assertSame('205/55R16', $i['size']);
        $this->assertSame('5895000', $i['amount']);
        $this->assertSame('budi motor', $i['terms']);
    }

    public function test_indonesian_command_with_shorthand_amount(): void
    {
        $i = CommandParser::parse('faktur baru untuk Sinar Jaya 4 pcs final 5,9jt');
        $this->assertTrue($i['create']);
        $this->assertSame('invoice', $i['entity']);
        $this->assertSame(4, $i['qty']);
        $this->assertSame('5900000', $i['amount']);
        $this->assertSame('sinar jaya', $i['terms']);
    }

    /** @return array<string, array{string, ?string}> */
    public static function amounts(): array
    {
        return [
            'grouped' => ['Rp 1.250.000', '1250000'],
            'grouped with cents' => ['1.250.000,50', '1250000.50'],
            'juta' => ['2,5 juta', '2500000'],
            'jt' => ['12jt', '12000000'],
            'ribu' => ['12rb', '12000'],
            'k' => ['750k', '750000'],
            'plain large' => ['5895000', '5895000'],
            'document number is not money' => ['INV/2026/12/0001', null],
            'small number is not money' => ['205', null],
        ];
    }

    #[DataProvider('amounts')]
    public function test_amounts(string $input, ?string $expected): void
    {
        $this->assertSame($expected, CommandParser::parse($input)['amount']);
    }

    public function test_status_theme_locale_and_mode(): void
    {
        $this->assertSame('overdue', CommandParser::parse('faktur jatuh tempo')['status']);
        $this->assertSame('unpaid', CommandParser::parse('unpaid invoices')['status']);
        $this->assertSame('mono', CommandParser::parse('tema mono')['theme']);
        $this->assertSame('harbour', CommandParser::parse('theme harbor')['theme']);
        $this->assertSame('id', CommandParser::parse('bahasa indonesia')['locale']);
        $this->assertSame('dark', CommandParser::parse('dark mode')['mode']);
    }

    public function test_invoice_numbers_stay_search_terms(): void
    {
        $i = CommandParser::parse('INV/2026/12/0001');
        $this->assertNull($i['entity']);
        $this->assertSame('inv/2026/12/0001', $i['terms']);
    }
}
