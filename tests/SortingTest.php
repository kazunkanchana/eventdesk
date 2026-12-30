<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sorting.php';

class SortingTest extends TestCase
{
    // The list of allowed sorts used by every test
    private function columns()
    {
        return array('name' => 'u.full_name', 'date' => 'r.registered_at');
    }

    protected function setUp(): void
    {
        $_GET = array();   // every test starts with an empty address
    }

    protected function tearDown(): void
    {
        $_GET = array();
    }

    public function testWithoutAChoiceTheDefaultIsUsed()
    {
        $result = current_sort($this->columns(), 'date', 'desc');
        $this->assertSame('r.registered_at DESC', $result['sql']);
    }

    public function testAnAllowedColumnIsUsed()
    {
        $_GET = array('sort' => 'name', 'dir' => 'desc');
        $result = current_sort($this->columns(), 'date', 'desc');
        $this->assertSame('u.full_name DESC', $result['sql']);
    }

    public function testSqlInTheAddressIsIgnored()
    {
        $_GET = array('sort' => 'name; DROP TABLE users', 'dir' => 'desc');
        $result = current_sort($this->columns(), 'name', 'asc');
        $this->assertSame('u.full_name ASC', $result['sql']);
    }

    public function testAnUnknownDirectionMeansAscending()
    {
        $_GET = array('sort' => 'name', 'dir' => 'sideways');
        $result = current_sort($this->columns(), 'date', 'desc');
        $this->assertSame('u.full_name ASC', $result['sql']);
    }
}
