<?php
// À exécuter UNE SEULE FOIS (après database.sql) : crée le compte administrateur.
// Son wallet = déployeur du contrat (config/blockchain.json) ou, à défaut, le compte #0 de Hardhat.
require_once 'config/database.php';
$cfg = is_file(__DIR__ . '/config/blockchain.json') ? json_decode(file_get_contents(__DIR__ . '/config/blockchain.json'), true) : null;
$wallet = $cfg['deployer'] ?? '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266';
try {
    $conn->prepare("INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, wallet_address) VALUES ('Admin', 'Système', 'admin@cabinet.com', ?, ?)")
         ->execute([password_hash('admin123', PASSWORD_DEFAULT), $wallet]);
    echo "Administrateur créé : <strong>admin@cabinet.com</strong> / <strong>admin123</strong><br>Wallet : $wallet";
} catch (PDOException $e) {
    echo "Erreur : " . htmlspecialchars($e->getMessage());
}
