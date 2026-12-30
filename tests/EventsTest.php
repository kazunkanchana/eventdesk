<?php
// EventsTest.php: unit tests for event_changes() in includes/events.php.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/events.php';

class EventsTest extends TestCase
{
    // An event as it comes from the database. Each test changes one thing.
    private function savedEvent()
    {
        return array(
            'title' => 'Soil Testing Workshop',
            'description' => 'A practical day.',
            'venue' => 'Gannoruwa',
            'capacity' => 30,
            'registration_deadline' => '2027-01-20 17:00:00',
            'min_attendance_pct' => 75,
        );
    }

    public function testSavingWithoutChangesGivesAnEmptyList()
    {
        $result = event_changes($this->savedEvent(), $this->savedEvent());
        $this->assertSame(array(), $result);
    }

    public function testNumberAsTextIsNotAChange()
    {
        $new = $this->savedEvent();
        $new['capacity'] = '30';
        $new['min_attendance_pct'] = '75';
        $result = event_changes($this->savedEvent(), $new);
        $this->assertSame(array(), $result);
    }

    public function testNewVenueIsReported()
    {
        $new = $this->savedEvent();
        $new['venue'] = 'Kandy';
        $result = event_changes($this->savedEvent(), $new);
        $this->assertSame(array('Venue: "Gannoruwa" is now "Kandy"'), $result);
    }

    public function testNewDescriptionIsReportedWithoutTheText()
    {
        $new = $this->savedEvent();
        $new['description'] = 'Something else.';
        $result = event_changes($this->savedEvent(), $new);
        $this->assertSame(array('The description was changed'), $result);
    }

    public function testEmptyDescriptionInTheDatabaseIsNotAChange()
    {
        $old = $this->savedEvent();
        $old['description'] = null;
        $new = $this->savedEvent();
        $new['description'] = '';
        $result = event_changes($old, $new);
        $this->assertSame(array(), $result);
    }

    public function testTwoChangesGiveTwoSentences()
    {
        $new = $this->savedEvent();
        $new['title'] = 'Soil Workshop';
        $new['capacity'] = '40';
        $result = event_changes($this->savedEvent(), $new);
        $this->assertCount(2, $result);
    }
}
