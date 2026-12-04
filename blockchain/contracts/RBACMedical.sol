// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

/**
 * @title RBACMedical
 * @notice Contrôle d'accès basé sur les rôles (RBAC) pour l'application de
 *         gestion des dossiers médicaux. Les dossiers eux-mêmes restent dans la
 *         base de données classique (MySQL) ; la blockchain gère uniquement
 *         les rôles, les autorisations et la traçabilité des attributions.
 *
 * Rôles : Administrateur, Médecin, Secrétaire médicale.
 *
 * Matrice des droits :
 *   ┌──────────────┬───────────┬─────────┬─────────────┐
 *   │ Rôle         │ Consulter │ Ajouter │ Gérer rôles │
 *   ├──────────────┼───────────┼─────────┼─────────────┤
 *   │ Admin        │     ✔     │    ✘    │      ✔      │
 *   │ Médecin      │     ✔     │    ✔    │      ✘      │
 *   │ Secrétaire   │     ✔     │    ✘    │      ✘      │
 *   └──────────────┴───────────┴─────────┴─────────────┘
 */
contract RBACMedical {
    // ───────────────────────── Types ─────────────────────────
    enum Role { Aucun, Admin, Medecin, Secretaire }
    enum Permission { Consulter, Ajouter, GererRoles }

    // ───────────────────────── État ──────────────────────────
    mapping(address => Role) private _roles;
    uint256 public adminCount;

    // ───────────────────────── Événements (traçabilité) ──────
    event RoleAssigned(
        address indexed user,
        Role role,
        Role previousRole,
        address indexed assignedBy,
        uint256 timestamp
    );
    event RoleRevoked(
        address indexed user,
        Role previousRole,
        address indexed revokedBy,
        uint256 timestamp
    );

    // ───────────────────────── Erreurs ───────────────────────
    error NotAdmin(address caller);
    error InvalidRole();
    error InvalidAddress();
    error LastAdmin();
    error NoRoleToRevoke(address user);

    // ───────────────────────── Modificateur ──────────────────
    modifier onlyAdmin() {
        if (_roles[msg.sender] != Role.Admin) revert NotAdmin(msg.sender);
        _;
    }

    /// @dev Le déployeur devient le premier administrateur.
    constructor() {
        _roles[msg.sender] = Role.Admin;
        adminCount = 1;
        emit RoleAssigned(msg.sender, Role.Admin, Role.Aucun, msg.sender, block.timestamp);
    }

    // ───────────────────────── Gestion des rôles ─────────────
    /// @notice Attribue (ou change) le rôle d'un utilisateur. Admin uniquement.
    function assignRole(address user, Role role) external onlyAdmin {
        if (user == address(0)) revert InvalidAddress();
        if (role == Role.Aucun) revert InvalidRole();

        Role previous = _roles[user];

        // On ne peut pas retirer le dernier administrateur en le rétrogradant.
        if (previous == Role.Admin && role != Role.Admin && adminCount == 1) revert LastAdmin();

        if (previous != Role.Admin && role == Role.Admin) adminCount++;
        else if (previous == Role.Admin && role != Role.Admin) adminCount--;

        _roles[user] = role;
        emit RoleAssigned(user, role, previous, msg.sender, block.timestamp);
    }

    /// @notice Retire le rôle d'un utilisateur. Admin uniquement.
    function revokeRole(address user) external onlyAdmin {
        Role previous = _roles[user];
        if (previous == Role.Aucun) revert NoRoleToRevoke(user);
        if (previous == Role.Admin) {
            if (adminCount == 1) revert LastAdmin();
            adminCount--;
        }
        _roles[user] = Role.Aucun;
        emit RoleRevoked(user, previous, msg.sender, block.timestamp);
    }

    // ───────────────────────── Vérification des autorisations ─
    function getRole(address user) external view returns (Role) {
        return _roles[user];
    }

    /// @notice Vérifie si l'utilisateur possède la permission demandée.
    function hasPermission(address user, Permission permission) public view returns (bool) {
        Role role = _roles[user];
        if (role == Role.Admin) {
            return permission == Permission.Consulter || permission == Permission.GererRoles;
        }
        if (role == Role.Medecin) {
            return permission == Permission.Consulter || permission == Permission.Ajouter;
        }
        if (role == Role.Secretaire) {
            return permission == Permission.Consulter;
        }
        return false;
    }
}
