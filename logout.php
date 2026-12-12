<?php
require __DIR__ . '/inc/bootstrap.php';

logout_user();
session_start();
flash('Je bent uitgelogd.');
redirect('login.php');
