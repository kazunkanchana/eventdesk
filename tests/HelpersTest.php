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
    
}