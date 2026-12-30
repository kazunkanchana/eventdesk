// emails.js: sends the waiting emails from the browser, one after another, while the page is open.
// footer.php adds this file only for an organiser or admin, and only when emails are waiting.
// If the page is closed too early, the next page carries on, or Windows Task Scheduler does.

const emailStatus = document.getElementById('email-status');

function sendNextEmail() {
    const formData = new FormData();
    formData.append('csrf_token', emailStatus.dataset.token);

    fetch('emails-send.php', { method: 'POST', body: formData })
        .then(function (response) {
            return response.json();
        })
        .then(function (answer) {
            showNext(answer);
        })
        .catch(function () {
            // Logged out, or no connection. The emails are safe in the database and go out later.
            emailStatus.textContent = 'The emails are saved and will be sent later.';
        });
}

// showNext() shows how many are left and decides when to ask again
function showNext(answer) {
    if (answer.waiting > 0) {
        emailStatus.textContent = 'Sending emails in the background. Still waiting: ' + answer.waiting + '.';

        // After a failed email wait longer, because the mail service may be down for a moment
        let seconds = 3;
        if (answer.result === 'failed') {
            seconds = 30;
        }
        setTimeout(sendNextEmail, seconds * 1000);
        return;
    }

    if (answer.result === 'failed') {
        emailStatus.textContent = 'An email could not be sent. The admin can send it again.';
    } else {
        emailStatus.textContent = 'All emails have been sent.';
    }
}

sendNextEmail();
