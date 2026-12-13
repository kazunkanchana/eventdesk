<?php
// my-registrations.php: a participant's registrations and QR code (FR-12).
// Registration is built in the next stage, so this page shows the planned layout with sample data.

require_once __DIR__ . '/includes/init.php';
require_role('participant');   // only participants may open this page

$currentUser = current_user();

// Sample rows that match the wireframe. They will come from the registrations table later.
$sampleRows = array(
    array('event' => 'Good Agricultural Practices Workshop', 'dates' => '5 to 6 Dec', 'status' => 'Registered', 'attended' => '0 of 3', 'action' => 'Show QR | Cancel'),
    array('event' => 'Data Collection with KoboToolbox', 'dates' => '2 Oct', 'status' => 'Completed', 'attended' => '2 of 2', 'action' => 'Download certificate'),
    array('event' => 'Research Methods Seminar', 'dates' => '20 Sep', 'status' => 'Cancelled', 'attended' => '-', 'action' => '-'),
);

$pageTitle = 'My registrations';
require __DIR__ . '/includes/header.php';
?>

<div class="alert alert-info small">
  <strong>Planned layout with sample data.</strong>
  Registration, QR codes and certificates are built in the next stages of the project.
</div>

<h1 class="h3 mb-3">My registrations</h1>

<div class="row g-4">

  <!-- Left: registrations table -->
  <div class="col-lg-7">
    <div class="table-responsive">
      <table class="table table-bordered bg-white align-middle small">
        <thead class="table-light">
          <tr>
            <th>Event</th>
            <th>Dates</th>
            <th>Status</th>
            <th>Attended</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($sampleRows as $row) { ?>
            <?php
            // Badge colour for the status
            $badgeClass = 'bg-primary';
            if ($row['status'] === 'Completed') {
                $badgeClass = 'bg-success';
            } elseif ($row['status'] === 'Cancelled') {
                $badgeClass = 'bg-secondary';
            }
            ?>
            <tr>
              <td><?php echo e($row['event']); ?></td>
              <td><?php echo e($row['dates']); ?></td>
              <td><span class="badge <?php echo $badgeClass; ?>"><?php echo e($row['status']); ?></span></td>
              <td><?php echo e($row['attended']); ?></td>
              <td class="text-muted"><?php echo e($row['action']); ?></td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Right: QR code card -->
  <div class="col-lg-5">
    <div class="card shadow-sm text-center">
      <div class="card-body">
        <h2 class="h5">Your check-in QR code</h2>
        <p class="text-muted small">Good Agricultural Practices Workshop (sample)</p>

        <!-- A drawing that looks like a QR code. The real code is generated with endroid/qr-code later. -->
        <svg width="180" height="180" viewBox="0 0 21 21" class="border p-2 mb-3" role="img" aria-label="Sample QR code">
          <rect width="21" height="21" fill="#ffffff"/>
          <path fill="#212529" d="M0 0h7v7h-7z M1 1v5h5v-5z M2 2h3v3h-3z
                                  M14 0h7v7h-7z M15 1v5h5v-5z M16 2h3v3h-3z
                                  M0 14h7v7h-7z M1 15v5h5v-5z M2 16h3v3h-3z
                                  M8 1h1v1h-1z M10 0h2v1h-2z M9 3h2v1h-2z M8 5h1v2h-1z M11 5h2v1h-2z
                                  M0 8h2v1h-2z M3 9h2v1h-2z M5 8h1v2h-1z M8 8h3v1h-3z M12 9h2v2h-2z
                                  M15 8h2v1h-2z M18 9h3v1h-3z M9 10h2v2h-2z M1 11h3v1h-3z M6 11h2v1h-2z
                                  M14 11h1v2h-1z M16 12h3v1h-3z M8 13h3v1h-3z M12 14h2v1h-2z M19 13h2v2h-2z
                                  M8 15h1v2h-1z M10 16h3v1h-3z M15 15h2v2h-2z M18 16h2v1h-2z M9 18h2v2h-2z
                                  M12 19h3v1h-3z M16 18h1v3h-1z M18 19h3v1h-3z"/>
        </svg>

        <p class="small text-muted">Show this code at the desk for every session.
          It holds only a random code, not your personal details.</p>
        <button type="button" class="btn btn-outline-secondary" disabled>Download QR code</button>
      </div>
    </div>
  </div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
