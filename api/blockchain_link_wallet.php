<?php
// Lie un wallet à un utilisateur APRÈS que la transaction d'attribution ait été minée.
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/blockchain.php';
header('Content-Type: application/json; charset=utf-8');

function out(bool $ok, string $msg) { echo json_encode(['success' => $ok, 'message' => $msg]); exit; }

if (!isset($_SESSION['id_utilisateur']) || $_SERVER['REQUEST_METHOD'] !== 'POST') out(false, "Non autorisé.");

$auth = bc_authorize($conn, (int) $_SESSION['id_utilisateur'], BC_PERM_GERER_ROLES, 'Lier un wallet à un utilisateur');
if (!$auth['ok']) out(false, $auth['message']);

$id = (int) ($_POST['id_utilisateur'] ?? 0);
$wallet = $_POST['wallet'] ?? '';
if ($id <= 0 || !bc_is_address($wallet)) out(false, "Paramètres invalides.");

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
