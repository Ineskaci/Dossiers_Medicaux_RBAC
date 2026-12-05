# Mini-projet 02 – Application web de gestion des dossiers médicaux avec RBAC basé sur la blockchain

**Réalisé par :** Rabah DJOUAD, Nesrine KHAINE, Inas KACI

Les **rôles, autorisations et la traçabilité** sont gérés par un contrat intelligent Solidity (blockchain locale).
Les **dossiers médicaux (fictifs)** sont stockés dans MySQL.

```
Navigateur ── MetaMask + Ethers.js ──► Blockchain locale (Hardhat node / Ganache) ◄── contrat RBACMedical
     │        (attribution/révocation des rôles, signées par l'admin)                    ▲
     └── HTTP ──► PHP (XAMPP) ── JSON-RPC lecture seule (hasPermission, événements) ────┘
                    └──► MySQL : utilisateurs, dossiers_medicaux, journal_acces
```

## Correspondance avec le « Travail demandé »

| # | Exigence | Réalisation |
|---|---|---|
| 1 | Interface web de gestion des dossiers | `dossiers_medicaux.php` |
| 2 | 3 rôles avec droits adaptés | `blockchain/contracts/RBACMedical.sol` (matrice ci-dessous) |
| 3 | Contrat : attribuer les rôles + vérifier les autorisations | `assignRole`, `revokeRole`, `getRole`, `hasPermission` ; page `roles_blockchain.php` (MetaMask + Ethers.js) |
| 4 | Consultation / ajout autorisés ou refusés selon le rôle | `includes/blockchain.php` → `bc_authorize()` interroge le contrat **côté serveur** à chaque opération (blockchain éteinte = refus) |
| 5 | Traçabilité des attributions | événements `RoleAssigned` / `RoleRevoked` lus sur la chaîne (`tracabilite.php`) + journal des accès |

| Rôle | Consulter | Ajouter | Gérer les rôles |
|---|:-:|:-:|:-:|
| Administrateur | ✔ | ✘ | ✔ |
| Médecin | ✔ | ✔ | ✘ |
| Secrétaire médicale | ✔ | ✘ | ✘ |

Le déployeur du contrat est le premier administrateur ; le dernier administrateur ne peut pas être retiré.

## Structure

```
dossiers_medicaux.php      consultation / ajout (contrôlés par le contrat)
roles_blockchain.php       création des comptes + attribution/révocation des rôles (MetaMask)
tracabilite.php            événements on-chain + journal des accès
login.php / logout.php     authentification (mot de passe hashé, session)
includes/blockchain.php    pont PHP ⇄ blockchain (JSON-RPC)
api/blockchain_link_wallet.php
Assets/js/blockchain.js    Ethers.js + MetaMask   (Assets/js/vendor/ethers.umd.min.js : lib locale)
blockchain/                projet Hardhat : contracts/, scripts/deploy.js, test/ (7 tests)
database.sql, install_db.php
```

## Installation

Prérequis : XAMPP/WAMP (PHP ≥ 8, MySQL), Node.js ≥ 18, extension MetaMask.

1. Copier ce dossier dans `htdocs`. Importer **`database.sql`** (phpMyAdmin), puis ouvrir **`install_db.php`** une fois
   (crée `admin@cabinet.com` / `admin123`). Adapter `config/database.php` si besoin.
2. Terminal 1 :
   ```bash
   cd blockchain
   npm install
   npx hardhat node          # http://127.0.0.1:8545, chainId 31337 – laisser tourner
   ```
3. Terminal 2 :
   ```bash
   cd blockchain
   npx hardhat test          # facultatif : 7 tests
   npm run deploy            # écrit ../config/blockchain.json
   ```
   À refaire à chaque redémarrage de `hardhat node`.
   **Ganache** : port 7545 → `npm run deploy:ganache`, puis `UPDATE utilisateurs SET wallet_address='<1er compte Ganache>' WHERE email='admin@cabinet.com';`
4. MetaMask : importer les clés privées de test affichées par `hardhat node` (#0 = Administrateur, #1 = Médecin, #2 = Secrétaire).
   Le réseau local est ajouté automatiquement par le site.

## Démonstration

1. Connexion `admin@cabinet.com` → **Rôles blockchain** → *Connecter MetaMask* (compte #0).
2. *Créer un compte utilisateur* (ex. `medecin@…`, `secretaire@…`), puis **Attribuer** : wallet #1 → Médecin, wallet #2 → Secrétaire (transaction signée dans MetaMask).
3. Connexion Médecin → **Dossiers médicaux** → ajout ✔.
4. Connexion Secrétaire → consultation ✔, ajout ✘ « Accès refusé par le contrat intelligent ».
5. Admin → **Traçabilité** : qui a attribué quel rôle, quand, bloc, hash de transaction ; journal des accès refusés.

## Limites (mini-projet)

- Le lien compte ↔ wallet est saisi par l'administrateur (et seulement pour un wallet ayant déjà un rôle on-chain). En production : signature d'un message (SIWE) à la connexion.
- Aucune donnée médicale sur la blockchain ; données fictives en clair dans MySQL.
- Clés Hardhat publiques : uniquement pour tests locaux.
