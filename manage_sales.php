<?php
// รวมกับหน้าพนักงานแล้ว คง URL เดิมไว้
require 'partials/auth.php';
require_role('admin');
header('Location: manage_users.php' . (isset($_GET['year']) ? '?year=' . intval($_GET['year']) : ''));
