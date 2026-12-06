<?php

require_once __DIR__ . '/includes/auth.php';

sigaa_logout();

header('Location: index.php?logout=1');
exit;
