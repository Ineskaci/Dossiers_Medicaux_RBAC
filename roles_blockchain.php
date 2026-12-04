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

// Seul un administrateur ON-CHAIN (permission GererRoles) voit cette page.
$auth = bc_authorize($conn, $idUser, BC_PERM_GERER_ROLES, 'Accéder à la gestion des rôles');

$flash = null; $flashType = 'success';
if ($auth['ok'] && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'creer_utilisateur') {
    if (!csrf_verify()) {
        $flash = "Jeton CSRF invalide. Veuillez recharger la page."; $flashType = 'error';
    } else {
        $nom = trim($_POST['nom'] ?? ''); $prenom = trim($_POST['prenom'] ?? '');
        $email = trim($_POST['email'] ?? ''); $pwd = $_POST['password'] ?? '';
        if ($nom === '' || $prenom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pwd) < 6) {
            $flash = "Nom, prénom, email valide et mot de passe (6 caractères min.) obligatoires."; $flashType = 'error';
        } else {
            try {
                $conn->prepare("INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe) VALUES (?, ?, ?, ?)")
                     ->execute([$nom, $prenom, $email, password_hash($pwd, PASSWORD_DEFAULT)]);
                $flash = "Utilisateur créé. Attribuez-lui maintenant un rôle on-chain.";
            } catch (PDOException $e) {
                $flash = $e->getCode() == 23000 ? "Cet email est déjà utilisé." : "Erreur base de données."; $flashType = 'error';
            }
        }
    }
}

$users = [];
if ($auth['ok']) {
    $users = $conn->query("SELECT id_utilisateur, nom, prenom, email, wallet_address FROM utilisateurs ORDER BY nom, prenom")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($users as &$u) {
        $u['chain_role'] = 0;
        if ($u['wallet_address']) {
            try { $u['chain_role'] = bc_get_role($u['wallet_address']); } catch (Throwable $e) {}
        }
    }
    unset($u);
}
$badge = [0 => 'aucun', 1 => 'admin', 2 => 'medecin', 3 => 'secretaire'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rôles blockchain - RBAC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="Assets/css/global.css">
    <link rel="stylesheet" href="Assets/css/blockchain.css">
</head>
<body>
<?php include 'includes/sidebar.php'; ?>
<main class="main-area">
    <header class="topbar">
        <h2><i class="fa-solid fa-link"></i> Gestion des rôles (blockchain)</h2>
        <div class="topbar-right"><div class="profile-pill"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></div></div>
    </header>
    <div class="page-content">
    <?php if (!$auth['ok']): ?>
        <div class="alert alert-error"><i class="fa-solid fa-lock"></i> <?= htmlspecialchars($auth['message']) ?></div>
    <?php else: ?>
        <div class="card">
            <h3><i class="fa-solid fa-wallet"></i> Portefeuille MetaMask</h3>
            <div class="wallet-bar">
                <button class="btn-green" id="btnConnect"><i class="fa-solid fa-plug"></i> Connecter MetaMask</button>
                <span id="walletInfo" class="muted">Non connecté. Les transactions d'attribution doivent être signées par un compte <strong>Administrateur</strong>.</span>
            </div>
            <div id="txStatus"></div>
        </div>

        <?php if ($flash): ?><div class="alert alert-<?= $flashType ?>"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
        <div class="card">
            <h3><i class="fa-solid fa-user-plus"></i> Créer un compte utilisateur</h3>
            <form method="POST" class="form-grid" style="grid-template-columns: repeat(4, 1fr) auto; align-items:end">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="creer_utilisateur">
                <div><label>Nom</label><input name="nom" required></div>
                <div><label>Prénom</label><input name="prenom" required></div>
                <div><label>Email</label><input type="email" name="email" required></div>
                <div><label>Mot de passe</label><input type="password" name="password" required minlength="6"></div>
                <button class="btn-green" type="submit">Créer</button>
            </form>
        </div>

        <div class="card">
            <h3>Utilisateurs de l'application</h3>
            <table>
                <thead><tr><th>Utilisateur</th><th>Email</th><th>Wallet lié</th><th>Rôle on-chain</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($u['nom'] . ' ' . $u['prenom']) ?></strong></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td class="mono"><?= $u['wallet_address'] ? htmlspecialchars($u['wallet_address']) : '<span class="muted">—</span>' ?></td>
                        <td><span class="badge badge-<?= $badge[$u['chain_role']] ?>"><?= BC_ROLES[$u['chain_role']] ?></span></td>
                        <td>
                            <button class="btn-outline" onclick="openAssign(<?= (int) $u['id_utilisateur'] ?>, <?= htmlspecialchars(json_encode($u['nom'] . ' ' . $u['prenom']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($u['wallet_address'] ?? ''), ENT_QUOTES) ?>, <?= (int) $u['chain_role'] ?>)"><i class="fa-solid fa-user-tag"></i> Attribuer</button>
                            <?php if ($u['chain_role'] != 0): ?>
                                <button class="btn-outline" style="color:#c62828" onclick="revoke(<?= htmlspecialchars(json_encode($u['wallet_address']), ENT_QUOTES) ?>)"><i class="fa-solid fa-user-slash"></i> Révoquer</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    </div>
</main>

<?php if ($auth['ok']): ?>
<div id="modalAssign" class="modal">
    <div class="modal-content">
        <h3>Attribuer un rôle</h3>
        <p id="assignWho" class="muted"></p>
        <label>Adresse du wallet (0x…)</label>
        <input type="text" id="assignWallet" placeholder="0x…" spellcheck="false">
        <label>Rôle</label>
        <select id="assignRole">
            <option value="2">Médecin</option>
            <option value="3">Secrétaire médicale</option>
            <option value="1">Administrateur</option>
        </select>
        <div class="flex-buttons">
            <button class="btn-outline" onclick="document.getElementById('modalAssign').style.display='none'">Annuler</button>
            <button class="btn-green" id="btnAssign">Signer avec MetaMask</button>
        </div>
    </div>
</div>

<script>window.BC = <?= json_encode(bc_public_config()) ?>;</script>
<script src="Assets/js/vendor/ethers.umd.min.js"></script>
<script src="Assets/js/blockchain.js"></script>
<script>
let currentUserId = null;
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const status = (cls, html) => document.getElementById('txStatus').innerHTML = `<div class="alert alert-${cls}">${html}</div>`;
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

async function renderWalletInfo(acc) {
  const r = await BCApp.roleOf(acc);
  document.getElementById('walletInfo').innerHTML =
    `Connecté : <span class="mono">${esc(acc)}</span> — rôle : <span class="badge badge-${r==1?'admin':r==2?'medecin':r==3?'secretaire':'aucun'}">${BCApp.ROLE_LABELS[r]}</span>`
    + (r !== 1 ? ' <span style="color:#c62828">⚠ ce compte n\'est pas administrateur : le contrat rejettera les transactions.</span>' : '');
}

(async () => {
  try {
    const acc = await BCApp.reconnect();
    if (acc) await renderWalletInfo(acc);
  } catch (_) {}
})();

document.getElementById('btnConnect').onclick = async () => {
  try {
    const acc = await BCApp.connect();
    await renderWalletInfo(acc);
  } catch (e) { status('error', esc(BCApp.explainError(e))); }
};

function openAssign(id, name, wallet, role) {
  currentUserId = id;
  document.getElementById('assignWho').textContent = name;
  document.getElementById('assignWallet').value = wallet || '';
  if (role) document.getElementById('assignRole').value = role;
  document.getElementById('modalAssign').style.display = 'flex';
}

document.getElementById('btnAssign').onclick = async () => {
  const wallet = document.getElementById('assignWallet').value.trim();
  const role = Number(document.getElementById('assignRole').value);
  if (!/^0x[0-9a-fA-F]{40}$/.test(wallet)) { alert('Adresse de wallet invalide.'); return; }
  document.getElementById('modalAssign').style.display = 'none';
  try {
    status('info', 'Confirmez la transaction dans MetaMask…');
    const res = await BCApp.assignRole(wallet, role);
    status('info', `Transaction minée (bloc ${res.block}). Liaison du wallet au compte…`);
    const fd = new FormData();
    fd.append('action', 'link');
    fd.append('id_utilisateur', currentUserId);
    fd.append('wallet', wallet);
    fd.append('csrf_token', CSRF_TOKEN);
    const r = await fetch('api/blockchain_link_wallet.php', { method: 'POST', body: fd });
    const j = await r.json();
    if (!j.success) throw new Error(j.message);
    status('success', `Rôle attribué on-chain. Tx : <span class="mono">${esc(res.hash)}</span>`);
    setTimeout(() => location.reload(), 1500);
  } catch (e) { status('error', esc(BCApp.explainError(e))); }
};

async function revoke(wallet) {
  if (!confirm('Révoquer le rôle de ' + wallet + ' ?')) return;
  try {
    status('info', 'Confirmez la transaction dans MetaMask…');
    const res = await BCApp.revokeRole(wallet);
    status('info', `Transaction minée (bloc ${res.block}). Déliaison du wallet…`);
    const fd = new FormData();
    fd.append('action', 'unlink');
    fd.append('wallet', wallet);
    fd.append('csrf_token', CSRF_TOKEN);
    const r = await fetch('api/blockchain_link_wallet.php', { method: 'POST', body: fd });
    const j = await r.json();
    if (!j.success) throw new Error(j.message);
    status('success', `Rôle révoqué on-chain. Tx : <span class="mono">${esc(res.hash)}</span>`);
    setTimeout(() => location.reload(), 1500);
  } catch (e) { status('error', esc(BCApp.explainError(e))); }
}
</script>
<?php endif; ?>
</body>
</html>
