   <?php
   require_once __DIR__ . '/includes/db.php';
   $pdo = db();
   echo 'Connected to MySQL ' . $pdo->query('SELECT VERSION()')->fetchColumn();