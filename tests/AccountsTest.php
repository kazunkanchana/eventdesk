<?php
// AccountsTest.php: unit tests for the account rules in includes/accounts.php.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/accounts.php';

class AccountsTest extends TestCase
{
    public function testPasswordWithSevenCharactersIsRefused()
    {
        $result = password_problem('1234567');
        $this->assertSame('Your password must be at least 8 characters.', $result);
    }

    public function testPasswordWithEightCharactersIsAllowed()
    {
        $result = password_problem('12345678');
        $this->assertSame('', $result);
    }

    public function testPasswordLongerThanBcryptCanReadIsRefused()
    {
        $password = str_repeat('a', 73);
        $result = password_problem($password);
        $this->assertSame('Your password can be at most 72 characters.', $result);
    }

    public function testActiveAccountMayLogIn()
    {
        $result = account_status_problem('active');
        $this->assertSame('', $result);
    }

    public function testPendingAccountIsToldToWait()
    {
        $result = account_status_problem('pending');
        $this->assertStringContainsString('waiting for approval', $result);
    }

    public function testRejectedAccountMayNotLogIn()
    {
        $result = account_status_problem('rejected');
        $this->assertStringContainsString('not approved', $result);
    }

    public function testSuspendedAccountMayNotLogIn()
    {
        $result = account_status_problem('suspended');
        $this->assertNotSame('', $result);
    }

    public function testUnknownStatusIsRefused()
    {
        $result = account_status_problem('something else');
        $this->assertNotSame('', $result);
    }

    public function testFourWrongPasswordsDoNotBlockTheLogin()
    {
        $result = login_is_blocked(4);
        $this->assertFalse($result);
    }

    public function testTheFifthWrongPasswordBlocksTheLogin()
    {
        $result = login_is_blocked(5);
        $this->assertTrue($result);
    }

    public function testResetLinkWorksJustBeforeOneHour()
    {
        $result = reset_link_is_fresh('2026-12-30 14:00:00', '2026-12-30 14:59:59');
        $this->assertTrue($result);
    }

    public function testResetLinkStopsAtExactlyOneHour()
    {
        $result = reset_link_is_fresh('2026-12-30 14:00:00', '2026-12-30 15:00:00');
        $this->assertFalse($result);
    }

    public function testResetLinkThatWasNeverSentIsRefused()
    {
        $result = reset_link_is_fresh(null, '2026-12-30 15:00:00');
        $this->assertFalse($result);
    }
}
