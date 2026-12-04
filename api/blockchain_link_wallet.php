<?php
// Lie ou délie un wallet d'un utilisateur APRÈS que la transaction on-chain ait été minée.
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/blockchain.php';
require_once __DIR__ . '/../includes/csrf.php';
header('Content-Type: application/json; charset=utf-8');

function out(bool $ok, string $msg) { echo json_encode(['success' => $ok, 'message' => $msg]); exit; }

if (!isset($_SESSION['id_utilisateur']) || $_SERVER['REQUEST_METHOD'] !== 'POST') out(false, "Non autorisé.");
if (!csrf_verify()) out(false, "Jeton CSRF invalide. Veuillez recharger la page.");

$auth = bc_authorize($conn, (int) $_SESSION['id_utilisateur'], BC_PERM_GERER_ROLES, 'Lier un wallet à un utilisateur');
if (!$auth['ok']) out(false, $auth['message']);

$action = $_POST['action'] ?? 'link';
$wallet = trim($_POST['wallet'] ?? '');
if (!bc_is_address($wallet)) out(false, "Adresse de wallet invalide.");

if ($action === 'unlink') {
    try {
        if (bc_get_role($wallet) !== 0) out(false, "Ce wallet possède encore un rôle dans le contrat.");
    } catch (Throwable $e) { out(false, $e->getMessage()); }

    try {
        $stmt = $conn->prepare("UPDATE utilisateurs SET wallet_address = NULL WHERE LOWER(wallet_address) = LOWER(?)");
        $stmt->execute([$wallet]);
        out(true, "Wallet délié.");
    } catch (PDOException $e) {
        out(false, "Erreur base de données.");
    }
}

$id = (int) ($_POST['id_utilisateur'] ?? 0);
if ($id <= 0) out(false, "Paramètres invalides.");

// On ne lie que des wallets qui possèdent réellement un rôle dans le contrat.
try {
    if (bc_get_role($wallet) === 0) out(false, "Ce wallet n'a aucun rôle dans le contrat.");
} catch (Throwable $e) { out(false, $e->getMessage()); }

try {
    $stmt = $conn->prepare("UPDATE utilisateurs SET wallet_address = ? WHERE id_utilisateur = ?");
    $stmt->execute([$wallet, $id]);
    out(true, "Wallet lié.");
} catch (PDOException $e) {
    out(false, $e->getCode() == 23000 ? "Ce wallet est déjà lié à un autre utilisateur." : "Erreur base de données.");
}
