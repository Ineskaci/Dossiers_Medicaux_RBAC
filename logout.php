<?php
session_start();
session_destroy(); // Détruit toutes les données de la session
header("Location: login.php"); // Renvoie vers la page de connexion
exit();
?>