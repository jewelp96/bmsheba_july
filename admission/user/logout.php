<?php
session_start();

// সব session clear করে দাও
session_unset();
session_destroy();

// User login পেজে redirect করো
header("Location: login.php");
exit;
