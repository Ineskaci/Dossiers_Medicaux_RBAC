<?php
/**
 * includes/blockchain.php
 * Pont PHP <-> blockchain locale (Ganache / Hardhat) via JSON-RPC.
 *
 * Le contrôle d'accès est fait CÔTÉ SERVEUR en interrogeant le contrat
 * intelligent (eth_call, lecture seule, sans gas) : si la blockchain est
 * injoignable ou si le contrat répond "non", l'opération est REFUSÉE.
 */

const BC_ROLES = [0 => 'Aucun', 1 => 'Administrateur', 2 => 'Médecin', 3 => 'Secrétaire médicale'];
const BC_PERM_CONSULTER = 0;
const BC_PERM_AJOUTER = 1;
const BC_PERM_GERER_ROLES = 2;
const BC_PERM_LABELS = [
    BC_PERM_CONSULTER => 'Consulter les dossiers',
    BC_PERM_AJOUTER => 'Ajouter un dossier',
    BC_PERM_GERER_ROLES => 'Gérer les rôles',
];

/** Charge config/blockchain.json (généré par `npm run deploy`). null si absent. */
function bc_config(): ?array
{
    static $cfg = false;
    if ($cfg === false) {
        $file = __DIR__ . '/../config/blockchain.json';
        $cfg = is_file($file) ? json_decode(file_get_contents($file), true) : null;
    }
    return $cfg;
}

function bc_is_address($a): bool
{
    return is_string($a) && preg_match('/^0x[0-9a-fA-F]{40}$/', $a) === 1;
}

/** Appel JSON-RPC brut. Lève une RuntimeException en cas d'échec. */
function bc_rpc(string $method, array $params = [])
{
    $cfg = bc_config();
    if (!$cfg) throw new RuntimeException("Contrat non déployé (config/blockchain.json introuvable).");

    $payload = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => $payload,
        'timeout' => 5,
        'ignore_errors' => true,
    ]]);
    $raw = @file_get_contents($cfg['rpcUrl'], false, $ctx);
    if ($raw === false) throw new RuntimeException("Nœud blockchain injoignable (" . $cfg['rpcUrl'] . ").");
    $res = json_decode($raw, true);
    if (!is_array($res)) throw new RuntimeException("Réponse JSON-RPC invalide.");
    if (isset($res['error'])) throw new RuntimeException("Erreur RPC : " . ($res['error']['message'] ?? 'inconnue'));
    return $res['result'];
}

/** eth_call vers le contrat : sélecteur + arguments (mots de 32 octets hex). */
function bc_call(string $selector, array $words): string
{
    $cfg = bc_config();
    $data = $selector . implode('', $words);
    return bc_rpc('eth_call', [['to' => $cfg['address'], 'data' => $data], 'latest']);
}

function bc_pad_address(string $addr): string
{
    return str_pad(strtolower(substr($addr, 2)), 64, '0', STR_PAD_LEFT);
}

function bc_pad_uint(int $n): string
{
    return str_pad(dechex($n), 64, '0', STR_PAD_LEFT);
}

/** Rôle on-chain d'une adresse (0 = aucun). */
function bc_get_role(string $address): int
{
    if (!bc_is_address($address)) return 0;
    $cfg = bc_config();
    $r = bc_call($cfg['selectors']['getRole'], [bc_pad_address($address)]);
    return (int) hexdec(substr($r, -2));
}

/** Permission on-chain (appelle hasPermission du contrat). */
function bc_has_permission(string $address, int $permission): bool
{
    if (!bc_is_address($address)) return false;
    $cfg = bc_config();
    $r = bc_call($cfg['selectors']['hasPermission'], [bc_pad_address($address), bc_pad_uint($permission)]);
    return hexdec(substr($r, -2)) === 1;
}

/** Vrai si le nœud répond et que le contrat est déployé. */
function bc_available(): bool
{
    try {
        $cfg = bc_config();
        if (!$cfg) return false;
        $code = bc_rpc('eth_getCode', [$cfg['address'], 'latest']);
        return is_string($code) && strlen($code) > 2;
    } catch (Throwable $e) {
        return false;
    }
}

/** Adresse wallet liée à l'utilisateur connecté (ou null). */
function bc_user_wallet(PDO $conn, int $idUtilisateur): ?string
{
    $s = $conn->prepare("SELECT wallet_address FROM utilisateurs WHERE id_utilisateur = ?");
    $s->execute([$idUtilisateur]);
    $w = $s->fetchColumn();
    return ($w && bc_is_address($w)) ? $w : null;
}

/** Journalise une tentative d'accès (autorisée ou refusée) dans la base. */
function bc_log_access(PDO $conn, int $idUtilisateur, ?string $wallet, string $action, bool $autorise, string $detail = ''): void
{
    try {
        $s = $conn->prepare("INSERT INTO journal_acces (id_utilisateur, wallet, action, autorise, detail) VALUES (?, ?, ?, ?, ?)");
        $s->execute([$idUtilisateur, $wallet, $action, $autorise ? 1 : 0, $detail]);
    } catch (Throwable $e) {
        // Le journal ne doit jamais casser l'application.
    }
}

/**
 * Vérifie qu'un utilisateur de la session a la permission demandée sur la chaîne.
 * Retourne ['ok'=>bool, 'role'=>int, 'wallet'=>?string, 'message'=>string].
 * Échec fermé : tout problème (pas de wallet, nœud éteint...) = refus.
 */
function bc_authorize(PDO $conn, int $idUtilisateur, int $permission, string $actionLabel): array
{
    $wallet = bc_user_wallet($conn, $idUtilisateur);
    if (!$wallet) {
        $msg = "Aucun portefeuille (wallet) n'est lié à votre compte. Demandez à l'administrateur de vous attribuer un rôle.";
        bc_log_access($conn, $idUtilisateur, null, $actionLabel, false, $msg);
        return ['ok' => false, 'role' => 0, 'wallet' => null, 'message' => $msg];
    }
    try {
        $role = bc_get_role($wallet);
        $ok = bc_has_permission($wallet, $permission);
    } catch (Throwable $e) {
        $msg = "Vérification impossible : " . $e->getMessage();
        bc_log_access($conn, $idUtilisateur, $wallet, $actionLabel, false, $msg);
        return ['ok' => false, 'role' => 0, 'wallet' => $wallet, 'message' => $msg];
    }
    if ($ok) {
        bc_log_access($conn, $idUtilisateur, $wallet, $actionLabel, true, "Rôle : " . BC_ROLES[$role]);
        return ['ok' => true, 'role' => $role, 'wallet' => $wallet, 'message' => ''];
    }
    $msg = "Accès refusé par le contrat intelligent : le rôle « " . BC_ROLES[$role] . " » n'a pas la permission « " . BC_PERM_LABELS[$permission] . " ».";
    bc_log_access($conn, $idUtilisateur, $wallet, $actionLabel, false, $msg);
    return ['ok' => false, 'role' => $role, 'wallet' => $wallet, 'message' => $msg];
}

/** Lit les événements RoleAssigned / RoleRevoked du contrat (plus récents d'abord). */
function bc_get_role_events(): array
{
    $cfg = bc_config();
    $logs = bc_rpc('eth_getLogs', [[
        'fromBlock' => '0x0',
        'toBlock' => 'latest',
        'address' => $cfg['address'],
        'topics' => [[$cfg['topics']['RoleAssigned'], $cfg['topics']['RoleRevoked']]],
    ]]);

    $events = [];
    foreach ($logs as $log) {
        $words = str_split(substr($log['data'], 2), 64);
        $isAssign = strtolower($log['topics'][0]) === strtolower($cfg['topics']['RoleAssigned']);
        $events[] = [
            'type' => $isAssign ? 'Attribution' : 'Révocation',
            'user' => '0x' . substr($log['topics'][1], -40),
            'by' => '0x' . substr($log['topics'][2], -40),
            'role' => $isAssign ? (int) hexdec($words[0]) : 0,
            'previous' => (int) hexdec($isAssign ? $words[1] : $words[0]),
            'timestamp' => (int) hexdec($isAssign ? $words[2] : $words[1]),
            'block' => (int) hexdec($log['blockNumber']),
            'tx' => $log['transactionHash'],
            'logIndex' => (int) hexdec($log['logIndex']),
        ];
    }
    usort($events, fn($a, $b) => [$b['block'], $b['logIndex']] <=> [$a['block'], $a['logIndex']]);
    return $events;
}

/** Configuration publique pour Ethers.js (pas de secret dedans). */
function bc_public_config(): array
{
    $cfg = bc_config() ?? [];
    return [
        'address' => $cfg['address'] ?? null,
        'chainId' => $cfg['chainId'] ?? null,
        'rpcUrl' => $cfg['rpcUrl'] ?? null,
        'abi' => $cfg['abi'] ?? [],
    ];
}

function bc_short(string $a): string
{
    return substr($a, 0, 6) . '…' . substr($a, -4);
}
