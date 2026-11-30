<?php

namespace Tests\Unit;

use App\Services\FieldFormat;
use PHPUnit\Framework\TestCase;

class FieldFormatTest extends TestCase
{
    public function test_vendor_names(): void
    {
        foreach (['Acme', 'Rossi & Figli S.n.c.', "L'Oréal Italia S.p.A.", '3M Italia', 'Müller GmbH', 'Bar "Da Mario"', 'Studio Rossi – Bianchi'] as $name) {
            $this->assertTrue(FieldFormat::isVendorName($name), $name);
        }

        foreach (['@@#Acme%%', '12345', 'A', 'N/A', 'unknown', 'Acme ####', 'Aaaaaaa', "Ac\u{FFFD}e", '....', ['Acme']] as $name) {
            $this->assertFalse(FieldFormat::isVendorName($name), var_export($name, true));
        }
    }

    public function test_invoice_numbers(): void
    {
        foreach (['INV-001', '123', 123, '123/A', '2026/000123', 'FPR 12/26', 'FT - 45'] as $number) {
            $this->assertTrue(FieldFormat::isInvoiceNumber($number), (string) $number);
        }

        foreach (['ABC', '??12', '12--34', 'INV-001!', '2026-11-30', '30/11/2026', str_repeat('1', 31), null, 12.5] as $number) {
            $this->assertFalse(FieldFormat::isInvoiceNumber($number), var_export($number, true));
        }
    }

    public function test_dates_and_text(): void
    {
        $this->assertTrue(FieldFormat::isDate('2026-12-31'));
        $this->assertFalse(FieldFormat::isDate('31/12/2026'));
        $this->assertFalse(FieldFormat::isDate("2026-12-31\x00"));
        $this->assertTrue(FieldFormat::isText('Consulenza (ottobre) - 50% acconto'));
        $this->assertFalse(FieldFormat::isText('~~~###'));
        $this->assertFalse(FieldFormat::isText("abc\x07"));
    }
}
