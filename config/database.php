<?php
// Paramètres de connexion au serveur local (XAMPP/WAMP)
$host = "localhost";
$db_name = "cabinet_medical";
$username = "root"; // Par défaut, l'utilisateur est 'root'
$password = "";     // Par défaut, le mot de passe est vide

try {
    $conn = new PDO("mysql:host=" . $host . ";dbname=" . $db_name . ";charset=utf8", $username, $password);
    // Configuration pour afficher les erreurs SQL
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $exception) {
    echo "Erreur de connexion : " . $exception->getMessage();
}
?>