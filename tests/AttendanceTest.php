<?php
// AttendanceTest.php: tests for the attendance rule (FR-17, NFR-10), written before the functions.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/attendance.php';

class AttendanceTest extends TestCase
{

    public function testAttendancePercentageIsOneHundredForEverySession()
    {
        $result = attendance_percentage(3, 3);

        $this->assertSame(100.0, $result);
    }

    public function testAttendancePercentageIsRoundedToTwoDecimalPlaces()
    {
        // 2 of 3 is 66.666..., stored in certificates.attendance_pct as 66.67
        $result = attendance_percentage(2, 3);

        $this->assertSame(66.67, $result);
    }

    public function testAttendancePercentageIsZeroWhenNothingWasAttended()
    {
        $result = attendance_percentage(0, 4);

        $this->assertSame(0.0, $result);
    }

    public function testAttendancePercentageIsZeroForAnEventWithNoSessions()
    {
        // Dividing by zero sessions would be an error, so the function must give back 0
        $result = attendance_percentage(0, 0);

        $this->assertSame(0.0, $result);
    }

    public function testAttendancePercentageAcceptsNumbersAsTextFromTheDatabase()
    {
        // PDO gives COUNT(*) back as text, for example '3'
        $result = attendance_percentage('3', '4');

        $this->assertSame(75.0, $result);
    }

    public function testMeetsAttendanceRuleExactlyAtTheMinimum()
    {
        // Boundary value: 75% attended with a 75% minimum earns a certificate
        $result = meets_attendance_rule(75.0, 75);

        $this->assertTrue($result);
    }

    public function testMeetsAttendanceRuleFailsJustBelowTheMinimum()
    {
        // 2 of 3 sessions (66.67%) with a 67% minimum does not earn a certificate
        $result = meets_attendance_rule(66.67, '67');

        $this->assertFalse($result);
    }

    public function testMeetsAttendanceRulePassesAboveTheMinimum()
    {
        $result = meets_attendance_rule(100.0, 75);

        $this->assertTrue($result);
    }

    public function testVerificationCodeHasTwelveCharacters()
    {
        $code = new_verification_code();

        $this->assertSame(12, strlen($code));
    }

    public function testVerificationCodeUsesOnlyCharactersThatAreEasyToRead()
    {
        // Capital letters and digits, but never 0, O, 1 or I, which are easy to mix up when typing
        $code = new_verification_code();

        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{12}$/', $code);
    }

    public function testTwoVerificationCodesAreDifferent()
    {
        $first = new_verification_code();
        $second = new_verification_code();

        $this->assertNotSame($first, $second);
    }

    public function testCheckInIsRefusedTheDayBefore()
    {
        $result = check_in_problem('2026-12-31 09:00:00', '2026-12-31 12:00:00', '2026-12-30 23:59:59');
        $this->assertSame('Check-in for this session opens on 31 Dec 2026.', $result);
    }

    public function testCheckInOpensAtMidnightOnTheDay()
    {
        $result = check_in_problem('2026-12-31 09:00:00', '2026-12-31 12:00:00', '2026-12-31 00:00:00');
        $this->assertSame('', $result);
    }

    public function testCheckInIsStillOpenLateOnTheDay()
    {
        $result = check_in_problem('2026-12-31 09:00:00', '2026-12-31 12:00:00', '2026-12-31 23:59:59');
        $this->assertSame('', $result);
    }

    public function testCheckInIsRefusedTheDayAfter()
    {
        $result = check_in_problem('2026-12-31 09:00:00', '2026-12-31 12:00:00', '2027-01-01 00:00:00');
        $this->assertSame('Check-in for this session closed on 31 Dec 2026.', $result);
    }

    public function testANewCodeHasTheRightFormat()
    {
        $code = new_verification_code();
        $result = is_code_format($code);
        $this->assertTrue($result);
    }

    public function testACodeThatIsTooShortHasTheWrongFormat()
    {
        $result = is_code_format('K7Q2M9XH4TP');
        $this->assertFalse($result);
    }

    public function testACodeWithAZeroHasTheWrongFormat()
    {
        $result = is_code_format('K7Q2M9XH4TP0');
        $this->assertFalse($result);
    }
}
