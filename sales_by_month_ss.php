<?php
// หน้านี้รวมเข้ากับหน้ายอดขายของพนักงานแล้ว เก็บ URL เดิมไว้ให้ลิงก์เก่าใช้ได้
require 'partials/auth.php';
require_role('admin');
header('Location: sales_details.php?' . http_build_query(['user_id' => intval($_GET['user_id'] ?? 0), 'year' => intval($_GET['year'] ?? date('Y')), 'month' => intval($_GET['month'] ?? date('n'))]));
