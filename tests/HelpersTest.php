<?php
// HelpersTest.php: unit tests for the small functions in includes/helpers.php.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/helpers.php';

class HelpersTest extends TestCase {

    public function testFormatDatetimeShowsAReadableDate () {

        $result = format_datetime('2026-12-05 09:00:00');

        $this->assertSame('5 Dec 2026, 09:00', $result);

    }
 
    public function testFormatDatetimeGivesADashForTextThatIsNotADate (){

        $result = format_datetime('not a date');

        $this->assertSame('-',$result);
    }

    public function testETurnsHtmlTagsIntoSafeText(){

        $result = e('<script>alert(1)</script>');
        
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;',$result);

    }

    public function testEMakesASingleQuoteSafe (){

        $result = e("O'Brien");
        
        $this->assertSame('O&#039;Brien',$result);

    }

    public function testEGivesAnEmptyStringForNull (){

        $result = e(null);
        
        $this->assertSame('',$result);

    }
    
    public function testParseDatetimeLocalReadsAValidDateAndTime(){
        
        $result = parse_datetime_local('2026-12-05T09:00');

        $text = $result->format('Y-m-d H:i');

        $this->assertSame('2026-12-05 09:00', $text);
    }

    public function testParseDatetimeLocalRefusesADateThatDoesNotExist() {
        
        $result = parse_datetime_local('2026-02-30T09:00');

        $this->assertFalse($result);
    }

    public function testParseDatetimeLocalRefusesAnEmptyValue() {
        
        $result = parse_datetime_local('');

        $this->assertFalse($result);
    }

    public function testParseDatetimeLocalRefusesTheWrongFormat() {
        
        $result = parse_datetime_local('05/12/2026 09:00');

        $this->assertFalse($result);
    }

    // csv_safe_value(): text for the CSV export (FR-22), safe against CSV injection

    public function testCsvSafeValueLeavesAnOrdinaryNameAlone() {

        $result = csv_safe_value('Sachini Perera');

        $this->assertSame('Sachini Perera', $result);
    }

    public function testCsvSafeValuePutsAQuoteBeforeAFormula() {

        $result = csv_safe_value('=HYPERLINK("http://bad.example","Click me")');

        $this->assertSame('\'=HYPERLINK("http://bad.example","Click me")', $result);
    }

    public function testCsvSafeValueAlsoCatchesPlusMinusAndAt() {

        $plus = csv_safe_value('+94771234567');
        $minus = csv_safe_value('-1+1');
        $at = csv_safe_value('@SUM(A1:A9)');

        $this->assertSame("'+94771234567", $plus);
        $this->assertSame("'-1+1", $minus);
        $this->assertSame("'@SUM(A1:A9)", $at);
    }

    public function testCsvSafeValueGivesAnEmptyStringForNull() {

        $result = csv_safe_value(null);

        $this->assertSame('', $result);
    }

    public function testAccountStatusBadgeHasAColourForEveryStatus() {

        $this->assertSame('bg-success', account_status_badge('active'));
        $this->assertSame('bg-warning text-dark', account_status_badge('pending'));
        $this->assertSame('bg-secondary', account_status_badge('suspended'));
    }

    public function testEmailTypeLabelMakesReadableText() {

        $result = email_type_label('event_cancelled');

        $this->assertSame('Event cancelled', $result);
    }

}