<?php
// RegistrationTest.php: tests for registration_problem(), written before the function.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/registration.php';

class RegistrationTest extends TestCase
{

    // openEvent() builds an event that anyone may register for.
    // Each test starts from this and changes only one thing.
    private function openEvent()
    {
        $event = array();
        $event['status'] = 'published';
        $event['registration_deadline'] = '2026-12-20 17:00:00';
        $event['capacity'] = 50;
        $event['registered_count'] = 10;
        return $event;
    }

    public function testRegistrationProblemAllowsAnOpenEvent()
    {
        $event = $this->openEvent();

        $result = registration_problem($event, false, '2026-12-15 09:00:00');

        $this->assertSame('', $result);
    }

    public function testRegistrationProblemRefusesADraftEvent()
    {
        $event = $this->openEvent();
        $event['status'] = 'draft';

        $result = registration_problem($event, false, '2026-12-15 09:00:00');

        $this->assertSame('This event is not open for registration.', $result);
    }

    public function testRegistrationProblemRefusesACompletedEvent()
    {
        $event = $this->openEvent();
        $event['status'] = 'completed';

        $result = registration_problem($event, false, '2026-12-15 09:00:00');

        $this->assertSame('This event is not open for registration.', $result);
    }

    public function testRegistrationProblemRefusesAfterTheDeadline()
    {
        $event = $this->openEvent();

        $result = registration_problem($event, false, '2026-12-21 09:00:00');

        $this->assertSame('Registration for this event has closed.', $result);
    }

    public function testRegistrationProblemRefusesExactlyAtTheDeadline()
    {
        $event = $this->openEvent();

        $result = registration_problem($event, false, '2026-12-20 17:00:00');

        $this->assertSame('Registration for this event has closed.', $result);
    }

    public function testRegistrationProblemRefusesSomeoneAlreadyRegistered()
    {
        $event = $this->openEvent();
 
        $result = registration_problem($event, true, '2026-12-15 09:00:00');

        $this->assertSame('You are already registered for this event.', $result);
    }

    public function testRegistrationProblemRefusesAFullEvent()
    {
        $event = $this->openEvent();

        $event['registered_count'] = 50;

        $result = registration_problem($event, false, '2026-12-15 09:00:00');

        $this->assertSame('This event is full.', $result);
    }

    public function testRegistrationProblemAllowsTheLastPlace()
    {
        $event = $this->openEvent();

        $event['registered_count'] = 49;

        $result = registration_problem($event, false, '2026-12-15 09:00:00');

        $this->assertSame('', $result);
    }
}