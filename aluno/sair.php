<?php
require __DIR__ . '/../includes/app.php';
unset($_SESSION['aluno_id'], $_SESSION['aluno_google']);
session_regenerate_id(true);
redirecionar('../login.php');
