<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
$_SESSION = [];
session_destroy();
header('Location: masuk.php');
