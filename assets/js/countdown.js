// countdown.js: counts down to the moment a new confirmation link can be requested.
// resend-verification.php puts the number of seconds left in data-seconds.
// This is only for the person's convenience. The real 5-minute rule is checked on the server.

const countdownBox = document.getElementById('countdown');
const sendButton = document.getElementById('send-again');

if (countdownBox !== null && sendButton !== null) {
    const secondsLeft = Number(countdownBox.dataset.seconds);

    // Work out the end time once, and compare it with the clock every second. Counting 1, 2, 3
    // would run slow, because browsers slow down the timers of a tab in the background.
    const endTime = Date.now() + secondsLeft * 1000;

    sendButton.disabled = true;

    function showTimeLeft() {
        const left = Math.ceil((endTime - Date.now()) / 1000);

        if (left <= 0) {
            clearInterval(timer);
            countdownBox.textContent = 'You can ask for another link now.';
            sendButton.disabled = false;
            return;
        }

        const minutes = Math.floor(left / 60);
        const seconds = String(left % 60).padStart(2, '0');   // 5 becomes 05
        countdownBox.textContent = 'You can ask for another link in ' + minutes + ':' + seconds + '.';
    }

    const timer = setInterval(showTimeLeft, 1000);
    showTimeLeft();   // show the first value at once, without waiting a second
}
