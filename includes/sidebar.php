<aside class="sidebar">
    <div class="sidebar-logo"><i class="fa-solid fa-file-medical"></i> DOSSIERS MÉD.</div>
    <ul class="nav-menu">
        <li><a href="dossiers_medicaux.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'dossiers_medicaux.php' ? 'active' : '' ?>"><i class="fa-solid fa-file-medical"></i> Dossiers médicaux</a></li>
        <li><a href="roles_blockchain.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'roles_blockchain.php' ? 'active' : '' ?>"><i class="fa-solid fa-link"></i> Rôles blockchain</a></li>
        <li><a href="tracabilite.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'tracabilite.php' ? 'active' : '' ?>"><i class="fa-solid fa-clock-rotate-left"></i> Traçabilité</a></li>
    </ul>
    <ul class="nav-menu" style="padding-bottom: 20px;">
        <li><a href="logout.php" class="nav-item"><i class="fa-solid fa-arrow-right-from-bracket"></i> Déconnexion</a></li>
    </ul>
</aside>
