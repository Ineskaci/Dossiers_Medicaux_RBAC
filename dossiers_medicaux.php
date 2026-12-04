<?php
session_start();
require_once 'config/database.php';
require_once 'includes/blockchain.php';
require_once 'includes/csrf.php';

if (!isset($_SESSION['id_utilisateur'])) {
    header("Location: login.php");
    exit();
}
$idUser = (int) $_SESSION['id_utilisateur'];

// ─────────────── Ajout d'un dossier : autorisé SEULEMENT si le contrat dit oui ───────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ajouter') {
    if (!csrf_verify()) {
        $_SESSION['bc_error'] = "Jeton CSRF invalide. Veuillez recharger la page.";
    } else {
        $auth = bc_authorize($conn, $idUser, BC_PERM_AJOUTER, 'Ajouter un dossier médical');
        if (!$auth['ok']) {
            $_SESSION['bc_error'] = $auth['message'];
        } else {
            $nom = trim($_POST['patient_nom'] ?? '');
            $prenom = trim($_POST['patient_prenom'] ?? '');
            $naissance = $_POST['date_naissance'] ?? '';
            $diagnostic = trim($_POST['diagnostic'] ?? '');
            if ($nom === '' || $prenom === '' || $diagnostic === '') {
                $_SESSION['bc_error'] = "Nom, prénom et diagnostic sont obligatoires.";
            } elseif ($naissance !== '' && $naissance > date('Y-m-d')) {
                $_SESSION['bc_error'] = "La date de naissance ne peut pas être dans le futur.";
            } else {
                $stmt = $conn->prepare("INSERT INTO dossiers_medicaux (patient_nom, patient_prenom, date_naissance, diagnostic, traitement, notes, id_utilisateur, wallet_auteur) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$nom, $prenom, $naissance ?: null, $diagnostic, trim($_POST['traitement'] ?? ''), trim($_POST['notes'] ?? ''), $idUser, $auth['wallet']]);
                $_SESSION['bc_success'] = "Dossier médical ajouté (autorisé par le contrat : " . BC_ROLES[$auth['role']] . ").";
            }
        }
    }
    header("Location: dossiers_medicaux.php");
    exit();
}

$flashError = $_SESSION['bc_error'] ?? null;
$flashSuccess = $_SESSION['bc_success'] ?? null;
unset($_SESSION['bc_error'], $_SESSION['bc_success']);

// ─────────────── Consultation : également soumise au contrat ───────────────
$nodeUp = bc_available();
$wallet = bc_user_wallet($conn, $idUser);
$role = 0;
$perms = [];
if ($nodeUp && $wallet) {
    $role = bc_get_role($wallet);
    foreach (BC_PERM_LABELS as $p => $label) $perms[$p] = bc_has_permission($wallet, $p);
}
$consult = bc_authorize($conn, $idUser, BC_PERM_CONSULTER, 'Consulter les dossiers médicaux');

$dossiers = [];
if ($consult['ok']) {
    $dossiers = $conn->query(
        "SELECT d.*, u.nom AS u_nom, u.prenom AS u_prenom
           FROM dossiers_medicaux d
           LEFT JOIN utilisateurs u ON u.id_utilisateur = d.id_utilisateur
          ORDER BY d.id_dossier DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
}
$badgeClass = [0 => 'aucun', 1 => 'admin', 2 => 'medecin', 3 => 'secretaire'][$role];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dossiers médicaux - RBAC blockchain</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="Assets/css/global.css">
    <link rel="stylesheet" href="Assets/css/blockchain.css">
</head>
<body>
<?php include 'includes/sidebar.php'; ?>
<main class="main-area">
    <header class="topbar">
        <h2><i class="fa-solid fa-file-medical"></i> Dossiers médicaux</h2>
        <div class="topbar-right">
            <div class="profile-pill"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></div>
        </div>
    </header>

    <div class="page-content">
        <?php if ($flashError): ?><div class="alert alert-error"><i class="fa-solid fa-ban"></i> <?= htmlspecialchars($flashError) ?></div><?php endif; ?>
        <?php if ($flashSuccess): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flashSuccess) ?></div><?php endif; ?>
        <?php if (!$nodeUp): ?>
            <div class="alert alert-warn"><i class="fa-solid fa-plug-circle-xmark"></i> Blockchain injoignable ou contrat non déployé : par sécurité, tous les accès sont refusés. (Lancez <code>npx hardhat node</code> puis <code>npm run deploy</code>.)</div>
        <?php endif; ?>

        <div class="grid-2">
            <div class="card">
                <h3><i class="fa-solid fa-id-badge"></i> Mon identité on-chain</h3>
                <?php if ($wallet): ?>
                    <p>Wallet : <span class="mono"><?= htmlspecialchars($wallet) ?></span></p>
                    <p style="margin-top:8px">Rôle (lu dans le contrat) : <span class="badge badge-<?= $badgeClass ?>"><?= BC_ROLES[$role] ?></span></p>
                <?php else: ?>
                    <p class="muted">Aucun wallet lié à ce compte. Un administrateur doit vous attribuer un rôle (page « Rôles blockchain »).</p>
                <?php endif; ?>
            </div>
            <div class="card">
                <h3><i class="fa-solid fa-key"></i> Mes autorisations</h3>
                <ul class="perm-list">
                    <?php foreach (BC_PERM_LABELS as $p => $label): ?>
                        <li><span><?= $label ?></span>
                            <?php if (!empty($perms[$p])): ?><span class="badge badge-ok">Autorisé</span><?php else: ?><span class="badge badge-ko">Refusé</span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="grid-2" style="grid-template-columns: 2fr 1fr; align-items:start">
            <div class="card">
                <h3><i class="fa-solid fa-folder-open"></i> Consultation des dossiers</h3>
                <?php if (!$consult['ok']): ?>
                    <div class="alert alert-error"><i class="fa-solid fa-lock"></i> <?= htmlspecialchars($consult['message']) ?></div>
                <?php elseif (!$dossiers): ?>
                    <p class="muted">Aucun dossier médical pour le moment.</p>
                <?php else: ?>
                    <table>
                        <thead><tr><th>Date</th><th>Patient</th><th>Diagnostic</th><th>Traitement / Notes</th><th>Ajouté par</th></tr></thead>
                        <tbody>
                        <?php foreach ($dossiers as $d): ?>
                            <tr>
                                <td><?= date('d/m/Y H:i', strtotime($d['date_creation'])) ?></td>
                                <td><strong><?= htmlspecialchars($d['patient_nom'] . ' ' . $d['patient_prenom']) ?></strong><?php if (!empty($d['date_naissance'])): ?><br><span class="muted">né(e) le <?= date('d/m/Y', strtotime($d['date_naissance'])) ?></span><?php endif; ?></td>
                                <td><?= htmlspecialchars($d['diagnostic']) ?></td>
                                <td><?= nl2br(htmlspecialchars($d['traitement'] ?? '')) ?><?php if (!empty($d['notes'])): ?><br><span class="muted"><?= nl2br(htmlspecialchars($d['notes'])) ?></span><?php endif; ?></td>
                                <td><?= htmlspecialchars(trim(($d['u_prenom'] ?? '') . ' ' . ($d['u_nom'] ?? ''))) ?><br><span class="mono"><?= $d['wallet_auteur'] ? bc_short($d['wallet_auteur']) : '' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="card">
                <h3><i class="fa-solid fa-file-circle-plus"></i> Ajouter un dossier</h3>
                <p class="muted" style="margin-bottom:12px;font-size:.85rem">Le formulaire est toujours visible : c'est le contrat intelligent qui autorise ou refuse l'opération.</p>
                <form method="POST" class="form-grid">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="ajouter">
                    <div><label>Nom du patient</label><input type="text" name="patient_nom" required maxlength="100"></div>
                    <div><label>Prénom du patient</label><input type="text" name="patient_prenom" required maxlength="100"></div>
                    <div><label>Date de naissance</label><input type="date" name="date_naissance"></div>
                    <div><label>Diagnostic</label><input type="text" name="diagnostic" required maxlength="255"></div>
                    <div><label>Traitement</label><textarea name="traitement"></textarea></div>
                    <div><label>Notes</label><textarea name="notes"></textarea></div>
                    <button type="submit" class="btn-green"><i class="fa-solid fa-plus"></i> Ajouter le dossier</button>
                </form>
            </div>
        </div>
    </div>
</main>
</body>
</html>
