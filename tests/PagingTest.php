<?php
// PagingTest.php: unit tests for page_count() in includes/paging.php.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/paging.php';

class PagingTest extends TestCase
{
    public function testAnEmptyListHasOnePage()
    {
        $this->assertSame(1, page_count(0, 50));
    }

    public function testAFullPageDoesNotStartANewOne()
    {
        $this->assertSame(1, page_count(50, 50));
    }

    public function testOneMoreRowStartsANewPage()
    {
        $this->assertSame(2, page_count(51, 50));
    }
}
