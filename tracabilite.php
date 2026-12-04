<?php
session_start();
require_once 'config/database.php';
require_once 'includes/blockchain.php';

if (!isset($_SESSION['id_utilisateur'])) {
    header("Location: login.php");
    exit();
}
$idUser = (int) $_SESSION['id_utilisateur'];
$auth = bc_authorize($conn, $idUser, BC_PERM_GERER_ROLES, 'Consulter la traçabilité des rôles');

$events = [];
$journal = [];
$err = null;
$names = [];
if ($auth['ok']) {
    try { $events = bc_get_role_events(); } catch (Throwable $e) { $err = $e->getMessage(); }
    foreach ($conn->query("SELECT nom, prenom, wallet_address FROM utilisateurs WHERE wallet_address IS NOT NULL") as $r) {
        $names[strtolower($r['wallet_address'])] = $r['prenom'] . ' ' . $r['nom'];
    }
    $journal = $conn->query(
        "SELECT j.*, u.nom, u.prenom FROM journal_acces j LEFT JOIN utilisateurs u ON u.id_utilisateur = j.id_utilisateur
          ORDER BY j.id_journal DESC LIMIT 50"
    )->fetchAll(PDO::FETCH_ASSOC);
}
$who = function (string $addr) use ($names) {
    $n = $names[strtolower($addr)] ?? null;
    return ($n ? '<strong>' . htmlspecialchars($n) . '</strong><br>' : '') . '<span class="mono">' . htmlspecialchars($addr) . '</span>';
};
$badge = [0 => 'aucun', 1 => 'admin', 2 => 'medecin', 3 => 'secretaire'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Traçabilité - RBAC blockchain</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="Assets/css/global.css">
    <link rel="stylesheet" href="Assets/css/blockchain.css">
</head>
<body>
<?php include 'includes/sidebar.php'; ?>
<main class="main-area">
    <header class="topbar">
        <h2><i class="fa-solid fa-clock-rotate-left"></i> Traçabilité des rôles</h2>
        <div class="topbar-right"><div class="profile-pill"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></div></div>
    </header>
    <div class="page-content">
    <?php if (!$auth['ok']): ?>
        <div class="alert alert-error"><i class="fa-solid fa-lock"></i> <?= htmlspecialchars($auth['message']) ?></div>
    <?php else: ?>
        <?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>
        <div class="card">
            <h3><i class="fa-solid fa-cubes"></i> Événements enregistrés sur la blockchain</h3>
            <p class="muted" style="margin-bottom:10px;font-size:.85rem">Lus directement dans les journaux (<code>RoleAssigned</code> / <code>RoleRevoked</code>) du contrat : immuables et non modifiables par l'application.</p>
            <table>
                <thead><tr><th>Date</th><th>Événement</th><th>Utilisateur</th><th>Rôle</th><th>Effectué par</th><th>Bloc / Tx</th></tr></thead>
                <tbody>
                <?php foreach ($events as $e): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i:s', $e['timestamp']) ?></td>
                        <td><span class="badge <?= $e['type'] === 'Attribution' ? 'badge-ok' : 'badge-ko' ?>"><?= $e['type'] ?></span></td>
                        <td><?= $who($e['user']) ?></td>
                        <td>
                            <?php if ($e['type'] === 'Attribution'): ?>
                                <?= BC_ROLES[$e['previous']] ?> → <span class="badge badge-<?= $badge[$e['role']] ?>"><?= BC_ROLES[$e['role']] ?></span>
                            <?php else: ?>
                                <?= BC_ROLES[$e['previous']] ?> → <span class="badge badge-aucun">Aucun</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $who($e['by']) ?></td>
                        <td>#<?= $e['block'] ?><br><span class="mono"><?= bc_short($e['tx']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$events): ?><tr><td colspan="6" class="muted">Aucun événement.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h3><i class="fa-solid fa-shield-halved"></i> Journal des accès aux dossiers (50 derniers)</h3>
            <table>
                <thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Décision du contrat</th><th>Détail</th></tr></thead>
                <tbody>
                <?php foreach ($journal as $j): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i:s', strtotime($j['date_action'])) ?></td>
                        <td><?= htmlspecialchars(trim(($j['prenom'] ?? '') . ' ' . ($j['nom'] ?? ''))) ?></td>
                        <td><?= htmlspecialchars($j['action']) ?></td>
                        <td><span class="badge <?= $j['autorise'] ? 'badge-ok' : 'badge-ko' ?>"><?= $j['autorise'] ? 'Autorisé' : 'Refusé' ?></span></td>
                        <td class="muted"><?= htmlspecialchars($j['detail'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$journal): ?><tr><td colspan="5" class="muted">Aucune entrée.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    </div>
</main>
</body>
</html>
