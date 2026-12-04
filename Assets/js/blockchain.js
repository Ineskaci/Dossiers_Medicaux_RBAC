/**
 * Assets/js/blockchain.js – Ethers.js v6 + MetaMask
 * Dépend de : window.BC (config injectée par PHP) et de la lib `ethers` (UMD).
 */
const BCApp = (() => {
  const ROLE_LABELS = { 0: "Aucun", 1: "Administrateur", 2: "Médecin", 3: "Secrétaire médicale" };
  let provider = null;
  let signer = null;
  let account = null;

  const hexChain = () => "0x" + Number(BC.chainId).toString(16);

  function explainError(e) {
    let name = e?.revert?.name || e?.info?.error?.data?.errorName;
    if (!name) {
      // Décodage manuel de l'erreur personnalisée du contrat à partir des données de revert.
      for (const d of [e?.data, e?.info?.error?.data, e?.error?.data]) {
        const hex = typeof d === "string" ? d : d?.data;
        if (typeof hex === "string" && hex.startsWith("0x") && hex.length >= 10) {
          try { name = new ethers.Interface(BC.abi).parseError(hex)?.name; } catch (_) {}
          if (name) break;
        }
      }
    }
    const map = {
      NotAdmin: "Refusé par le contrat intelligent : seul un administrateur peut attribuer ou révoquer des rôles.",
      LastAdmin: "Refusé : impossible de retirer le dernier administrateur.",
      InvalidRole: "Rôle invalide.",
      InvalidAddress: "Adresse invalide.",
      NoRoleToRevoke: "Cet utilisateur n'a aucun rôle à révoquer.",
    };
    if (name && map[name]) return map[name];
    if (e?.code === "ACTION_REJECTED" || e?.code === 4001) return "Transaction rejetée dans MetaMask.";
    return e?.shortMessage || e?.message || String(e);
  }

  async function ensureNetwork() {
    try {
      await window.ethereum.request({ method: "wallet_switchEthereumChain", params: [{ chainId: hexChain() }] });
    } catch (err) {
      if (err.code === 4902 || err?.data?.originalError?.code === 4902) {
        await window.ethereum.request({
          method: "wallet_addEthereumChain",
          params: [{
            chainId: hexChain(),
            chainName: "Blockchain locale (Cabinet Médical)",
            rpcUrls: [BC.rpcUrl],
            nativeCurrency: { name: "Ether", symbol: "ETH", decimals: 18 },
          }],
        });
      } else {
        throw err;
      }
    }
  }

  async function reconnect() {
    if (!window.ethereum) return null;
    const accounts = await window.ethereum.request({ method: "eth_accounts" });
    if (!accounts || accounts.length === 0) return null;
    const p = new ethers.BrowserProvider(window.ethereum);
    const net = await p.getNetwork();
    if (Number(net.chainId) !== Number(BC.chainId)) return null;
    provider = p;
    signer = await provider.getSigner();
    account = await signer.getAddress();
    return account;
  }

  async function connect() {
    if (!window.ethereum) throw new Error("MetaMask n'est pas installé dans ce navigateur.");
    await window.ethereum.request({ method: "eth_requestAccounts" });
    await ensureNetwork();
    provider = new ethers.BrowserProvider(window.ethereum);
    signer = await provider.getSigner();
    account = await signer.getAddress();
    return account;
  }

  const contract = (runner) => new ethers.Contract(BC.address, BC.abi, runner);

  async function roleOf(addr) {
    return Number(await contract(provider).getRole(addr));
  }

  /** Envoie la transaction signée par MetaMask et attend la confirmation. */
  async function requireAdmin() {
    if (!signer) await connect();
    if ((await roleOf(account)) !== 1) {
      throw new Error("Refusé par le contrat intelligent : le compte MetaMask connecté (" + account.slice(0, 8) + "…) n'est pas administrateur, seul un administrateur peut attribuer ou révoquer des rôles.");
    }
  }

  async function assignRole(addr, roleId) {
    await requireAdmin();
    const tx = await contract(signer).assignRole(addr, roleId);
    const receipt = await tx.wait();
    return { hash: tx.hash, block: receipt.blockNumber };
  }

  async function revokeRole(addr) {
    await requireAdmin();
    const tx = await contract(signer).revokeRole(addr);
    const receipt = await tx.wait();
    return { hash: tx.hash, block: receipt.blockNumber };
  }

  return { connect, reconnect, roleOf, assignRole, revokeRole, explainError, ROLE_LABELS, get account() { return account; } };
})();
