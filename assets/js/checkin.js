// checkin.js: the camera scanner and manual check-in on checkin.php (FR-14, FR-16).
// The browser runs this file, not PHP. It reads QR codes with the html5-qrcode library, sends each
// one to the check-in API (checkin-scan.php) with fetch(), and shows the JSON answer on the page.
// The page loads this file after the #reader div and the session picker, so both already exist here.

// The parts of the page this script works with (found by their id, like $('#id') in jQuery)
const sessionSelect = document.getElementById('session_id');
const resultBox = document.getElementById('scan-result');
const countText = document.getElementById('checked-in-count');
const attendanceLink = document.getElementById('attendance-link');

// true while one scan is being sent and shown, so the same QR code is not sent ten times a second
let busy = false;

// showResult() puts a heading and one line of detail in the result box.
// cssClass is a Bootstrap colour: alert-success (green), alert-warning (yellow) or alert-danger (red).
function showResult(cssClass, heading, detail) {
    resultBox.className = 'alert mb-3 ' + cssClass;

    // textContent shows text exactly as it is. A name such as <b>Ann</b> appears as those letters and
    // is never run as HTML. This is the JavaScript version of what e() does in PHP (stops XSS).
    resultBox.children[0].textContent = heading;
    resultBox.children[1].textContent = detail;
}

// showCount() shows the number of people checked in to the session chosen in the picker.
// Each <option> carries its own count in data-checked-in (written by PHP when the page was built).
function showCount() {
    const option = sessionSelect.options[sessionSelect.selectedIndex];
    countText.textContent = option.dataset.checkedIn;

    // The link under the count opens the list of the chosen session
    attendanceLink.href = 'session-attendance.php?session_id=' + option.value;
}

// addOneToCount() raises the chosen session's count by one after a successful check-in.
// dataset values are always text, so Number() turns '2' into 2 before adding (otherwise '2' + 1 is '21').
function addOneToCount() {
    const option = sessionSelect.options[sessionSelect.selectedIndex];
    const newCount = Number(option.dataset.checkedIn) + 1;
    option.dataset.checkedIn = newCount;
    showCount();
}

// showAnswer() turns the API's JSON answer into a message for the organiser.
// The status values are the ones checkin-scan.php sends (tested with Postman in Chapter 8).
function showAnswer(answer) {
    if (answer.status === 'checked_in') {
        showResult('alert-success', 'Checked in', answer.name + ' at ' + answer.time);
        // Only a first check-in changes the count. already_checked_in was counted the first time.
        addOneToCount();
    } else if (answer.status === 'already_checked_in') {
        showResult('alert-warning', 'Already checked in', answer.name + '. ' + answer.message);
    } else {
        // not_registered, cancelled, not_found, not_allowed or bad_request: the API's message says why
        showResult('alert-danger', 'Not checked in', answer.message);
    }
}

// checkIn() sends one QR token for the chosen session to the API and shows the answer.
// method is 'qr' for the camera and 'manual' for the search list. It gives back the fetch promise, so the caller can wait for it.
function checkIn(token, method) {
    // FormData builds the same name=value body that a normal HTML form sends with POST,
    // so PHP reads it with $_POST (post_value) exactly as in the Postman tests.
    const formData = new FormData();
    formData.append('session_id', sessionSelect.value);
    formData.append('qr_token', token);
    formData.append('method', method);

    // fetch() sends the request in the background. The login cookie (PHPSESSID) goes with it
    // automatically, because the API is on the same site as this page.
    return fetch('checkin-scan.php', { method: 'POST', body: formData })
        .then(function (response) {
            // Lesson from Chapter 8: a wrong address gives Apache's HTML 404 page, not JSON.
            // So check what kind of answer came back before trying to read it as JSON.
            const type = response.headers.get('Content-Type');
            if (type === null || type.indexOf('application/json') === -1) {
                throw new Error('The server did not answer in JSON (HTTP ' + response.status + ').');
            }
            return response.json();   // JSON text to a JavaScript object (json_decode in PHP)
        })
        .then(function (answer) {
            showAnswer(answer);
        })
        .catch(function (error) {
            // No network, an HTML answer, or JSON that could not be read (for example a PHP error)
            showResult('alert-danger', 'Check-in failed', error.message);
        });
}

// onScanSuccess() is a callback: the library calls it each time it reads a QR code from the camera.
function onScanSuccess(decodedText) {
    // The library keeps reading while the code stays in front of the camera. Ignore those extra reads.
    if (busy) {
        return;
    }
    busy = true;

    // Freeze the camera picture (true) so the organiser can see which code was read
    scanner.pause(true);

    checkIn(decodedText, 'qr').then(function () {
        // Leave the result on screen for 2 seconds, then scan the next person
        setTimeout(function () {
            scanner.resume();
            busy = false;
        }, 2000);
    });
}

// Create the scanner inside <div id="reader">: try 10 camera frames a second, draw a 250 px scan box,
// and keep the library's own log messages off (false). Then draw it and start listening.
const scanner = new Html5QrcodeScanner('reader', { fps: 10, qrbox: 250 }, false);
scanner.render(onScanSuccess);

// When the organiser picks another session, show that session's count and clear the old result,
// so it is not mistaken for a result in the new session.
// Note: the count only knows about scans made on this page. If two organisers scan at the same door,
// each page shows its own scans until it is reloaded. The database itself is always right.
sessionSelect.addEventListener('change', function () {
    showCount();
    showResult('alert-secondary', 'Ready to scan', 'Now checking people in to the session shown above.');
});

// ---------- Manual check-in (FR-16) ----------

const searchBox = document.getElementById('manual-search');
const manualHint = document.getElementById('manual-hint');
const people = document.querySelectorAll('#manual-list li');           // one <li> per registered person
const checkInButtons = document.querySelectorAll('#manual-list button');

// filterPeople() shows only the people whose name or email contains what the organiser typed.
function filterPeople() {
    const searchText = searchBox.value.trim().toLowerCase();
    let shown = 0;

    for (let i = 0; i < people.length; i = i + 1) {
        const person = people[i];
        // Show a person only after two letters, so the whole list does not appear at once
        if (searchText.length >= 2 && person.dataset.search.indexOf(searchText) !== -1) {
            person.classList.remove('d-none');   // d-none is Bootstrap's "display: none"
            shown = shown + 1;
        } else {
            person.classList.add('d-none');
        }
    }

    // Tell the organiser what is happening under the box
    if (searchText.length < 2) {
        manualHint.textContent = 'Type at least two letters to search.';
    } else if (shown === 0) {
        manualHint.textContent = 'No registered participant matches "' + searchBox.value.trim() + '".';
    } else {
        manualHint.textContent = '';
    }
}

// The input event fires on every key press, paste or clear, so the list follows the typing
searchBox.addEventListener('input', filterPeople);

// Each Check in button sends that person's token to the API with method=manual.
for (let i = 0; i < checkInButtons.length; i = i + 1) {
    const button = checkInButtons[i];
    button.addEventListener('click', function () {
        // Stop a double click from sending the same person twice while the first answer is on its way
        button.disabled = true;
        checkIn(button.dataset.token, 'manual').then(function () {
            button.disabled = false;
        });
    });
}

// Keep the login alive while this page is open. EventDesk logs people out after 30 minutes without
// activity, and nothing is sent to the server while the organiser waits for the next group.
// 5 * 60 * 1000 is 5 minutes in milliseconds. If the network is gone, the next scan shows the error.
setInterval(function () {
    fetch('checkin-ping.php').catch(function () {});
}, 5 * 60 * 1000);
